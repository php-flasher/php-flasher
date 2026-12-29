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
                // "name" is for ":name", and not for the word of the message
                $replacements[1 === preg_match('/^\w+\z/', (string) $name) ? ":$name" : $name] = (string) $value;
            }
        }

        return strtr($id, $replacements);
    }

    public function getLocale(): string
    {
        return 'en';
    }
}
