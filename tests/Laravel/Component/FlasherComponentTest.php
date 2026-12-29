<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Component;

use Flasher\Laravel\Component\FlasherComponent;
use Flasher\Laravel\Template\TemplateRenderer;
use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\Csp\ContentSecurityPolicyHandlerInterface;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

/**
 * FlasherComponentTest tests the render method in the FlasherComponent class.
 */
final class FlasherComponentTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private FlasherComponent $flasherComponent;

    protected function setUp(): void
    {
        parent::setUp();

        $flasherServiceMock = \Mockery::mock(FlasherInterface::class);
        $flasherServiceMock->allows('render')
                           ->andReturns('Your expected result');

        $cspHandlerMock = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $cspHandlerMock->allows('getNonces')->andReturns([]);

        Container::getInstance()->instance('flasher.template_renderer', new TemplateRenderer($flasherServiceMock, $cspHandlerMock, static fn () => new Request(), static fn () => false));

        $this->flasherComponent = new FlasherComponent('{"key":"value"}', '{"key":"value"}');
    }

    public function testRender(): void
    {
        $expectedResult = 'Your expected result';
        $actualResult = $this->flasherComponent->render()->toHtml();
        $this->assertSame($expectedResult, $actualResult);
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
