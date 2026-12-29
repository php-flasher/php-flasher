<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel;

use Flasher\Laravel\EventListener\LivewireListener;
use Flasher\Laravel\Middleware\FlasherMiddleware;
use Flasher\Laravel\Middleware\SessionMiddleware;
use Flasher\Prime\Asset\AssetManager;
use Flasher\Prime\FlasherInterface;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Livewire\LivewireManager;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

final class ServiceProviderTest extends TestCase
{
    /**
     * @param class-string<object> $class
     */
    #[DataProvider('servicesDataProvider')]
    public function testContainerContainServices(string $service, string $class): void
    {
        $this->assertTrue($this->app->bound($service));
        $this->assertInstanceOf($class, $this->app->make($service));
    }

    /**
     * @param class-string<object> $expectedClass
     */
    #[DataProvider('flasherAdapterProvider')]
    public function testFlasherCanCreateServicesFromAlias(string $alias, string $expectedClass): void
    {
        /** @var FlasherInterface $flasher */
        $flasher = $this->app->make('flasher');

        $adapter = $flasher->use($alias);
        $this->assertInstanceOf($expectedClass, $adapter);
    }

    public function testMiddlewareIsRegistered(): void
    {
        $this->assertTrue($this->hasMiddleware(FlasherMiddleware::class));
        $this->assertTrue($this->hasMiddleware(SessionMiddleware::class));
    }

    #[DefineEnvironment('disableInjectAssets')]
    public function testFlasherMiddlewareStaysForThePolicyOfTheTemplates(): void
    {
        $this->assertTrue($this->hasMiddleware(FlasherMiddleware::class));
    }

    #[DefineEnvironment('disableFlashBag')]
    public function testSessionMiddlewareDisabled(): void
    {
        $this->assertFalse($this->app->bound(SessionMiddleware::class));
        $this->assertFalse($this->hasMiddleware(SessionMiddleware::class));
    }

    private function hasMiddleware(string $middleware): bool
    {
        $kernel = $this->app->make(Kernel::class);
        $middlewares = $kernel->getMiddlewareGroups()['web'];

        return \in_array($middleware, $middlewares);
    }

    /**
     * @return iterable<int, array<string>>
     */
    public static function servicesDataProvider(): iterable
    {
        yield ['flasher', \Flasher\Prime\Flasher::class];
        yield ['flasher.noty', \Flasher\Noty\Prime\Noty::class];
        yield ['flasher.notyf', \Flasher\Notyf\Prime\Notyf::class];
        yield ['flasher.sweetalert', \Flasher\SweetAlert\Prime\SweetAlert::class];
        yield ['flasher.toastr', \Flasher\Toastr\Prime\Toastr::class];
        yield [FlasherMiddleware::class, FlasherMiddleware::class];
        yield [SessionMiddleware::class, SessionMiddleware::class];
    }

    /**
     * @return iterable<int, array<string>>
     */
    public static function flasherAdapterProvider(): iterable
    {
        yield ['noty', \Flasher\Noty\Prime\Noty::class];
        yield ['notyf', \Flasher\Notyf\Prime\Notyf::class];
        yield ['sweetalert', \Flasher\SweetAlert\Prime\SweetAlert::class];
        yield ['toastr', \Flasher\Toastr\Prime\Toastr::class];
    }

    protected function disableInjectAssets(Application $app): void
    {
        $app['config']->set('flasher.inject_assets', false);
    }

    protected function disableFlashBag(Application $app): void
    {
        $app['config']->set('flasher.flash_bag', false);
    }

    #[DefineEnvironment('setupLivewireMock')]
    public function testLivewireListenerIsRegisteredWhenLivewireIsAvailable(): void
    {
        // The livewire mock was set up in setupLivewireMock
        // After boot, the callAfterResolving callback should have been registered
        // When we resolve 'livewire', the listener should be attached

        // Resolve livewire to trigger the callback
        $livewire = $this->app->make('livewire');

        // If we get here without exception, the listener was registered
        $this->assertInstanceOf(LivewireManager::class, $livewire);
    }

    public function testLivewireListenerIsNotRegisteredWhenLivewireIsNotBound(): void
    {
        $this->assertTrue(class_exists(LivewireManager::class));
        $this->assertFalse($this->app->bound('livewire'));

        $flasher = $this->app->make('flasher');
        $this->assertInstanceOf(FlasherInterface::class, $flasher);
        $flasher->success('Saved');

        $html = Blade::render('@flasher_render', deleteCachedView: true);
        $this->assertStringContainsString('"message":"Saved"', $html);
        $this->assertStringNotContainsString('flasher-theme-livewire-js', $html);
    }

    /**
     * @param array<string, string[]> $groups
     * @param array<string, string[]> $expected
     */
    #[DataProvider('middlewareGroupsProvider')]
    public function testMiddlewareIsAddedToTheWebGroupWhenThereIsOne(array $groups, array $expected): void
    {
        // The kernel of an application that has its own class
        $this->app->singleton(HttpKernel::class, static fn (Application $app): Kernel => new class($app, new Router($app->make('events'), $app), $groups) extends Kernel {
            /**
             * @param array<string, string[]> $groups
             */
            public function __construct(Application $app, Router $router, array $groups)
            {
                $this->middlewareGroups = $groups;

                parent::__construct($app, $router);
            }

            public function setMiddlewareGroups(array $groups): static
            {
                return $this;
            }
        });

        $kernel = $this->app->make(HttpKernel::class);

        $this->assertInstanceOf(Kernel::class, $kernel);
        $this->assertSame($expected, $kernel->getMiddlewareGroups());
    }

    /**
     * @return iterable<string, array{array<string, string[]>, array<string, string[]>}>
     */
    public static function middlewareGroupsProvider(): iterable
    {
        yield 'web' => [['web' => ['first'], 'api' => []], ['web' => ['first', SessionMiddleware::class, FlasherMiddleware::class], 'api' => []]];
        yield 'api only' => [['api' => ['first']], ['api' => ['first']]];
    }

    public function testAssetManagerHasEmptyPublicPathByDefault(): void
    {
        $assetManager = $this->app->make('flasher.asset_manager');
        $this->assertInstanceOf(AssetManager::class, $assetManager);

        // Use an unknown path so the manifest lookup is bypassed and we only
        // exercise the public_path prefixing logic — default is empty ⇒ untouched.
        $this->assertSame('/unknown/file.js', $assetManager->getPath('/unknown/file.js'));
    }

    #[DefineEnvironment('enablePublicPath')]
    public function testAssetManagerAppliesConfiguredPublicPath(): void
    {
        $assetManager = $this->app->make('flasher.asset_manager');

        $this->assertSame('/Symfony/unknown/file.js', $assetManager->getPath('/unknown/file.js'));
    }

    protected function enablePublicPath(Application $app): void
    {
        $app['config']->set('flasher.public_path', '/Symfony');
    }

    protected function setupLivewireMock(Application $app): void
    {
        // Create and bind a mock LivewireManager BEFORE service providers boot
        // Use singleton with factory to allow callAfterResolving to work properly
        $app->singleton('livewire', function () {
            $livewireMock = \Mockery::mock(LivewireManager::class);
            $livewireMock->shouldReceive('listen')
                ->once()
                ->with('dehydrate', \Mockery::type(LivewireListener::class));

            return $livewireMock;
        });
    }
}
