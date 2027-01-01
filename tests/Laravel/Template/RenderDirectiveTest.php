<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Template;

use Flasher\Prime\EventDispatcher\Event\ResponseEvent;
use Flasher\Prime\EventDispatcher\EventDispatcherInterface;
use Flasher\Prime\EventDispatcher\EventListener\EventListenerInterface;
use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Response\Presenter\HtmlPresenter;
use Flasher\Tests\Laravel\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

final class RenderDirectiveTest extends TestCase
{
    private const POLICY = ['Content-Security-Policy' => "script-src 'self'"];

    public function testMessagesAreRenderedWhereTheDirectiveIs(): void
    {
        $this->flasher()->success('Saved, "quotes" & <b>tags</b>');

        $html = Blade::render('<main>@flasher_render</main>', deleteCachedView: true);

        $this->assertMatchesRegularExpression('~^<main>\s*<script[^>]*>.*</script>\s*</main>$~s', $html);
        $this->assertSame(['Saved, "quotes" & <b>tags</b>'], $this->messages($html));
        $this->assertSame([], $this->messages(Blade::render('@flasher_render', deleteCachedView: true)));
    }

    public function testCriteriaChooseTheMessages(): void
    {
        $this->flasher()->success('First');
        $this->flasher()->error('Second');

        $html = Blade::render("@flasher_render(['limit' => 1])", deleteCachedView: true);

        $this->assertSame(['First'], $this->messages($html));
        $this->assertSame(['Second'], $this->messages(Blade::render('@flasher_render()', deleteCachedView: true)));
    }

    public function testMessageIsShownOnceOnAPageThatUsesTheDirective(): void
    {
        $html = (string) $this->visit('@flasher_render', fn () => $this->flasher()->success('Saved'))->getContent();

        $this->assertSame(['Saved'], $this->messages($html));
        $this->assertSame(1, substr_count($html, 'class="flasher-js"'));
        $this->assertGreaterThan(strpos($html, '<body>'), strpos($html, 'class="flasher-js"'));
    }

