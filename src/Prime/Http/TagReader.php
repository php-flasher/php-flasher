<?php

declare(strict_types=1);

namespace Flasher\Prime\Http;

/**
 * Reads a page as a browser does: what is in a comment, a script, a style, a title, a text field or an attribute is a
 * text, that may hold the tags of another page.
 *
 * Each tag is searched from the end of the one before, so that a large page is read once.
 *
 * @internal
 */
final readonly class TagReader
{
    /**
     * A quote opens a value after "=" and nowhere else. A value that has no end goes to the end of the page.
     */
    private const ATTRIBUTES = <<<'REGEX'
        (?:
            [\s/]++
            | [^\s/>][^\s/>=]*+ (?: \s*+ = \s*+ (?: "[^"]*+"?+ | '[^']*+'?+ | [^\s>"'][^\s>]*+ )?+ )?+
        )*+
        REGEX;

    /**
     * The start of a comment or one of the tags that are read. The other tags and the declarations are passed over.
     */
    private const TAG = '~<(?:
        !--
        | (?<name> link|script|style|textarea|title|/body|/head )(?=[\s/>]) '.self::ATTRIBUTES.' (?<end> >?+ )
        | (?: /?[a-z][^\s/>]*+ '.self::ATTRIBUTES.' >?+ | [!?/][^>]*+>?+ ) (*SKIP)(*FAIL)
    )~ix';

    /**
     * The links, the scripts and the styles with their content, and the ends of the head and of the body.
     *
     * @return iterable<array{string, string, int, int}> the name in lower case, the text, its position, and the length of its first tag
     */
    public static function read(string $page): iterable
    {
        $offset = 0;

        while (1 === preg_match(self::TAG, $page, $tag, \PREG_OFFSET_CAPTURE, $offset)) {
            [$text, $position] = $tag[0];
            $length = \strlen($text);
            $offset = $position + $length;
            $name = strtolower($tag['name'][0] ?? '');

            // The title and the style of a drawing may be empty tags
            $isEmpty = \in_array($name, ['style', 'title'], true) && str_ends_with($text, '/>');

            if (!$isEmpty && \in_array($name, ['', 'script', 'style', 'textarea', 'title'], true)) {
                // "<!-->" is a whole comment
                [$end, $start] = '' === $name ? ['~--!?>~', $position + 2] : ["~</$name(?=[\s/>])[^>]*+>~i", $offset];

                if (1 !== preg_match($end, $page, $last, \PREG_OFFSET_CAPTURE, $start)) {
                    return;
                }

                $offset = $last[0][1] + \strlen($last[0][0]);
            }

            if (!\in_array($name, ['', 'textarea', 'title'], true) && '' !== ($tag['end'][0] ?? '')) {
                yield [$name, substr($page, $position, $offset - $position), $position, $length];
            }
        }
    }
}
