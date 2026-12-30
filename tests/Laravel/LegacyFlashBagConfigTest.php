<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel;

use Flasher\Laravel\Middleware\SessionMiddleware;
use Flasher\Noty\Prime\NotyPlugin;
use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Plugin\FlasherPlugin;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

final class LegacyFlashBagConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['APP_CONFIG_CACHE']);

        parent::tearDown();
    }

    #[DefineEnvironment('useLegacyFlashBag')]
    public function testLegacyFlashBagConfigConvertsDangerToError(): void
    {
        $this->startSession();
        $this->app['session']->put('danger', 'Nope');

        $middleware = $this->app->make(SessionMiddleware::class);
        $request = Request::create('/', 'GET');
        $session = $this->app['session']->driver();
        $this->assertInstanceOf(Session::class, $session);
        $request->setLaravelSession($session);

        $response = $middleware->handle($request, static fn () => response('ok'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse($this->app['session']->has('danger'));

        $envelopes = $this->app->make('flasher.storage_manager')->all();
        $this->assertCount(1, $envelopes);
        $this->assertSame('error', $envelopes[0]->getType());
        $this->assertSame('Nope', $envelopes[0]->getMessage());
    }

    #[DefineEnvironment('useLegacyFlashBag')]
    public function testCachedLegacyFlashBagConfigDoesNotCrash(): void
    {
        // Nothing normalizes what is set once the package is started
        $this->app['config']->set('flasher.flash_bag', [
            'enabled' => true,
            'mapping' => [
                'success' => ['success'],
                'error' => ['error', 'danger'],
                'warning' => ['warning', 'alarm'],
                'info' => ['info', 'notice', 'alert'],
            ],
        ]);
        $this->app->forgetInstance(SessionMiddleware::class);

        $this->startSession();
        $middleware = $this->app->make(SessionMiddleware::class);
        $request = Request::create('/', 'GET');
        $session = $this->app['session']->driver();
        $this->assertInstanceOf(Session::class, $session);
        $request->setLaravelSession($session);

        $response = $middleware->handle($request, static fn () => response('ok'));

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testMessageIsShownOnceAfterARedirect(): void
    {
        $this->assertArrayNotHasKey('mapping', (array) $this->app['config']->get('flasher.flash_bag'));
        $this->assertDangerIsShownOnceAsAnError();
    }

    public function testMessageIsShownOnceWithAConfigurationCachedByThePreviousRelease(): void
    {
        $this->assertArrayHasKey('mapping', (array) $this->app['config']->get('flasher.flash_bag'));
        $this->assertDangerIsShownOnceAsAnError();
    }

    public function testCachedLegacyFlashBagCanBeDisabled(): void
    {
        $this->assertArrayHasKey('mapping', (array) $this->app['config']->get('flasher.flash_bag'));
        $this->assertFalse($this->app->bound(SessionMiddleware::class));
    }

    /**
     * @param array<string, mixed>|null $config
     */
    #[DataProvider('partialCacheProvider')]
    public function testMessageIsShownWithACachedConfigurationThatMissesAPart(?array $config, bool $converted, string $kept = ''): void
    {
        $this->assertSame($converted, $this->app->bound(SessionMiddleware::class));

        $this->app['config']->set('app.key', str_repeat('k', 32));
        Route::middleware('web')->get('/save', static function (FlasherInterface $flasher) {
            $flasher->success('Saved');
            $flasher->use('noty')->success('Sent');

            return redirect('/page');
        });
        Route::middleware('web')->get('/page', static fn () => Blade::render('<html><head></head><body>Hello @flasher_render</body></html>'));

        $this->get('/save')->assertRedirect('/page');

        $page = (string) $this->get('/page')->assertOk()->assertSee('Hello')->getContent();
        $this->assertSame([['success', 'Saved'], ['success', 'Sent']], $this->getMessages($page));
        // The default theme and the library have each of their files
        $noty = new NotyPlugin();
        foreach ([(new FlasherPlugin())->getStyles(), ...(array) $noty->getStyles(), ...(array) $noty->getScripts()] as $file) {
            $this->assertStringContainsString($this->inJson($file), $page);
        }
        $this->assertStringContainsString($kept, $page);

        $this->assertSame([], $this->getMessages((string) $this->get('/page')->assertOk()->getContent()));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>|null, 1: bool, 2?: string}> what is cached, whether the messages of Laravel are read, and a part of the page
     */
    public static function partialCacheProvider(): iterable
    {
        $mapping = ['error' => ['error', 'danger']];

        yield 'cached before the installation' => [null, true];
        yield 'one key set by the application' => [['main_script' => '/build/flasher.js'], true, 'flasher.js'];
        yield 'cached by v1' => [['default' => 'flasher', 'flash_bag' => ['enabled' => true, 'mapping' => $mapping]], true];
        yield 'cached by v1, with themes' => [['default' => 'flasher', 'themes' => []], true];
        yield 'cached by v1, without the conversion' => [['default' => 'flasher', 'flash_bag' => ['enabled' => false, 'mapping' => $mapping]], false];
        // One part at a time: the others do not have it completed
        foreach (['plugins', 'themes', 'presets', 'filter', 'flash_bag'] as $key) {
            yield "all but \"$key\"" => [array_diff_key((new FlasherPlugin())->normalizeConfig(), [$key => true]), true];
        }
        yield 'cached by v1, with its styles' => [['default' => 'flasher', 'styles' => ['cdn' => ['https://cdn.example.com/flasher.min.css'], 'local' => ['/vendor/flasher/flasher.min.css']]], true, 'cdn.example.com'];
        yield 'options of a library that was not installed' => [(new FlasherPlugin())->normalizeConfig(['plugins' => ['noty' => ['options' => ['timeout' => 1000]]]]), true, '"noty":{"timeout":1000}'];
        yield 'a library that is false' => [(new FlasherPlugin())->normalizeConfig(['plugins' => ['noty' => false]]), true];
        $noty = (new NotyPlugin())->normalizeConfig([]);
        foreach (['scripts', 'styles'] as $key) {
            yield "all but the $key of a library" => [(new FlasherPlugin())->normalizeConfig(['plugins' => ['noty' => array_diff_key($noty, [$key => true])]]), true];
        }
        yield 'all but the default library' => [['plugins' => ['noty' => $noty]] + (new FlasherPlugin())->normalizeConfig(), true];
    }

    public function testFileThatV1PublishedIsRead(): void
    {
        $page = $this->assertFlashIsShownOnceAsAnError('failure');

        $this->assertStringContainsString($this->inJson('https://cdn.example.com/flasher.min.css'), $page);
    }

    public function testCachedConfigurationKeepsWhatItSays(): void
    {
        $config = $this->app['config'];

        $this->assertSame('/build/flasher.js', $config->get('flasher.main_script'));
        $this->assertSame('Mine', $config->get('flasher.presets.created.message'));
        $this->assertSame('The resource was saved', $config->get('flasher.presets.saved.message'));
    }

    public function testLivewireStartsWithAConfigurationCachedBeforeTheInstallation(): void
    {
        $this->assertTrue($this->app->resolved('livewire'));
        $this->assertTrue($this->app->resolved('flasher'));
        $this->assertIsArray($this->app['config']->get('flasher.themes.amber'));
    }

    public function testLegacyFlashBagCanBeDisabledWithoutMapping(): void
    {
        $this->assertFalse($this->app['config']->get('flasher.flash_bag'));
        $this->assertFalse($this->app->bound(SessionMiddleware::class));
    }

    #[DefineEnvironment('disableLegacyFlashBag')]
    public function testLegacyFlashBagCanBeDisabled(): void
    {
        $this->assertFalse($this->app->bound(SessionMiddleware::class));
    }

    #[DataProvider('emptyFlashBagProvider')]
    #[DefineEnvironment('useProvidedFlashBag')]
    public function testApplicationTurnsTheConversionOffWhenItStarts(mixed $flashBag): void
    {
        $this->assertSame($flashBag, $this->app['config']->get('flasher.flash_bag'));
        $this->assertFalse($this->app->bound(SessionMiddleware::class));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function emptyFlashBagProvider(): iterable
    {
        yield 'false' => [false];
        yield 'null' => [null];
        yield 'empty list' => [[]];
        yield 'zero' => [0];
        yield 'empty text' => [''];
    }

    #[DefineEnvironment('useFlashBagTrue')]
    public function testApplicationTurnsTheConversionOnWhenItStarts(): void
    {
        $this->assertDangerIsShownOnceAsAnError();
    }

    #[DefineEnvironment('useErrorsOnly')]
    public function testApplicationKeepsTheTypesItTakesOutWhenItStarts(): void
    {
        $this->startSession();
        $session = $this->app['session']->driver();
        $this->assertInstanceOf(Session::class, $session);
        $session->put(['success' => 'Saved', 'danger' => 'Nope']);

        $request = Request::create('/');
        $request->setLaravelSession($session);
        $this->app->make(SessionMiddleware::class)->handle($request, static fn () => response('ok'));

        $this->assertSame('Saved', $session->get('success'));
        $this->assertFalse($session->has('danger'));
    }

    protected function getPackageProviders($app): array
    {
        $providers = parent::getPackageProviders($app);

        // Livewire is made before the package starts
        return str_starts_with($this->name(), 'testLivewire') ? [LivewireServiceProvider::class, ...$providers] : $providers;
    }

    /**
     * What a test sets here is what the package reads. Once "defineEnvironment" is called, it has read it and is not
     * started: a provider of the application changes the configuration there.
     */
    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $mapping = ['error' => ['error', 'danger']];

        match ($this->name()) {
            'testMessageIsShownOnceAfterARedirect' => $app['config']->set('flasher.flash_bag', ['enabled' => true, 'mapping' => $mapping]),
            'testFileThatV1PublishedIsRead' => $app['config']->set('flasher', [
                'default' => 'flasher',
                'root_script' => ['cdn' => 'https://cdn.example.com/flasher.min.js', 'local' => '/vendor/flasher/flasher.min.js'],
                'styles' => ['cdn' => 'https://cdn.example.com/flasher.min.css', 'local' => '/vendor/flasher/flasher.min.css'],
                'use_cdn' => true,
                'auto_translate' => true,
                'auto_render' => true,
                'flash_bag' => ['enabled' => true, 'mapping' => ['error' => ['failure']]],
                'filter_criteria' => ['limit' => 5],
            ]),
            'testLegacyFlashBagCanBeDisabledWithoutMapping' => $app['config']->set('flasher.flash_bag', ['enabled' => false]),
            'testMessageIsShownOnceWithAConfigurationCachedByThePreviousRelease' => $this->cacheConfiguration($app, ['enabled' => true, 'mapping' => $mapping]),
            'testCachedLegacyFlashBagCanBeDisabled' => $this->cacheConfiguration($app, ['enabled' => false, 'mapping' => $mapping]),
            'testLivewireStartsWithAConfigurationCachedBeforeTheInstallation' => $this->setCachedConfiguration($app, null),
            'testCachedConfigurationKeepsWhatItSays' => $this->setCachedConfiguration($app, ['main_script' => '/build/flasher.js', 'presets' => ['created' => 'Mine']]),
            'testMessageIsShownWithACachedConfigurationThatMissesAPart' => $this->setCachedConfiguration($app, $this->getCachedConfiguration()),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $flashBag the legacy keys
     */
    private function cacheConfiguration(Application $app, array $flashBag): void
    {
        // The previous release merged them with the default types, and "config:cache" kept the result
        $config = (new FlasherPlugin())->normalizeConfig();
        $config['flash_bag'] = array_merge((array) $config['flash_bag'], $flashBag);

        $this->setCachedConfiguration($app, $config);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function getCachedConfiguration(): ?array
    {
        $config = $this->providedData()[0];

        return \is_array($config) ? $config : null;
    }

    /**
     * @param array<array-key, mixed>|null $config
     */
    private function setCachedConfiguration(Application $app, ?array $config): void
    {
        $app['config']->set('flasher', $config);

        // Laravel 11 and the first releases of 12 look for the file each time, the next ones remember whether it was there
        $_SERVER['APP_CONFIG_CACHE'] = __FILE__;
        $app->instance('config_loaded_from_cache', true);
    }

    protected function useLegacyFlashBag(Application $app): void
    {
        $app['config']->set('flasher.flash_bag', [
            'enabled' => true,
            'mapping' => [
                'success' => ['success'],
                'error' => ['error', 'danger'],
                'warning' => ['warning', 'alarm'],
                'info' => ['info', 'notice', 'alert'],
            ],
        ]);
    }

    protected function disableLegacyFlashBag(Application $app): void
    {
        $app['config']->set('flasher.flash_bag', [
            'enabled' => false,
            'mapping' => [
                'success' => ['success'],
            ],
        ]);
    }

    protected function useProvidedFlashBag(Application $app): void
    {
        $app['config']->set('flasher.flash_bag', $this->providedData()[0]);
    }

    protected function useFlashBagTrue(Application $app): void
    {
        $app['config']->set('flasher.flash_bag', true);
    }

    protected function useErrorsOnly(Application $app): void
    {
        $app['config']->set('flasher.flash_bag', ['error' => ['danger']]);
    }

    private function assertDangerIsShownOnceAsAnError(): void
    {
        $this->assertFlashIsShownOnceAsAnError('danger');
    }

    /**
     * @return string the page that shows it
     */
    private function assertFlashIsShownOnceAsAnError(string $key): string
    {
        $this->app['config']->set('app.key', str_repeat('k', 32));
        Route::middleware('web')->get('/save', static fn () => redirect('/page')->with($key, 'Nope'));
        Route::middleware('web')->get('/page', static fn () => '<html><head></head><body>'.json_encode(session($key)).'</body></html>');

        $this->get('/save')->assertRedirect('/page');

        $page = (string) $this->get('/page')->assertOk()->getContent();
        $this->assertSame([['error', 'Nope']], $this->getMessages($page));
        $this->assertStringContainsString('<body>null', $page);

        $this->assertSame([], $this->getMessages((string) $this->get('/page')->assertOk()->getContent()));

        return $page;
    }

    private function inJson(string $text): string
    {
        return trim((string) json_encode($text), '"');
    }

    /**
     * @return list<array{string, string}> the type and the text of each notification of the page
     */
    private function getMessages(string $page): array
    {
        $messages = [];
        preg_match_all('/options\.push\((\{.*})\);/', $page, $matches);

        foreach ($matches[1] as $json) {
            /** @var array{envelopes: list<array{type: string, message: string}>} $options */
            $options = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);

            foreach ($options['envelopes'] as $envelope) {
                $messages[] = [$envelope['type'], $envelope['message']];
            }
        }

        return $messages;
    }
}
