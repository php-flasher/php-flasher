<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel\Template;

use Flasher\Tests\Laravel\TestCase;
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
