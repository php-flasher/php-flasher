<?php

declare(strict_types=1);

namespace Flasher\Prime\Translation;

final readonly class EchoTranslator implements TranslatorInterface
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function translate(string $id, array $parameters = [], ?string $locale = null): string
    {
        $replacements = [];

        foreach ($parameters as $name => $value) {
            if (null === $value || \is_scalar($value) || $value instanceof \Stringable) {
                $replacements[self::getPlaceholder((string) $name)] = (string) $value;
            }
        }

        return strtr($id, $replacements);
    }

    /**
     * What a parameter replaces in a message: "name" is for ":name", and not for the word "name".
     *
     * A parameter that begins with another character than a letter or a digit has its own mark, such as "%name%".
     */
    public static function getPlaceholder(string $name): string
    {
        return 1 === preg_match('/^[\pL\pN_]/u', $name) ? ":$name" : $name;
    }

    public function getLocale(): string
    {
        return 'en';
    }
}
