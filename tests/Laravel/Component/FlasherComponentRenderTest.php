<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Component;

use Flasher\Prime\FlasherInterface;
use Flasher\Tests\Laravel\TestCase;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;

final class FlasherComponentRenderTest extends TestCase
{
    #[DataProvider('textProvider')]
    public function testTextIsRenderedAsIs(string $text): void
    {
        $flasher = $this->app->make('flasher');
        $this->assertInstanceOf(FlasherInterface::class, $flasher);
        $flasher->success($text, [], $text);

        $html = Blade::render('<x-flasher />', deleteCachedView: true);

        $this->assertSame(1, preg_match('/options\.push\((\{"envelopes".*\})\);/', $html, $matches));
        $payload = json_decode($matches[1], true, 512, \JSON_THROW_ON_ERROR);
        $this->assertCount(1, $payload['envelopes']);
        $this->assertSame($text, $payload['envelopes'][0]['message']);
        $this->assertSame($text, $payload['envelopes'][0]['title']);

        $this->assertStringNotContainsString('"message"', Blade::render('<x-flasher />', deleteCachedView: true));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function textProvider(): iterable
    {
        yield 'plain text' => ['Saved, "quotes" & <b>tags</b>'];
        yield 'echo' => ['Hello {{ 7 * 7 }}'];
        yield 'raw echo' => ['Hello {!! 7 * 7 !!}'];
        yield 'directive' => ['Hello @if (true) you @endif'];
        yield 'comment' => ['Hello {{-- hidden --}} you'];
    }
}
