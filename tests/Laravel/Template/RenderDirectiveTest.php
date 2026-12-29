<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Template;

use Flasher\Prime\FlasherInterface;
use Flasher\Tests\Laravel\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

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
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));

        Route::middleware('web')->get('/page', function () {
            $this->flasher()->success('Saved');

            return Blade::render('<!DOCTYPE html><html><head></head><body>@flasher_render</body></html>', deleteCachedView: true);
        });

        $html = (string) $this->get('/page')->assertOk()->getContent();

        $this->assertSame(['Saved'], $this->messages($html));
        $this->assertSame(1, substr_count($html, 'class="flasher-js"'));
        $this->assertGreaterThan(strpos($html, '<body>'), strpos($html, 'class="flasher-js"'));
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
