<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\Http;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\RequestAttributesInterface;
use Flasher\Prime\Http\RequestInterface;
use Flasher\Prime\Http\TemplateRenderer;
use Flasher\Prime\Response\Presenter\HtmlPresenter;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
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

        $this->assertTrue(TemplateRenderer::needsNonce($this->request, $page));
        $this->assertSame("<body><script nonce='abc'>def</script></body>", TemplateRenderer::complete($this->request, $page, $nonces)['page']);
        $this->assertSame($page, TemplateRenderer::complete($this->request, $page, [])['page']);

        // Another script that looks like it, in a message for instance, is not given the nonce
        $other = "<body><script nonce=''>alert(1)</script></body>";
        $this->assertFalse(TemplateRenderer::needsNonce($this->request, $other));
        $this->assertSame($other, TemplateRenderer::complete($this->request, $other, $nonces)['page']);
    }

    #[DataProvider('changedPageProvider')]
    public function testNoncesAreAddedToAPageThatChangedAfterItsTemplate(string $pattern, string $replacement): void
    {
        $script = "<script class=\"flasher-js\" nonce='%s'>\n    const options = [];\n    options.push({\"message\":\"It's  done\"});\n    ".HtmlPresenter::FLASHER_REPLACE_ME."\n</script>";
        $this->flasher->allows('render')->andReturnUsing(static fn (string $presenter, array $criteria, array $context): string => \sprintf($script, $context['csp_script_nonce']));

        $page = "<html>\n<body class=\"home\">\n<script>\n    const mine = 1;\n</script>\n{$this->renderer->render($this->request)}\n</body>\n</html>";
        $page = (string) preg_replace($pattern, $replacement, $page);
        $this->assertStringNotContainsString(\sprintf($script, ''), $page);

        $this->assertTrue(TemplateRenderer::needsNonce($this->request, $page));
        $changed = TemplateRenderer::complete($this->request, $page, ['csp_script_nonce' => 'abc', 'csp_style_nonce' => 'def'])['page'];
        $this->assertStringContainsString(\sprintf($script, 'abc'), $changed);
        $this->assertSame(1, substr_count($changed, 'abc'));

        // The place of the notifications added after the template is there again
        $this->assertStringContainsString(HtmlPresenter::FLASHER_REPLACE_ME, TemplateRenderer::complete($this->request, $page, [])['page']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function changedPageProvider(): iterable
    {
        yield 'spaces collapsed' => ['~\s+~', ' '];
        yield 'spaces and comments removed' => ['~/\*.*?\*/|\s+~', ' '];
        yield 'quotes and empty attributes removed' => ['~ nonce=\'\'|(?<= class=)"([\w-]+)"~', '$1'];
    }

    public function testNonceIsNotGivenToAScriptThatHoldsThePrintedOne(): void
    {
        $this->flasher->allows('render')->andReturnUsing(static fn (string $presenter, array $criteria, array $context): string => "<script nonce='{$context['csp_script_nonce']}'>one()</script>\n<script src='/a.js' nonce='{$context['csp_script_nonce']}'></script>");
        $this->renderer->render($this->request);

        foreach (["<script nonce=''>one();two()</script>", "<script nonce=''>/* */one(2)</script>", "<script src='/b.js' nonce=''></script>", "<script nonce=''></script>", "<style nonce=''>two</style>"] as $page) {
            $this->assertFalse(TemplateRenderer::needsNonce($this->request, $page), $page);
            $this->assertSame($page, TemplateRenderer::complete($this->request, $page, ['csp_script_nonce' => 'abc', 'csp_style_nonce' => 'def'])['page']);
        }

        $this->assertSame("<script nonce='abc'>one()</script><script src='/a.js' nonce='abc'></script>", TemplateRenderer::complete($this->request, "<script nonce=''>one()</script><script src='/a.js' nonce=''></script>", ['csp_script_nonce' => 'abc', 'csp_style_nonce' => 'def'])['page']);
    }

    public function testPlaceOfTheNextMessagesIsInAPrintedScript(): void
    {
        $mark = HtmlPresenter::FLASHER_REPLACE_ME;
        $this->flasher->allows('render')->andReturnUsing(static fn (string $presenter, array $criteria, array $context): string => "<script nonce='{$context['csp_script_nonce']}'>options.push({\"envelopes\":[{\"metadata\":{\"id\":\"{$criteria['id']}\"}}]});\n$mark</script>");

        $first = $this->renderer->render($this->request, ['id' => '11']);
        $second = $this->renderer->render($this->request, ['id' => '22']);
        $nonces = ['csp_script_nonce' => 'abc', 'csp_style_nonce' => 'def'];

        $page = TemplateRenderer::complete($this->request, "$mark $first $second $mark", $nonces);
        $this->assertSame(['11', '22'], $page['identifiers']);
        $this->assertSame("\n$mark</script> $mark", substr($page['page'], (int) $page['place'] - 1));

        // The page of an error took the place of the one that was printed
        $page = TemplateRenderer::complete($this->request, "$mark $second", []);
        $this->assertSame(['page' => "$mark $second", 'place' => strrpos("$mark $second", $mark), 'identifiers' => ['22']], $page);

        $page = "$mark <script>$mark</script>";
        $this->assertSame(['page' => $page, 'place' => null, 'identifiers' => []], TemplateRenderer::complete($this->request, $page, $nonces));
    }

    public function testNonceOfTheTemplateIsKept(): void
    {
        $this->flasher->allows('render')->andReturnUsing(static fn (string $presenter, array $criteria, array $context): string => "<script nonce='{$context['csp_script_nonce']}'></script>");

        $html = $this->renderer->render($this->request, [], ['csp_script_nonce' => 'mine']);

        $this->assertSame("<script nonce='mine'></script>", $html);
        $this->assertSame($html, TemplateRenderer::complete($this->request, $html, ['csp_script_nonce' => 'abc', 'csp_style_nonce' => 'def'])['page']);
    }

    public function testRequestThatKeepsNothingPrintsTheNotifications(): void
    {
        $request = \Mockery::mock(RequestInterface::class);
        $this->flasher->expects('render')->twice()->with('html', ['limit' => 1], ['key' => 'value'])->andReturn('<script></script>');

        $this->assertSame('<script></script>', $this->renderer->render($request, ['limit' => 1], ['key' => 'value']));
        $this->assertSame('<script></script>', $this->renderer->render($request, ['limit' => 1], ['key' => 'value']));
        $this->assertFalse(TemplateRenderer::needsNonce($request, '<script></script>'));
        $this->assertFalse(TemplateRenderer::hasPrintedNotification($request));
    }

    public function testWhatThePageHoldsIsNotAskedAgain(): void
    {
        $this->flasher->expects('render')->with('html', ['limit' => 1], \Mockery::any())->andReturn("options.push({\"envelopes\":[{\"options\":{\"id\":\"55\"},\"metadata\":{\"id\":\"11\"}}],\"context\":{\"id\":\"44\"}});\n");
        $this->flasher->expects('render')->with('html', ['except' => ['33', '11']], \Mockery::any())->andReturn("options.push({\"envelopes\":[],\"rendered\":[{\"id\":\"22\"}]});\n");
        $this->flasher->expects('render')->with('html', ['except' => ['11', '22']], \Mockery::any())->andReturn("options.push({\"envelopes\":[]});\n");

        $this->renderer->render($this->request, ['limit' => 1]);
        $this->renderer->render($this->request, ['except' => '33']);
        $this->renderer->render($this->request);

        $this->assertTrue(TemplateRenderer::hasPrintedNotification($this->request));
    }

    public function testContextIsNoNotification(): void
    {
        $this->flasher->allows('render')->andReturn("options.push({\"envelopes\":[],\"context\":{\"livewire\":{\"id\":\"abc\"}}});\n");
        $this->renderer->render($this->request, [], ['livewire' => ['id' => 'abc']]);

        $this->assertFalse(TemplateRenderer::hasPrintedNotification($this->request));
    }
}
