<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Template;

use Flasher\Tests\Laravel\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The browser does not run a script that comes in the HTML of an update: the messages are sent with the update.
 */
final class LivewireTemplateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Livewire keeps the compiled template from one run to the next
        $this->artisan('view:clear');
    }

    #[DataProvider('templateProvider')]
    public function testMessageOfAnActionIsSentWithTheUpdate(string $template): void
    {
        $component = Livewire::test(new class extends Component {
            public string $template = '';

            public function save(): void
            {
                app('flasher')->success('Saved');
            }

            public function render(): string
            {
                return "<div>{$this->template}</div>";
            }
        }, ['template' => $template]);

        $component->call('save')
            ->assertDispatched('flasher:render', static fn (string $event, array $params): bool => ['Saved'] === array_column($params['envelopes'], 'message'))
            ->assertDontSeeHtml('flasher-js');
    }

    public function testMessageOfTwoHopsIsSentOnceInAnUpdateOfTwoComponents(): void
    {
        Livewire::component('row', new class extends Component {
            public function save(): void
            {
                app('flasher')->hops(2)->success('Saved');
            }

            public function render(): string
            {
                return '<div>Row</div>';
            }
        });
        Route::middleware('web')->get('/rows', fn () => Blade::render("<html><head></head><body>@livewire('row', key('a')) @livewire('row', key('b'))</body></html>", deleteCachedView: true));

        $this->assertSame(2, preg_match_all('/wire:snapshot="([^"]+)"/', (string) $this->get('/rows')->assertOk()->getContent(), $snapshots));
        $components = array_map(static fn (string $snapshot, array $calls): array => ['snapshot' => html_entity_decode($snapshot, \ENT_QUOTES), 'updates' => [], 'calls' => $calls], $snapshots[1], [[['path' => '', 'method' => 'save', 'params' => []]], []]);

        $update = $this->postJson('/livewire/update', ['_token' => csrf_token(), 'components' => $components], ['X-Livewire' => 'true'])->assertOk();

        $messages = [];
        /** @var array{effects: array{dispatches?: list<array{params: array{envelopes: list<array{message: string}>}}>}} $component */
        foreach ((array) $update->json('components') as $component) {
            foreach ($component['effects']['dispatches'] ?? [] as $dispatch) {
                array_push($messages, ...array_column($dispatch['params']['envelopes'], 'message'));
            }
        }
        $this->assertSame(['Saved'], $messages);

        // The other one is for the next page
        $this->assertStringContainsString('"message":"Saved"', (string) $this->get('/rows')->assertOk()->getContent());
        $this->assertStringNotContainsString('"message":"Saved"', (string) $this->get('/rows')->assertOk()->getContent());
    }

    public function testScriptsForLivewireHaveTheNonceOfThePolicy(): void
    {
        Route::middleware('web')->get('/page', fn () => response(Blade::render('<html><head></head><body>@flasher_render</body></html>', deleteCachedView: true), 200, ['Content-Security-Policy' => "script-src 'self'"]));

        $response = $this->get('/page')->assertOk();

        $this->assertSame(1, preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $policy));
        preg_match_all('/<script\b[^>]*class="([^"]+)"[^>]*>/', (string) $response->getContent(), $scripts);
        $this->assertEqualsCanonicalizing(['flasher-js', 'flasher-theme-livewire-js', 'flasher-noty-livewire-js', 'flasher-notyf-livewire-js', 'flasher-sweetalert-promise-js', 'flasher-toastr-livewire-js'], $scripts[1]);
        foreach ($scripts[0] as $tag) {
            $this->assertStringContainsString(" nonce='{$policy[1]}'", $tag);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function templateProvider(): iterable
    {
        yield 'nothing' => [''];
        yield 'directive' => ['@flasher_render'];
        yield 'component' => ['<x-flasher />'];
    }

    /**
     * @return array<class-string<ServiceProvider>>
     */
    protected function getPackageProviders($app): array
    {
        return [LivewireServiceProvider::class, ...parent::getPackageProviders($app)];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
    }
}
