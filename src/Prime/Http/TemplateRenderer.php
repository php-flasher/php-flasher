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

        foreach (self::getElements($html) as [$element]) {
            $printed['elements'][self::getKey(str_replace($printed['marks'], '', $element))] = $element;
        }

        $printed['identifiers'] = [...$printed['identifiers'], ...self::getIdentifiers($html)];
        $request->setAttribute(self::ATTRIBUTE, $printed);

        return str_replace($printed['marks'], '', $html);
    }

    /**
     * Whether the page holds a script that a template printed and that has no nonce.
     */
    public static function needsNonce(RequestInterface $request, string $content): bool
    {
        if (null === $printed = self::getPrinted($request)) {
            return false;
        }

        foreach (self::getElements($content) as [$element]) {
            $original = $printed['elements'][self::getKey($element)] ?? '';

            if ($original !== str_replace($printed['marks'], '', $original)) {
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
    public static function complete(RequestInterface $request, string $content, array $nonces): array
    {
        if (null === $printed = self::getPrinted($request)) {
            return ['page' => $content, 'place' => null, 'identifiers' => []];
        }

        $page = '';
        $place = null;
        $identifiers = [];
        $end = 0;

        foreach (self::getElements($content) as [$element, $position]) {
            if (null === $original = $printed['elements'][self::getKey($element)] ?? null) {
                continue;
            }

            $page .= substr($content, $end, $position - $end);
            $end = $position + \strlen($element);

            if ([] !== $nonces || !str_contains($element, HtmlPresenter::FLASHER_REPLACE_ME)) {
                $element = str_replace($printed['marks'], [$nonces['csp_script_nonce'] ?? '', $nonces['csp_style_nonce'] ?? ''], $original);
            }

            if (false !== $mark = strrpos($element, HtmlPresenter::FLASHER_REPLACE_ME)) {
                $place = \strlen($page) + $mark;
            }

            $page .= $element;
            $identifiers = [...$identifiers, ...self::getIdentifiers($original)];
        }

        return ['page' => $page.substr($content, $end), 'place' => $place, 'identifiers' => $identifiers];
    }

    /**
     * The identifiers of the notifications that a text of the HTML presenter holds.
     *
     * @return list<string>
     */
    public static function getIdentifiers(string $html): array
    {
        preg_match_all('/options\.push\((\{.*})\);/', $html, $matches);

        $identifiers = [];
        foreach ($matches[1] as $json) {
            /** @var array{envelopes?: list<array{metadata?: array{id?: string}}>, rendered?: list<array{id?: string}>}|null $options */
            $options = json_decode($json, true);
            $identifiers = [
                ...$identifiers,
                ...array_column(array_column($options['envelopes'] ?? [], 'metadata'), 'id'),
                ...array_column($options['rendered'] ?? [], 'id'),
            ];
        }

        return $identifiers;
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
     * @return list<array{string, int}>
     */
    private static function getElements(string $html): array
    {
        $elements = [];

        foreach (TagReader::read($html) as [$name, $element, $position]) {
            if (\in_array($name, ['link', 'script', 'style'], true)) {
                $elements[] = [$element, $position];
            }
        }

        return $elements;
    }

    /**
     * What is left of an element when a page is made smaller: its content, or its tag when it has none.
     */
    private static function getKey(string $element): string
    {
        $content = (string) preg_replace('~^<[^>]*+>|</\w++\s*+>$~', '', $element);

        return str_replace([' ', "\t", "\r", "\n", str_replace(' ', '', HtmlPresenter::FLASHER_REPLACE_ME)], '', '' === trim($content) ? $element : $content);
    }

    /**
     * @return array{marks: array{csp_script_nonce: string, csp_style_nonce: string}, elements: array<array-key, string>, identifiers: list<string>}|null
     */
    private static function getPrinted(RequestInterface $request): ?array
    {
        /** @var array{marks: array{csp_script_nonce: string, csp_style_nonce: string}, elements: array<array-key, string>, identifiers: list<string>}|null $printed */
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
