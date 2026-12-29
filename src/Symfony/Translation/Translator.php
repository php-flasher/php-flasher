<?php

declare(strict_types=1);

namespace Flasher\Symfony\Translation;

use Flasher\Prime\Translation\EchoTranslator;
use Flasher\Prime\Translation\TranslatorInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface as SymfonyTranslatorInterface;

final readonly class Translator implements TranslatorInterface
{
    public function __construct(private SymfonyTranslatorInterface $translator)
    {
    }

    public function translate(string $id, array $parameters = [], ?string $locale = null): string
    {
        if (!$this->translator instanceof TranslatorBagInterface) {
            return $this->translator->trans($id, $this->addPlaceholders($parameters), 'flasher', $locale);
        }

        $catalogue = $this->translator->getCatalogue($locale);

        foreach (['flasher', 'messages'] as $domain) {
            if ($catalogue->has($id, $domain)) {
                return $this->translator->trans($id, $this->addPlaceholders($parameters), $domain, $locale);
            }
        }

        return (new EchoTranslator())->translate($id, $parameters, $locale);
    }

    public function getLocale(): string
    {
        if (method_exists($this->translator, 'getLocale')) { // @phpstan-ignore-line
            return $this->translator->getLocale();
        }

        return class_exists(\Locale::class) ? \Locale::getDefault() : 'en';
    }

    /**
     * The name alone stays beside its placeholder: it is the one of an ICU message.
     *
     * @param array<string, mixed> $parameters
     *
     * @return array<string, mixed>
     */
    private function addPlaceholders(array $parameters): array
    {
        foreach ($parameters as $name => $value) {
            $parameters[EchoTranslator::getPlaceholder((string) $name)] = $value;
        }

        return $parameters;
    }
}
