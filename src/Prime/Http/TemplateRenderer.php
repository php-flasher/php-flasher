<?php

declare(strict_types=1);

namespace Flasher\Prime\Http;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Response\Presenter\HtmlPresenter;

/**
 * Prints the notifications where a template asks for them.
 *
 * The policy of the page is known after its template: the scripts are printed without a nonce, and the request
 * remembers them so that the nonces are added to these scripts, and to no other one, once there is a response.
 * The page is then the same for all the visitors who have no notification: it can be cached, or compared by its hash.
 *
 * @internal
 *
 * @phpstan-type Element array{tag: string, content: string, identifiers: list<string>}
 * @phpstan-type Printed array{marks: array{csp_script_nonce: string, csp_style_nonce: string}, elements: array<array-key, Element>, identifiers: list<string>}
 */
final readonly class TemplateRenderer
{
    private const ATTRIBUTE = '_flasher_printed';

    public function __construct(private FlasherInterface $flasher)
    {
    }

    /**
     * @param array<string, mixed> $criteria
     * @param array<string, mixed> $context
     */
    public function render(RequestInterface $request, array $criteria = [], array $context = []): string
    {
        if (!$request instanceof RequestAttributesInterface) {
            return self::toText($this->flasher->render('html', $criteria, $context));
        }

        $printed = self::getPrinted($request) ?? ['marks' => self::createMarks(), 'elements' => [], 'identifiers' => []];

        if ([] !== $printed['identifiers']) {
            // A notification of several hops stays in the storage: it is for the next page, not for the rest of this one
            $criteria['except'] = [...array_values((array) ($criteria['except'] ?? [])), ...$printed['identifiers']];
        }

        foreach ($printed['marks'] as $name => $mark) {
            $context[$name] ??= $mark;
        }

        $html = self::toText($this->flasher->render('html', $criteria, $context));

        foreach (self::getElements($html) as [$tag, $content]) {
            $key = self::getKey(...str_replace($printed['marks'], '', [$tag, $content]));
            $printed['elements'][$key] = ['tag' => $tag, 'content' => $content, 'identifiers' => self::getIdentifiers($tag.$content)];
        }

        $printed['identifiers'] = [...$printed['identifiers'], ...self::getIdentifiers($html)];
        $request->setAttribute(self::ATTRIBUTE, $printed);

        return str_replace($printed['marks'], '', $html);
    }

    /**
     * Whether the page holds a script that a template printed and that has no nonce.
     */
    public static function needsNonce(RequestInterface $request, string $page): bool
    {
        if (null === $printed = self::getPrinted($request)) {
            return false;
        }

        foreach (self::getElements($page) as [$tag, $content]) {
            $original = $printed['elements'][self::getKey($tag, $content)] ?? self::findChanged($printed['elements'], $tag, $content);

            if (null !== $original && $original['tag'].$original['content'] !== str_replace($printed['marks'], '', $original['tag'].$original['content'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a template printed a notification, that is for the visitor who made this request.
     */
    public static function hasPrintedNotification(RequestInterface $request): bool
    {
        return [] !== (self::getPrinted($request)['identifiers'] ?? []);
    }

    /**
     * Puts each script that a template printed as it was, with its nonce: the page may have lost its spaces, its
     * comments or its quotes since then.
     *
     * The place of the next notifications is in the last of these scripts. It is looked for nowhere else in the page:
     * a visitor may have written the same text.
     *
     * @param array{csp_script_nonce?: ?string, csp_style_nonce?: ?string} $nonces
     *
     * @return array{page: string, place: ?int, identifiers: list<string>} the page, the place of the next notifications, and the ones these scripts show
     */
    public static function complete(RequestInterface $request, string $page, array $nonces): array
    {
        if (null === $printed = self::getPrinted($request)) {
            return ['page' => $page, 'place' => null, 'identifiers' => []];
        }

        $completed = '';
        $place = null;
        $identifiers = [];
        $end = 0;

        foreach (self::getElements($page) as [$tag, $content, $position]) {
            $original = $printed['elements'][self::getKey($tag, $content)] ?? null;
            // Without a policy the script runs as it is, but the notifications that come next need their place
            $isKept = [] === $nonces && (null === $original || str_contains($content, HtmlPresenter::FLASHER_REPLACE_ME));
            $original ??= self::findChanged($printed['elements'], $tag, $content);

            if (null === $original) {
                continue;
            }

            $completed .= substr($page, $end, $position - $end);
            $end = $position + \strlen($tag.$content);
            $element = $isKept ? $tag.$content : self::restore($tag, $original, $printed['marks'], $nonces);

            if (false !== $mark = strrpos($element, HtmlPresenter::FLASHER_REPLACE_ME)) {
                $place = \strlen($completed) + $mark;
            }

            $completed .= $element;
            $identifiers = [...$identifiers, ...$original['identifiers']];
        }

        return ['page' => $completed.substr($page, $end), 'place' => $place, 'identifiers' => $identifiers];
    }

    /**
     * The identifiers of the notifications that the scripts of a page show.
     *
     * The page may hold the text of a visitor, or a script of the application that looks like this one.
     *
     * @return list<string>
     */
    public static function getIdentifiers(string $page): array
    {
        $identifiers = [];

        foreach (TagReader::read($page) as [$name, $script]) {
            if ('script' !== $name || !preg_match_all('/options\.push\((\{.*})\);/', $script, $matches)) {
                continue;
            }

            foreach ($matches[1] as $json) {
                $options = (array) json_decode($json, true);
                $rows = [...array_column((array) ($options['envelopes'] ?? []), 'metadata'), ...array_values((array) ($options['rendered'] ?? []))];
                array_push($identifiers, ...array_column($rows, 'id'));
            }
        }

        return array_values(array_filter($identifiers, is_string(...)));
    }

    /**
     * A listener or a presenter of the application may give nothing, or an object that has a text.
     */
    public static function toText(mixed $html): string
    {
        return \is_string($html) || $html instanceof \Stringable ? (string) $html : '';
    }

    /**
     * What can have a nonce.
     *
     * @return list<array{string, string, int}> the tag, the content with its end tag, and the position
     */
    private static function getElements(string $page): array
    {
        $elements = [];

        foreach (TagReader::read($page) as [$name, $element, $position, $length]) {
            if (\in_array($name, ['link', 'script', 'style'], true)) {
                $elements[] = [substr($element, 0, $length), substr($element, $length), $position];
            }
        }

        return $elements;
    }

    /**
     * What is left of an element when a page is made smaller: its content, or its tag when it has none.
     */
    private static function getKey(string $tag, string $content): string
    {
        $text = (string) preg_replace('~</\w++\s*+>$~', '', $content);

        return str_replace([' ', "\t", "\r", "\n", str_replace(' ', '', HtmlPresenter::FLASHER_REPLACE_ME)], '', '' === trim($text) ? $tag.$content : $text);
    }

    /**
     * A script that changed more than that is known by the notifications it shows: they would be lost without the nonce.
     *
     * @param array<array-key, Element> $elements
     *
     * @return Element|null
     */
    private static function findChanged(array $elements, string $tag, string $content): ?array
    {
        if (!str_contains($tag, 'flasher-js')) {
            return null;
        }

        foreach ($elements as $element) {
            // The text of the HTML presenter
            $missing = array_filter($element['identifiers'], static fn (string $identifier): bool => !str_contains($content, '"id":'.json_encode($identifier, \JSON_HEX_TAG)));

            if ([] !== $element['identifiers'] && [] === $missing) {
                return $element;
            }
        }

        return null;
    }

    /**
     * The content is the one that was printed: nobody knows who wrote the rest, and it would run with the nonce. The
     * attributes that the application added to the tag are kept.
     *
     * @param Element                                                      $original
     * @param array{csp_script_nonce: string, csp_style_nonce: string}     $marks
     * @param array{csp_script_nonce?: ?string, csp_style_nonce?: ?string} $nonces
     */
    private static function restore(string $tag, array $original, array $marks, array $nonces): string
    {
        $isSame = self::getTagKey($tag) === self::getTagKey(str_replace($marks, '', $original['tag']));

        if ($isSame || 1 === preg_match('/src|href/i', $tag)) {
            // The browser runs the file of a script that has one, and not its content
            $tag = $original['tag'];
        }

        foreach ($marks as $mark) {
            if (str_contains($original['tag'], $mark) && !str_contains($tag, $mark)) {
                // The browser reads the first of two attributes that have the same name
                $tag = (string) preg_replace('~^<\w++~', "$0 nonce='$mark'", str_replace([" nonce=''", ' nonce=""'], '', $tag));
            }
        }

        return str_replace($marks, [$nonces['csp_script_nonce'] ?? '', $nonces['csp_style_nonce'] ?? ''], $tag.$original['content']);
    }

    /**
     * What is left of a tag when a page is made smaller.
     */
    private static function getTagKey(string $tag): string
    {
        return str_replace(['"', "'", ' ', "\t", "\r", "\n", 'nonce='], '', $tag);
    }

    /**
     * @return Printed|null
     */
    private static function getPrinted(RequestInterface $request): ?array
    {
        /** @var Printed|null $printed */
        $printed = $request instanceof RequestAttributesInterface ? $request->getAttribute(self::ATTRIBUTE) : null;

        return $printed;
    }

    /**
     * @return array{csp_script_nonce: string, csp_style_nonce: string}
     */
    private static function createMarks(): array
    {
        return ['csp_script_nonce' => bin2hex(random_bytes(16)), 'csp_style_nonce' => bin2hex(random_bytes(16))];
    }
}
