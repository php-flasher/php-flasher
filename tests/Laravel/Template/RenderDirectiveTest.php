<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Template;

use Flasher\Prime\FlasherInterface;
use Flasher\Tests\Laravel\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

final class RenderDirectiveTest extends TestCase
{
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
        $response = $this->visit($template, fn () => $this->flasher()->success('Saved'), ['Content-Security-Policy' => "script-src 'self'"]);

        $html = (string) $response->getContent();
        $this->assertSame(['Saved'], $this->messages($html));
        $this->assertSame(1, preg_match("/script-src 'self' 'unsafe-inline' 'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $policy));
        $this->assertSame(1, preg_match_all('/<script\b[^>]*class="flasher-js"[^>]*>/', $html, $scripts));
        $this->assertStringContainsString(" nonce='{$policy[1]}'", $scripts[0][0]);
        // The main script is added by this one, with the same nonce
        $this->assertStringContainsString("tag.setAttribute('nonce', \"{$policy[1]}\");", $html);
    }

    #[DataProvider('templateProvider')]
    public function testEachPageHasItsOwnNonce(string $template): void
    {
        $nonces = [];
        foreach (['/first', '/second'] as $path) {
            $html = (string) $this->visit($template, null, ['Content-Security-Policy' => "script-src 'self'"], $path)->getContent();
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
        $html = Blade::render("@flasher_render([], ['csp_script_nonce' => 'mine'])", deleteCachedView: true);

        $this->assertStringContainsString(" nonce='mine'", $html);
    }

    #[DataProvider('templateProvider')]
    public function testMessageOfTwoHopsIsShownOnceOnEachPage(string $template): void
    {
        $first = $this->visit($template, fn () => $this->flasher()->hops(2)->success('Saved'));
        $this->assertSame(['Saved'], $this->messages((string) $first->getContent()));

        $second = $this->visit($template, path: '/second');
        $this->assertSame(['Saved'], $this->messages((string) $second->getContent()));

        $third = $this->visit($template, path: '/third');
        $this->assertSame([], $this->messages((string) $third->getContent()));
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
     * @param array<string, string> $headers
     *
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function visit(string $template, ?\Closure $before = null, array $headers = [], string $path = '/page'): TestResponse
    {
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));

        Route::middleware('web')->get($path, function () use ($template, $before, $headers) {
            $before?->__invoke();

            return response(Blade::render("<!DOCTYPE html><html><head></head><body>$template</body></html>", deleteCachedView: true), 200, $headers);
        });

        return $this->get($path)->assertOk();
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
