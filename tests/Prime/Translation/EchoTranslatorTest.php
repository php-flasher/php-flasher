<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\Translation;

use Flasher\Prime\Translation\EchoTranslator;
use PHPUnit\Framework\TestCase;

final class EchoTranslatorTest extends TestCase
{
    private EchoTranslator $translator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->translator = new EchoTranslator();
    }

    /**
     * This method is for testing if the Translate method in EchoTranslator class returns the same
     * id it received as input without any transformations.
     */
    public function testTranslate(): void
    {
        $id = 'TestID';
        $parameters = [];
        $locale = null;

        $result = $this->translator->translate($id, $parameters, $locale);

        $this->assertSame($id, $result, 'The Translate method should return the same id it received as input');
    }

    public function testParametersAreReplaced(): void
    {
        $message = $this->translator->translate('Hello :name, :count new (:day)', [':name' => 'Ada', ':count' => 3, ':day' => null, ':roles' => ['admin']]);

        $this->assertSame('Hello Ada, 3 new ()', $message);
    }

    public function testParameterWithoutItsMarkIsTheSameOne(): void
    {
        $this->assertSame('Your name was saved, Ada', $this->translator->translate('Your name was saved, :name', ['name' => 'Ada']));
        $this->assertSame('50 of 100', $this->translator->translate('%done% of {all}', ['%done%' => 50, '{all}' => 100]));
        $this->assertSame('Ada Lovelace', $this->translator->translate(':name_full', ['name' => 'Ada', 'name_full' => 'Ada Lovelace']));
        $this->assertSame('Your e-mail is a@b.c, Zoé', $this->translator->translate('Your e-mail is :e-mail, :prénom', ['e-mail' => 'a@b.c', 'prénom' => 'Zoé']));
        $this->assertSame('Order 12', $this->translator->translate('Order :order.id', ['order.id' => 12]));
        $this->assertSame('Hello Ada, #7', $this->translator->translate('Hello @user, #id', ['@user' => 'Ada', '#id' => '#7']));
    }

    /**
     * This method is for testing if the getLocale method in EchoTranslator class always returns 'en'.
     */
    public function testGetLocale(): void
    {
        $locale = $this->translator->getLocale();

        $this->assertSame('en', $locale, "The getLocale method should return 'en'");
    }
}
