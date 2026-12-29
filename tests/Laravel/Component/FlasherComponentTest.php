<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Component;

use Flasher\Laravel\Component\FlasherComponent;
use Flasher\Laravel\Template\TemplateRenderer;
use Flasher\Prime\FlasherInterface;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

/**
 * FlasherComponentTest tests the render method in the FlasherComponent class.
 */
final class FlasherComponentTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private FlasherComponent $flasherComponent;
    private MockInterface&FlasherInterface $flasher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->flasher = \Mockery::mock(FlasherInterface::class);
        $this->flasher->allows('render')->andReturns('Your expected result')->byDefault();

        Container::getInstance()->instance('flasher.template_renderer', new TemplateRenderer($this->flasher, static fn () => new Request(), static fn () => false));

        $this->flasherComponent = new FlasherComponent('{"key":"criterion"}', '{"key":"context"}');
    }

    public function testRender(): void
    {
        $this->flasher->expects('render')
            ->with('html', ['key' => 'criterion'], \Mockery::on(static fn (array $context): bool => 'context' === $context['key']))
            ->andReturns('Your expected result');

        $this->assertSame('Your expected result', $this->flasherComponent->render()->toHtml());
    }

    public function testRenderWithInvalidJsonCriteriaDoesNotThrow(): void
    {
        // Invalid JSON should not throw exception - should gracefully return empty array
        $component = new FlasherComponent('{"invalid json', '{}');

        // Should not throw JsonException
        $result = $component->render();

        $this->assertSame('Your expected result', $result->toHtml());
    }

    public function testRenderWithInvalidJsonContextDoesNotThrow(): void
    {
        // Invalid JSON should not throw exception - should gracefully return empty array
        $component = new FlasherComponent('{}', '{"invalid json');

        // Should not throw JsonException
        $result = $component->render();

        $this->assertSame('Your expected result', $result->toHtml());
    }

    public function testRenderWithEmptyStringsDoesNotThrow(): void
    {
        // Empty strings should be handled gracefully
        $component = new FlasherComponent('', '');

        // Should not throw JsonException
        $result = $component->render();

        $this->assertSame('Your expected result', $result->toHtml());
    }

    public function testRenderWithNonArrayJsonReturnsEmptyArray(): void
    {
        // Non-array JSON values should return empty array
        $component = new FlasherComponent('"just a string"', '123');

        // Should not throw and should use empty arrays
        $result = $component->render();

        $this->assertSame('Your expected result', $result->toHtml());
    }
}
