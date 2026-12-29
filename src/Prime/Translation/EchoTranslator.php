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
        $replacements = array_filter($parameters, static fn (mixed $value): bool => \is_scalar($value) || $value instanceof \Stringable);

        return strtr($id, array_map(strval(...), $replacements));
    }

    public function getLocale(): string
    {
        return 'en';
    }
}
