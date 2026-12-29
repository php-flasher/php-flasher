<?php

declare(strict_types=1);

namespace Flasher\Prime\Http;

use Flasher\Prime\FlasherInterface;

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
            return $this->flasher->render('html', $criteria, $context);
        }

        $printed = self::getPrinted($request) ?? ['marks' => self::createMarks(), 'parts' => [], 'identifiers' => []];

        if ([] !== $printed['identifiers']) {
            // A notification of several hops stays in the storage: it is for the next page, not for the rest of this one
            $criteria['except'] = [...array_values((array) ($criteria['except'] ?? [])), ...$printed['identifiers']];
        }

        foreach ($printed['marks'] as $name => $mark) {
            $context[$name] ??= $mark;
        }

        $html = $this->flasher->render('html', $criteria, $context);

        foreach (preg_split('/(?<=>)\s+(?=<)/', trim($html)) ?: [] as $part) {
            if ($part !== $text = str_replace($printed['marks'], '', $part)) {
                $printed['parts'][$text] = $part;
            }
        }

        $printed['identifiers'] = [...$printed['identifiers'], ...self::getIdentifiers($html)];
        $request->setAttribute(self::ATTRIBUTE, $printed);

        return str_replace($printed['marks'], '', $html);
    }

    /**
     * Whether the page holds a script that a template printed and that has no nonce.
     */
    public static function isPrinted(RequestInterface $request, string $content): bool
    {
        foreach (self::getPrinted($request)['parts'] ?? [] as $text => $part) {
            if (str_contains($content, (string) $text)) {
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
     * @param array{csp_script_nonce?: ?string, csp_style_nonce?: ?string} $nonces
     */
    public static function addNonces(RequestInterface $request, string $content, array $nonces): string
    {
        $printed = self::getPrinted($request);

        if (null === $printed || !isset($nonces['csp_script_nonce'], $nonces['csp_style_nonce'])) {
            return $content;
        }

        $marks = array_combine($printed['marks'], [$nonces['csp_script_nonce'], $nonces['csp_style_nonce']]);

        return str_replace(
            array_map(strval(...), array_keys($printed['parts'])),
            array_map(static fn (string $part): string => strtr($part, $marks), array_values($printed['parts'])),
            $content,
        );
    }

    /**
     * The identifiers of the notifications that a text of the HTML presenter holds.
     *
     * @return list<string>
     */
    public static function getIdentifiers(string $html): array
    {
        preg_match_all('/"id":("(?:[^"\\\\]|\\\\.)*+")/', $html, $matches);

        return array_values(array_filter(array_map(static fn (string $id): mixed => json_decode($id), $matches[1]), is_string(...)));
    }

    /**
     * @return array{marks: array{csp_script_nonce: string, csp_style_nonce: string}, parts: array<array-key, string>, identifiers: list<string>}|null
     */
    private static function getPrinted(RequestInterface $request): ?array
    {
        /** @var array{marks: array{csp_script_nonce: string, csp_style_nonce: string}, parts: array<array-key, string>, identifiers: list<string>}|null $printed */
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
