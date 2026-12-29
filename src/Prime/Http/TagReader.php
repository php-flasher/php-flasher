<?php

declare(strict_types=1);

namespace Flasher\Prime\Http;

/**
 * Reads a page as a browser does: what is in a comment, a script, a style, a title or a text field is a text, that may
 * hold the tags of another page.
 *
 * Each tag is searched from the end of the one before, so that a large page is read once.
 *
 * @internal
 */
final readonly class TagReader
{
    private const TAG = '~<(?:!--|(link|script|style|textarea|title)(?=[\s/>])[^>]*+>?|(/(?:body|head))\s*+>)~i';

    /**
     * The links, the scripts and the styles with their content, and the ends of the head and of the body.
     *
     * @return iterable<array{string, string, int}> the name in lower case, the text and its position
     */
    public static function read(string $page): iterable
    {
        $offset = 0;

        while (1 === preg_match(self::TAG, $page, $tag, \PREG_OFFSET_CAPTURE, $offset)) {
            [$text, $position] = $tag[0];
            $name = strtolower($tag[2][0] ?? $tag[1][0] ?? '');
            $offset = $position + \strlen($text);

            // The title and the style of a drawing may be empty tags
            $isWhole = \in_array($name, ['link', '/body', '/head'], true) || (\in_array($name, ['style', 'title'], true) && str_ends_with($text, '/>'));

            if (!$isWhole) {
                // "<!-->" is a whole comment
                $end = '' === $name ? '~--!?>~' : '~</'.$name.'(?=[\s/>])[^>]*+>~i';

                if (1 !== preg_match($end, $page, $last, \PREG_OFFSET_CAPTURE, '' === $name ? $position + 2 : $offset)) {
                    return;
                }

                $offset = $last[0][1] + \strlen($last[0][0]);
                $text = substr($page, $position, $offset - $position);
            }

            if ('' !== $name && !\in_array($name, ['textarea', 'title'], true) && str_ends_with($text, '>')) {
                yield [$name, $text, $position];
            }
        }
    }
}