    #[DataProvider('templateProvider')]
    public function testScriptHasTheNonceOfThePolicy(string $template): void
    {
        $response = $this->visit($template, fn () => $this->flasher()->success('Saved'), self::POLICY);

        $html = (string) $response->getContent();
        $this->assertSame(['Saved'], $this->messages($html));
        $this->assertSame(1, preg_match("/script-src 'self' 'unsafe-inline' 'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $policy));
        $this->assertSame(1, preg_match_all('/<script\b[^>]*class="flasher-js"[^>]*>/', $html, $scripts));
        $this->assertStringContainsString(" nonce='{$policy[1]}'", $scripts[0][0]);
        // The main script is added by this one, with the same nonce
        $this->assertStringContainsString("tag.setAttribute('nonce', \"{$policy[1]}\");", $html);
    }

    #[DefineEnvironment('injectNoAsset')]
    public function testScriptHasTheNonceWhenAssetsAreNotInjected(): void
    {
        $this->testScriptHasTheNonceWhateverThePageIs(200, []);
    }

    #[DefineEnvironment('leaveInjectAssetsEmpty')]
    public function testScriptHasTheNonceWhenTheOptionOfTheAssetsIsEmpty(): void
    {
        $this->testScriptHasTheNonceWhateverThePageIs(200, []);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('statusProvider')]
    public function testScriptHasTheNonceWhateverThePageIs(int $status, array $config): void
    {
        config()->set($config);

        $response = $this->visit('@flasher_render', fn () => $this->flasher()->success('Saved'), self::POLICY, status: $status);

        $html = (string) $response->getContent();
        $this->assertSame(['Saved'], $this->messages($html));
        $this->assertSame(1, preg_match("/ nonce='([^']+)'/", $html, $nonce));
        $this->assertStringContainsString("'nonce-{$nonce[1]}'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("\"csp_script_nonce\":\"{$nonce[1]}\"", $html);
    }

    /**
     * @return iterable<string, array{int, array<string, mixed>}>
     */
    public static function statusProvider(): iterable
    {
        yield 'page' => [200, []];
        yield 'refused form' => [422, []];
        yield 'error page' => [404, []];
        yield 'excluded path' => [200, ['flasher.excluded_paths' => ['#/page$#']]];
    }

    protected function injectNoAsset(Application $app): void
    {
        $app['config']->set('flasher.inject_assets', false);
    }

    protected function leaveInjectAssetsEmpty(Application $app): void
    {
        $app['config']->set('flasher.inject_assets', null);
    }

    #[DataProvider('changedPageProvider')]
    public function testPageThatChangesAfterItsTemplateShowsTheMessageOnce(string $pattern, string $replacement): void
    {
        $this->app->instance('change', $this->changePage($pattern, $replacement));

        $page = $this->visit('@flasher_render', fn () => $this->flasher()->hops(2)->success('Saved'), self::POLICY, middleware: ['web', 'change']);

        $this->assertSame(['Saved'], $this->messages((string) $page->getContent()));
        $this->assertScriptOfTheMessageHasTheNonce($page);
    }

    #[DataProvider('changedPageProvider')]
    public function testMessagePrintedByTheApplicationIsShownOnceWhenThePageChanges(string $pattern, string $replacement): void
    {
        $this->app->instance('change', $this->changePage($pattern, $replacement));

        $page = $this->visit("{!! app('flasher')->render('html') !!}", fn () => $this->flasher()->hops(2)->success('Saved'), ['Cache-Control' => 'public, max-age=60'], middleware: ['web', 'change']);

        $this->assertSame(['Saved'], $this->messages((string) $page->getContent()));
        $this->assertSame('no-cache, private', $page->headers->get('Cache-Control'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function changedPageProvider(): iterable
    {
        yield 'spaces collapsed' => ['~\s+~', ' '];
        yield 'spaces and comments removed' => ['~/\*.*?\*/|\s+~', ' '];
        yield 'last semicolons removed' => ['~;(?=\s*\})~', ''];
        yield 'files on another host' => ['~\\\\?/vendor\\\\?/~', 'https://cdn.example.com$0'];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('visitorTextProvider')]
    public function testTextOfAVisitorIsNoPlaceForAMessage(string $template, string $text, array $expected): void
    {
        $response = $this->visit(\sprintf($template, $text), fn () => $this->flasher()->success('No result'));

        $html = (string) $response->getContent();
        $this->assertStringContainsString($text, $html);
        $this->assertSame($expected, $this->messages($html));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function visitorTextProvider(): iterable
    {
        $mark = HtmlPresenter::FLASHER_REPLACE_ME;
        $field = "<input name=\"q\" value=\"$mark onfocus=alert(1) autofocus y\">";
        $late = "@php(app('flasher')->success('Late'))";

        yield 'in a field' => ['%s', $field, ['No result']];
        yield 'in a text' => ['%s', "<p>$mark</p>", ['No result']];
        yield 'in a comment of the page' => ['%s', "<!-- $mark -->", ['No result']];
        yield 'before the script of the template' => ["%s @flasher_render $late", $field, ['No result', 'Late']];
        yield 'after the script of the template' => ["@flasher_render $late %s", $field, ['No result', 'Late']];
    }

    #[DataProvider('scriptOfAVisitorProvider')]
    public function testTextOfAVisitorThatLooksLikeOurScriptIsOnlyAText(string $text): void
    {
        // An editor keeps the quotes of a text as they are
        $response = $this->visit("<p>$text</p>", fn () => $this->flasher()->success('Saved'));

        $this->assertStringContainsString("<p>$text</p>", (string) $response->getContent());
        $this->assertSame(1, substr_count((string) $response->getContent(), '"message":"Saved"'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function scriptOfAVisitorProvider(): iterable
    {
        foreach (['{"envelopes":1}', '{"rendered":"a"}', '{"rendered":[{"id":[1]},{"id":[2]}]}'] as $json) {
            yield $json => ["options.push($json);"];
        }
    }

    #[DataProvider('attributeProvider')]
    public function testTagsWrittenInAnAttributeAreNoTags(string $template, string $attribute): void
    {
        $response = $this->visit("<button title=\"$attribute\">Help</button> $template <p title=\"$attribute\"></p>", fn () => $this->flasher()->success('Saved'), self::POLICY);

        $html = (string) $response->getContent();
        $this->assertSame(['Saved'], $this->messages($html));
        $this->assertSame(2, substr_count($html, " title=\"$attribute\">"));
        $this->assertScriptOfTheMessageHasTheNonce($response);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function attributeProvider(): iterable
    {
        foreach (['Where does </head> go?', '<script>print()', 'a <title>', '<!-- a'] as $attribute) {
            yield "$attribute, added to the page" => ['', $attribute];
            yield "$attribute, printed by the template" => ['@flasher_render', $attribute];
        }
    }

    #[DataProvider('templateProvider')]
    public function testPageKeptByTheApplicationShowsTheMessageOfTheVisitor(string $template): void
    {
        $page = Blade::render("<!DOCTYPE html><html><head></head><body>$template</body></html>", deleteCachedView: true);

        Route::middleware('web')->get('/kept', function () use ($page) {
            $this->flasher()->success('Saved');

            return response($page, 200, self::POLICY);
        });
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));

        $response = $this->get('/kept')->assertOk();

        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
        $this->assertScriptOfTheMessageHasTheNonce($response);
    }

    #[DataProvider('pageProvider')]
    public function testRefusedFormShowsItsMessage(string $template): void
    {
        $refused = $this->visit($template, fn () => $this->flasher()->error('Correct the form'), status: 422);
        $this->assertSame(['Correct the form'], $this->messages((string) $refused->getContent()));

        $next = $this->visit($template, path: '/next');
        $this->assertSame([], $this->messages((string) $next->getContent()));
    }

    public function testErrorPageLeavesTheMessageToTheNextOne(): void
    {
        $error = $this->visit('', fn () => $this->flasher()->success('Saved'), status: 500);
        $this->assertStringNotContainsString('flasher-js', (string) $error->getContent());

        $next = $this->visit('', path: '/next');
        $this->assertSame(['Saved'], $this->messages((string) $next->getContent()));
    }

    public function testFrameLeavesTheMessageToTheNextPage(): void
    {
        // Turbo keeps the frame, and nothing else of the page
        $frame = $this->withHeader('Turbo-Frame', 'form')->visit('<turbo-frame id="form"></turbo-frame>', fn () => $this->flasher()->success('Saved'));
        $this->assertStringNotContainsString('flasher-js', (string) $frame->getContent());

        $next = $this->flushHeaders()->visit('', path: '/next');
        $this->assertSame(['Saved'], $this->messages((string) $next->getContent()));
    }

    #[DataProvider('pageProvider')]
    public function testLengthOfThePageIsNotTheOneBeforeTheScript(string $template): void
    {
        $response = $this->visit($template, fn () => $this->flasher()->success('Saved'), ['Content-Length' => '71', ...self::POLICY]);

        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
        $this->assertFalse($response->headers->has('Content-Length'));
    }

    #[DataProvider('listenerProvider')]
    public function testListenerChoosesWhatIsPrinted(string $template, mixed $printed, string $expected): void
    {
        $dispatcher = $this->app->make('flasher.event_dispatcher');
        $this->assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(new class($printed) implements EventListenerInterface {
            public function __construct(private readonly mixed $printed)
            {
            }

            public function __invoke(ResponseEvent $event): void
            {
                $event->setResponse($this->printed);
            }

            public function getSubscribedEvents(): string
            {
                return ResponseEvent::class;
            }
        });

        $response = $this->visit($template, fn () => $this->flasher()->success('Saved'));

        $this->assertSame($expected, preg_replace('/\s+/', '', (string) $response->getContent()));
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function listenerProvider(): iterable
    {
        yield 'nothing' => ['', null, '<!DOCTYPEhtml><html><head></head><body></body></html>'];
        yield 'nothing, in the template' => ['@flasher_render', null, '<!DOCTYPEhtml><html><head></head><body></body></html>'];
        yield 'object that has a text' => ['', new HtmlString('<b>Mine</b>'), '<!DOCTYPEhtml><html><head><b>Mine</b></head><body></body></html>'];
    }

    #[DataProvider('pageProvider')]
    public function testMessageThatIsNotUtf8IsShown(string $template): void
    {
        $response = $this->visit($template, fn () => $this->flasher()->success("caf\xe9 cr\u{e8}me"));

        $this->assertSame(["caf\u{FFFD} cr\u{e8}me"], $this->messages((string) $response->getContent()));
    }

    #[DataProvider('givenNonceProvider')]
    public function testPartOfAPageHasTheNonceOfThisPage(string $nonce, bool $isNonce): void
    {
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-PHPFlasher-Script-Nonce' => $nonce, 'X-PHPFlasher-Style-Nonce' => 'abc123']);
        $headers = ['Cache-Control' => 'public, max-age=60'];
        $script = $isNonce ? $nonce : '';

        $response = $this->visit('@flasher_render', fn () => $this->flasher()->success('Saved'), $headers);
        $html = (string) $response->getContent();
        $this->assertSame(['Saved'], $this->messages($html));
        $this->assertMatchesRegularExpression("~<script\b[^>]* nonce='$script'~", $html);
        $this->assertStringContainsString("\"csp_script_nonce\":\"$script\"", $html);
        $this->assertStringContainsString('"csp_style_nonce":"'.($isNonce ? 'abc123' : '').'"', $html);
        $this->assertSame('no-cache, private', $response->headers->get('Cache-Control'));

        // Without a notification, the nonce is still the one of a visitor
        $response = $this->visit('@flasher_render', headers: $headers, path: '/empty');
        $this->assertSame([], $this->messages((string) $response->getContent()));
        $this->assertSame($isNonce ? 'max-age=60, private' : 'max-age=60, public', $response->headers->get('Cache-Control'));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function givenNonceProvider(): iterable
    {
        yield 'a nonce' => ['abcdef', true];
        yield 'no nonce' => ['<!--<script>', false];
    }

    public function testPartOfAPageThatPrintsNothingStaysAsItIs(): void
    {
        $headers = ['X-Requested-With' => 'XMLHttpRequest', 'X-PHPFlasher-Script-Nonce' => 'abcdef', 'X-PHPFlasher-Style-Nonce' => 'abcdef'];
        $response = $this->withHeaders($headers)->visit('<p>Hello</p>', headers: ['Cache-Control' => 'public, max-age=60'] + self::POLICY);

        $this->assertStringNotContainsString('flasher', (string) $response->getContent());
        $response->assertHeader('Cache-Control', 'max-age=60, public');
        $response->assertHeader('Content-Security-Policy', "script-src 'self'");
    }

    #[DefineEnvironment('injectNoAsset')]
    public function testNothingIsAddedToAPageWhenAssetsAreNotInjected(): void
    {
        $response = $this->visit('<p>Hello</p>', fn () => $this->flasher()->success('Saved'), self::POLICY);

        $this->assertStringNotContainsString('flasher', (string) $response->getContent());
        $response->assertHeader('Content-Security-Policy', "script-src 'self'");
    }

    #[DataProvider('templateProvider')]
    public function testUnchangedPageIsNotSentAgain(string $template): void
    {
        $etag = $this->visit($template, middleware: ['web', 'cache.headers:public;max_age=60;etag'])->headers->get('ETag');
        $this->assertNotNull($etag);

        $this->get('/page', ['If-None-Match' => $etag])->assertStatus(304);
    }

    #[DataProvider('pageProvider')]
    public function testHeaderOfAVisitorIsNotInThePage(string $template): void
    {
        $this->visit($template);

        $html = (string) $this->get('/page', ['X-PHPFlasher-Script-Nonce' => '<!--<script>', 'X-PHPFlasher-Style-Nonce' => 'x'])->assertOk()->getContent();

        $this->assertStringContainsString('class="flasher-js"', $html);
        $this->assertStringNotContainsString('<!--', $html);
    }

    #[DataProvider('pageProvider')]
    public function testVisitorDoesNotChooseTheNonceOfAPageWithoutAPolicy(string $template): void
    {
        $this->withHeaders(['X-PHPFlasher-Script-Nonce' => 'chosen', 'X-PHPFlasher-Style-Nonce' => 'chosen']);

        $response = $this->visit($template, fn () => $this->flasher()->success('Saved'), self::POLICY);
        $this->assertScriptOfTheMessageHasTheNonce($response);
        $this->assertStringNotContainsString('chosen', $response->getContent().$response->headers->get('Content-Security-Policy'));

        $response = $this->visit($template, fn () => $this->flasher()->success('Saved'), path: '/no-policy');
        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
        $this->assertStringNotContainsString('chosen', (string) $response->getContent());
    }

    public function testVisitorDoesNotChooseTheNonceOfAPageThatAMiddlewareReturns(): void
    {
        $this->app->instance('page', new class {
            public function handle(): Response
            {
                $page = Blade::render('<html><head></head><body>@flasher_render</body></html>', deleteCachedView: true);

                return new Response($page, 200, ['Content-Security-Policy' => "script-src 'self'"]);
            }
        });

        $response = $this->withHeaders(['X-PHPFlasher-Script-Nonce' => 'chosen', 'X-PHPFlasher-Style-Nonce' => 'chosen'])->visit('<p>Hello</p>', middleware: ['web', 'page']);

        $this->assertStringContainsString('class="flasher-js"', (string) $response->getContent());
        $this->assertStringNotContainsString('chosen', $response->getContent().$response->headers->get('Content-Security-Policy'));
    }

    #[DataProvider('pageProvider')]
    public function testPageWithAMessageIsKeptByNoCache(string $template): void
    {
        $headers = ['Cache-Control' => 'public, max-age=60, s-maxage=600', 'ETag' => '"page"'];

        $response = $this->visit($template, fn () => $this->flasher()->success('Order 123 of Alice'), $headers);
        $this->assertStringContainsString('Order 123 of Alice', (string) $response->getContent());
        $this->assertSame('no-cache, private', $response->headers->get('Cache-Control'));
        $response->assertHeaderMissing('ETag');

        $response = $this->visit($template, null, $headers, '/other');
        $this->assertStringContainsString('class="flasher-js"', (string) $response->getContent());
        $this->assertSame('max-age=60, public, s-maxage=600', $response->headers->get('Cache-Control'));
        $response->assertHeader('ETag', '"page"');
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('unknownScriptProvider')]
    public function testPageThatShowsAMessageIsKeptByNoCacheWhoeverPrintedIt(string $template, array $config): void
    {
        config()->set($config);
        Route::get('/inner', fn () => 'inner');

        $response = $this->visit($template, fn () => $this->flasher()->success('Order 123 of Alice'), ['Cache-Control' => 'public, max-age=60']);

        $this->assertStringContainsString('Order 123 of Alice', (string) $response->getContent());
        $this->assertSame('no-cache, private', $response->headers->get('Cache-Control'));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function unknownScriptProvider(): iterable
    {
        $templates = [
            'the application' => "{!! app('flasher')->render('html') !!}",
            // The application then holds the request of this route
            'the directive after another route' => "@php(app()->handle(Illuminate\Http\Request::create('/inner'))) @flasher_render",
        ];

        foreach ($templates as $name => $template) {
            yield $name => [$template, []];
            yield "$name, on an excluded path" => [$template, ['flasher.excluded_paths' => ['#/page$#']]];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pageProvider(): iterable
    {
        yield 'added to the page' => ['<p>Hello</p>'];
        yield from self::templateProvider();
    }

    public function testEveryPolicyOfThePageIsKept(): void
    {
        $response = $this->visit('<p>Hello</p>', null, ['Content-Security-Policy' => ["script-src 'self'", "frame-ancestors 'none'"]]);

        $policy = implode(', ', $response->headers->all('Content-Security-Policy'));
        $this->assertMatchesRegularExpression("/^script-src 'self' 'unsafe-inline' 'nonce-\w+', frame-ancestors 'none'$/", $policy);
    }

    #[DataProvider('templateProvider')]
    public function testEachPageHasItsOwnNonce(string $template): void
    {
        $nonces = [];
        foreach (['/first', '/second'] as $path) {
            $html = (string) $this->visit($template, null, self::POLICY, $path)->getContent();
            $this->assertSame(1, preg_match("/<script\b[^>]* nonce='([^']+)'/", $html, $matches));
            $nonces[] = $matches[1];
        }

        $this->assertNotSame($nonces[0], $nonces[1]);
    }

    #[DataProvider('chosenNonceProvider')]
    public function testVisitorDoesNotChooseTheNonceOfAPage(string $template, string $chosen): void
    {
        $this->withHeaders(['X-PHPFlasher-Script-Nonce' => $chosen, 'X-PHPFlasher-Style-Nonce' => $chosen]);

        $response = $this->visit($template, fn () => $this->flasher()->success('Saved'), ['Content-Security-Policy' => "script-src 'self'"]);

        $html = (string) $response->getContent();
        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertSame(1, preg_match("/^script-src 'self' 'unsafe-inline' 'nonce-([0-9a-f]{32})'$/", $policy, $matches));
        $this->assertStringContainsString("nonce='$matches[1]'", $html);
        $this->assertSame(['Saved'], $this->messages($html));
        $this->assertStringNotContainsString('chosen', $html);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function chosenNonceProvider(): iterable
    {
        foreach (['added to the page' => ['<p>Hello</p>'], ...iterator_to_array(self::templateProvider())] as $name => [$template]) {
            yield "$name, a nonce" => [$template, 'chosen'];
            yield "$name, a source of scripts" => [$template, "chosen' https://cdn.example.com 'unsafe-eval"];
        }
    }

    public function testNonceGivenInTheTemplateIsUsed(): void
    {
        // A global middleware sets its policy once the page is finished
        $html = (string) $this->visit("@flasher_render([], ['csp_script_nonce' => 'mine'])")->getContent();

        $this->assertStringContainsString(" nonce='mine'", $html);
        $this->assertSame(1, substr_count($html, '"csp_script_nonce":'));
    }

    #[DefineEnvironment('useAView')]
    #[DataProvider('themeProvider')]
    public function testMessageOfTwoHopsIsOnTwoPagesWithATheme(string $theme): void
    {
        $counts = [];
        foreach (['/first' => 2, '/second' => 0, '/third' => 0] as $path => $hops) {
            $before = $hops ? fn () => $this->flasher()->use($theme)->hops($hops)->success('Saved') : null;
            $counts[] = substr_count((string) $this->visit('@flasher_render <x-flasher />', $before, path: $path)->getContent(), 'Saved');
        }

        $this->assertSame([1, 1, 0], $counts);
    }

    #[DefineEnvironment('useAView')]
    public function testMessagesAddedAfterTheTemplateAreShown(): void
    {
        $html = (string) $this->visit("@flasher_render @php(app('flasher')->use('theme.mine')->success('Late') and app('flasher')->success('<!--<script>'))")->getContent();

        $this->assertMatchesRegularExpression('~<body>\s*<div class="notification">Late</div>\s*<script\b[^>]*class="flasher-js"~', $html);
        $this->assertSame(1, substr_count($html, 'Late'));
        $this->assertSame(1, substr_count($html, 'class="flasher-js"'));

        // The browser would take the rest of the page for a comment
        $this->assertSame(['<!--<script>'], $this->messages($html));
        $this->assertStringNotContainsString('<!--', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function themeProvider(): iterable
    {
        yield 'default' => ['flasher'];
        yield 'with a view' => ['theme.mine'];
    }

    protected function useAView(Application $app): void
    {
        $app['config']->set('view.paths', [__DIR__.'/../Fixtures/views']);
        $app['config']->set('flasher.themes.mine', ['view' => 'notification']);
    }

    #[DataProvider('pageProvider')]
    public function testMessageOfTwoHopsIsShownOnceOnEachPage(string $template): void
    {
        $first = $this->visit($template, fn () => $this->flasher()->hops(2)->success('Saved'));
        $this->assertSame(['Saved'], $this->messages((string) $first->getContent()));

        $second = $this->visit($template, path: '/second');
        $this->assertSame(['Saved'], $this->messages((string) $second->getContent()));

        $third = $this->visit($template, path: '/third');
        $this->assertSame([], $this->messages((string) $third->getContent()));

        // Livewire and Turbo do not run a script again when it is the same as one of a page before
        $scripts = array_map(static fn (TestResponse $page): string => strstr((string) $page->getContent(), 'class="flasher-js"') ?: '', [$first, $second]);
        $this->assertNotSame($scripts[0], $scripts[1]);
    }

    #[DataProvider('templateProvider')]
    public function testMessageAddedAfterTheTemplateIsShownToo(string $template): void
    {
        $response = $this->visit("$template @php(app('flasher')->hops(2)->success('Late'))", fn () => $this->flasher()->hops(2)->success('Saved'));

        $this->assertSame(['Saved', 'Late'], $this->messages((string) $response->getContent()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function templateProvider(): iterable
    {
        yield 'directive' => ['@flasher_render'];
        yield 'component' => ['<x-flasher />'];
    }

    /**
     * @param array<string, string|string[]> $headers
     * @param string[]                       $middleware
     *
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function visit(string $template, ?\Closure $before = null, array $headers = [], string $path = '/page', int $status = 200, array $middleware = ['web']): TestResponse
    {
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));

        Route::middleware($middleware)->get($path, function () use ($template, $before, $headers, $status) {
            $before?->__invoke();

            return response(Blade::render("<!DOCTYPE html><html><head></head><body>$template</body></html>", deleteCachedView: true), $status, $headers);
        });

        return $this->get($path)->assertStatus($status);
    }

    /**
     * @param TestResponse<\Symfony\Component\HttpFoundation\Response> $response
     */
    private function assertScriptOfTheMessageHasTheNonce(TestResponse $response): void
    {
        $html = (string) $response->getContent();

        $this->assertSame(1, preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $policy));
        $this->assertSame(1, preg_match_all("~<script\b[^>]* nonce='$policy[1]'~", $html));
        $this->assertMatchesRegularExpression("~<script\b[^>]* nonce='$policy[1]'[^>]*>(?:(?!</script>).)*\"message\":\"Saved\"~s", $html);
    }

    private function flasher(): FlasherInterface
    {
        $flasher = $this->app->make('flasher');
        $this->assertInstanceOf(FlasherInterface::class, $flasher);

        return $flasher;
    }

    /**
     * @return list<string>
     */
    private function messages(string $html): array
    {
        preg_match_all('/options\.push\((\{"envelopes".*\})\);/', $html, $matches);

        $messages = [];
        foreach ($matches[1] as $json) {
            /** @var array{envelopes: list<array{message: string}>} $payload */
            $payload = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
            array_push($messages, ...array_column($payload['envelopes'], 'message'));
        }

        return $messages;
    }

    /**
     * A middleware that changes the page once its template is rendered.
     */
    private function changePage(string $pattern, string $replacement): object
    {
        return new class($pattern, $replacement) {
            public function __construct(private readonly string $pattern, private readonly string $replacement)
            {
            }

            public function handle(Request $request, \Closure $next): Response
            {
                $response = $next($request);

                return $response->setContent((string) preg_replace($this->pattern, $this->replacement, (string) $response->getContent()));
            }
        };
    }
}
