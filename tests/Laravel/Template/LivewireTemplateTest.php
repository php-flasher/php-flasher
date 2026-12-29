<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Template;

use Flasher\Tests\Laravel\TestCase;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Component;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\Attributes\DefineEnvironment;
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
        $this->assertSame([['Saved'], []], $this->update('save', null));

        // The other one is for the next page
        $this->assertStringContainsString('"message":"Saved"', (string) $this->get('/rows')->assertOk()->getContent());
        $this->assertStringNotContainsString('"message":"Saved"', (string) $this->get('/rows')->assertOk()->getContent());
    }

    #[DefineEnvironment('limitToOneMessage')]
    public function testLimitIsForEachComponentOfAnUpdate(): void
    {
        $this->assertSame([['Saved'], ['Sent']], $this->update('save', 'send'));
    }

    public function testMessageOfAComponentThatRedirectsIsForTheNextPage(): void
    {
        $this->assertSame([[], []], $this->update('leave', null));

        $this->assertStringContainsString('"message":"Bye"', (string) $this->get('/rows')->assertOk()->getContent());
    }

    public function testMessageThatIsNotUtf8IsSent(): void
    {
        $this->assertSame([["caf\u{FFFD}"], []], $this->update('order', null));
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
     * Calls an action of each of the two components of a page, in one request.
     *
     * @return list<list<string>> the messages sent to each component
     */
    private function update(?string ...$actions): array
    {
        Livewire::component('row', new class extends Component {
            public function save(): void
            {
                app('flasher')->hops(2)->success('Saved');
            }

            public function send(): void
            {
                app('flasher')->success('Sent');
            }

            public function order(): void
            {
                app('flasher')->success("caf\xe9");
            }

            public function leave(): void
            {
                app('flasher')->success('Bye');
                $this->redirect('/rows');
            }

            public function render(): string
            {
                return '<div>Row</div>';
            }
        });
        Route::middleware('web')->get('/rows', fn () => Blade::render("<html><head></head><body>@livewire('row', key('a')) @livewire('row', key('b'))</body></html>", deleteCachedView: true));

        $this->assertSame(2, preg_match_all('/wire:snapshot="([^"]+)"/', (string) $this->get('/rows')->assertOk()->getContent(), $snapshots));
        $components = array_map(static fn (string $snapshot, ?string $action): array => [
            'snapshot' => html_entity_decode($snapshot, \ENT_QUOTES),
            'updates' => [],
            'calls' => null === $action ? [] : [['path' => '', 'method' => $action, 'params' => []]],
        ], $snapshots[1], $actions);

        $update = $this->postJson('/livewire/update', ['_token' => csrf_token(), 'components' => $components], ['X-Livewire' => 'true'])->assertOk();

        $messages = [];
        /** @var array{effects: array{dispatches?: list<array{params: array{envelopes: list<array{message: string}>}}>}} $component */
        foreach ((array) $update->json('components') as $component) {
            $messages[] = array_merge([], ...array_map(static fn (array $dispatch): array => array_column($dispatch['params']['envelopes'], 'message'), $component['effects']['dispatches'] ?? []));
        }

        return $messages;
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

    protected function limitToOneMessage(Application $app): void
    {
        $app['config']->set('flasher.filter', ['limit' => 1]);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
    }
}
