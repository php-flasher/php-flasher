<?php

declare(strict_types=1);

namespace Flasher\Tests\Laravel;

use Flasher\Laravel\Middleware\SessionMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Orchestra\Testbench\Attributes\DefineEnvironment;

final class LegacyFlashBagConfigTest extends TestCase
{
    #[DefineEnvironment('useLegacyFlashBag')]
    public function testLegacyFlashBagConfigConvertsDangerToError(): void
    {
        $this->startSession();
        $this->app['session']->put('danger', 'Nope');

        $middleware = $this->app->make(SessionMiddleware::class);
        $request = Request::create('/', 'GET');
        $session = $this->app['session']->driver();
        $this->assertInstanceOf(\Illuminate\Contracts\Session\Session::class, $session);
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
        // configurationIsCached() skips normalizeConfig(), so the middleware
        // still sees the published enabled/mapping shape.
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
        $this->assertInstanceOf(\Illuminate\Contracts\Session\Session::class, $session);
        $request->setLaravelSession($session);

        $response = $middleware->handle($request, static fn () => response('ok'));

        $this->assertSame(200, $response->getStatusCode());
    }

    #[DefineEnvironment('disableLegacyFlashBag')]
    public function testLegacyFlashBagCanBeDisabled(): void
    {
        $this->assertFalse($this->app->bound(SessionMiddleware::class));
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
}
