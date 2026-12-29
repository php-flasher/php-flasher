<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Template;

use Flasher\Prime\FlasherInterface;
use Flasher\Tests\Laravel\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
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
    #[DataProvider('themeProvider')]
    public function testMessageOfAThemeAddedAfterTheTemplateIsShown(string $theme): void
    {
        $html = (string) $this->visit("@flasher_render @php(app('flasher')->use('$theme')->success('Late'))")->getContent();

        $this->assertSame(1, substr_count($html, 'Late'));
        $this->assertSame(1, substr_count($html, 'class="flasher-js"'));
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
}
