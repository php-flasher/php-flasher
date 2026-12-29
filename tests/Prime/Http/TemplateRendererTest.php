<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\Http;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\RequestAttributesInterface;
use Flasher\Prime\Http\RequestInterface;
use Flasher\Prime\Http\TemplateRenderer;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

final class TemplateRendererTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private MockInterface&FlasherInterface $flasher;
    private RequestInterface&RequestAttributesInterface $request;
    private TemplateRenderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();

        $attributes = new \ArrayObject();
        $request = \Mockery::mock(RequestInterface::class, RequestAttributesInterface::class);
        $request->allows('getAttribute')->andReturnUsing(static function (string $name) use ($attributes): mixed {
            return $attributes[$name] ?? null;
        });
        $request->allows('setAttribute')->andReturnUsing(static function (string $name, mixed $value) use ($attributes): void {
            $attributes[$name] = $value;
        });

        $this->request = $request;
        $this->flasher = \Mockery::mock(FlasherInterface::class);
        $this->renderer = new TemplateRenderer($this->flasher);
    }

    public function testNoncesAreAddedOnceThePolicyIsKnown(): void
    {
        $this->flasher->allows('render')->andReturnUsing(static fn (string $presenter, array $criteria, array $context): string => \sprintf("<script nonce='%s'>%s</script>", $context['csp_script_nonce'], $context['csp_style_nonce']));

        $html = $this->renderer->render($this->request);
        $this->assertSame("<script nonce=''></script>", $html);

        $page = "<body>$html</body>";
        $nonces = ['csp_script_nonce' => 'abc', 'csp_style_nonce' => 'def'];

        $this->assertTrue(TemplateRenderer::isPrinted($this->request, $page));
        $this->assertSame("<body><script nonce='abc'>def</script></body>", TemplateRenderer::addNonces($this->request, $page, $nonces));
        $this->assertSame($page, TemplateRenderer::addNonces($this->request, $page, []));

        // Another script that looks like it, in a message for instance, is not given the nonce
        $other = "<body><script nonce=''>alert(1)</script></body>";
        $this->assertFalse(TemplateRenderer::isPrinted($this->request, $other));
        $this->assertSame($other, TemplateRenderer::addNonces($this->request, $other, $nonces));
    }

    public function testNonceOfTheTemplateIsKept(): void
    {
        $this->flasher->allows('render')->andReturnUsing(static fn (string $presenter, array $criteria, array $context): string => "<script nonce='{$context['csp_script_nonce']}'></script>");

        $html = $this->renderer->render($this->request, [], ['csp_script_nonce' => 'mine']);

        $this->assertSame("<script nonce='mine'></script>", $html);
        $this->assertSame($html, TemplateRenderer::addNonces($this->request, $html, ['csp_script_nonce' => 'abc', 'csp_style_nonce' => 'def']));
    }

    public function testRequestThatKeepsNothingPrintsTheNotifications(): void
    {
        $request = \Mockery::mock(RequestInterface::class);
        $this->flasher->expects('render')->twice()->with('html', ['limit' => 1], ['key' => 'value'])->andReturn('<script></script>');

        $this->assertSame('<script></script>', $this->renderer->render($request, ['limit' => 1], ['key' => 'value']));
        $this->assertSame('<script></script>', $this->renderer->render($request, ['limit' => 1], ['key' => 'value']));
        $this->assertFalse(TemplateRenderer::isPrinted($request, '<script></script>'));
        $this->assertFalse(TemplateRenderer::hasPrintedNotification($request));
    }

    public function testWhatThePageHoldsIsNotAskedAgain(): void
    {
        $this->flasher->expects('render')->with('html', ['limit' => 1], \Mockery::any())->andReturn('{"envelopes":[{"metadata":{"id":"11"}}]}');
        $this->flasher->expects('render')->with('html', ['except' => ['33', '11']], \Mockery::any())->andReturn('{"envelopes":[],"rendered":[{"id":"22"}]}');
        $this->flasher->expects('render')->with('html', ['except' => ['11', '22']], \Mockery::any())->andReturn('{"envelopes":[]}');

        $this->renderer->render($this->request, ['limit' => 1]);
        $this->renderer->render($this->request, ['except' => '33']);
        $this->renderer->render($this->request);
    }
}
