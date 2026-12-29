<?php

declare(strict_types=1);

namespace Flasher\Tests\Symfony\Twig;

use Flasher\Prime\FlasherInterface;
use Flasher\Tests\Symfony\Fixtures\FlasherKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpCache\HttpCache;
use Symfony\Component\HttpKernel\HttpCache\Store;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Twig\Environment;

final class RenderFunctionTest extends TestCase
{
    private const LAYOUT = '<!DOCTYPE html><html><head></head><body>%s</body></html>';

    private FlasherKernel $kernel;

    /** @var array<string, string|null> */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->boot();
    }

    protected function tearDown(): void
    {
        $this->shutdown();

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('pageProvider')]
    public function testScriptHasTheNonceOfThePolicy(array $config, int $status): void
    {
        $this->shutdown();
        $this->boot($config);

        $response = $this->visit(function () use ($status) {
            $this->flasher()->success('Saved');

            return $this->page('{{ flasher_render() }}')->setStatusCode($status);
        });

        $this->assertScriptHasTheNonceOfThePolicy($response);
        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function pageProvider(): iterable
    {
        yield 'page' => [[], 200];
        yield 'refused form' => [[], 422];
        yield 'error page' => [[], 404];
        yield 'excluded path' => [['excluded_paths' => ['#^/#']], 200];
        yield 'no asset injected' => [['inject_assets' => false], 200];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('fragmentProvider')]
    public function testScriptOfAFragmentHasTheNonceOfThePage(array $headers): void
    {
        $response = $this->visit(function (Request $request) use ($headers) {
            $this->flasher()->success('Saved');

            $fragment = $request->duplicate(attributes: ['_controller' => fn () => new Response($this->template('{{ flasher_render() }}'), 200, $headers)]);
            $content = (string) $this->kernel->handle($fragment, HttpKernelInterface::SUB_REQUEST)->getContent();

            return $this->page($content.'{{ flasher_render() }}');
        });

        $this->assertScriptHasTheNonceOfThePolicy($response, 2);
        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function fragmentProvider(): iterable
    {
        yield 'no type' => [[]];
        yield 'its own type' => [['Content-Type' => 'text/html']];
    }

    public function testNonceGivenInTheTemplateIsUsed(): void
    {
        // The policy comes after the page, from the web server for instance
        $response = $this->visit(fn () => new Response($this->template("<html><head></head><body>{{ flasher_render([], 'html', {csp_script_nonce: 'mine'}) }}</body></html>")));

        $this->assertStringContainsString(" nonce='mine'", (string) $response->getContent());
        $this->assertSame(['mine'], $this->nonces((string) $response->getContent()));
    }

    public function testUnchangedPageIsNotSentAgain(): void
    {
        $page = function (Request $request) {
            $response = new Response($this->template(\sprintf(self::LAYOUT, '{{ flasher_render() }}')));
            $response->setEtag(md5((string) $response->getContent()));
            $response->isNotModified($request);

            return $response;
        };

        $etag = $this->visit($page)->headers->get('ETag');
        $this->assertNotNull($etag);

        $this->assertSame(304, $this->visit($page, ['HTTP_IF_NONE_MATCH' => $etag])->getStatusCode());
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('cachedPageProvider')]
    public function testHeaderOfAVisitorIsNotInThePageOfTheNextOnes(array $config, string $template): void
    {
        $this->shutdown();
        $this->boot($config);

        $directory = sys_get_temp_dir().'/flasher-http-cache-'.bin2hex(random_bytes(8));
        $cache = new HttpCache($this->kernel, new Store($directory), null, ['debug' => true]);
        $page = fn () => (new Response($this->template(\sprintf(self::LAYOUT, $template))))->setPublic()->setSharedMaxAge(600);

        $requests = [];
        foreach ([['HTTP_X_PHPFLASHER_SCRIPT_NONCE' => '<!--<script>', 'HTTP_X_PHPFLASHER_STYLE_NONCE' => 'x'], []] as $server) {
            $requests[] = $request = Request::create('/', server: $server);
            $request->attributes->set('_controller', $page);
        }

        $cache->handle($requests[0]);
        $response = $cache->handle($requests[1]);
        (new \Symfony\Component\Filesystem\Filesystem())->remove($directory);

        $this->assertStringContainsString('fresh', (string) $response->headers->get('X-Symfony-Cache'));
        $this->assertStringContainsString('class="flasher-js"', (string) $response->getContent());
        $this->assertStringNotContainsString('<!--', (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function cachedPageProvider(): iterable
    {
        yield 'added to the page' => [[], ''];
        yield 'printed by the template' => [[], '{{ flasher_render() }}'];
        yield 'printed on an excluded path' => [['excluded_paths' => ['#^/#']], '{{ flasher_render() }}'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('viewProvider')]
    public function testMessageAddedAfterTheTemplateIsShown(array $config): void
    {
        $this->shutdown();
        $this->boot($config);

        $response = $this->visit(function () {
            $this->flasher()->success('First');
            $page = $this->page('{{ flasher_render() }}');
            $this->flasher()->success('Second');

            return $page;
        });

        $html = (string) $response->getContent();
        $this->assertSame(1, substr_count($html, 'First'));
        $this->assertSame(1, substr_count($html, 'Second'));
        $this->assertSame(1, substr_count($html, 'class="flasher-js"'));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('viewProvider')]
    public function testMessageOfTwoHopsIsOnTwoPages(array $config): void
    {
        $this->shutdown();
        $this->boot($config);

        $pages = [];
        foreach ([true, false, false] as $added) {
            $response = $this->visit(function (Request $request) use ($added) {
                $request->getSession()->set('seen', true);
                if ($added) {
                    $this->flasher()->hops(2)->success('Saved');
                }

                return $this->page('{{ flasher_render() }} {{ flasher_render() }}');
            });
            $pages[] = substr_count((string) $response->getContent(), 'Saved');
        }

        $this->assertSame([1, 1, 0], $pages);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function viewProvider(): iterable
    {
        yield 'no view' => [[]];
        yield 'a view' => [['plugins' => ['flasher' => ['view' => 'notification.html.twig']]]];
    }

    public function testComponentUsesItsProperties(): void
    {
        $response = $this->visit(function () {
            $this->flasher()->success('First');
            $this->flasher()->success('Second');

            return $this->page("{% include '@FlasherSymfony/components/flasher.html.twig' with {attributes: '', criteria: {limit: 1}, presenter: 'html', context: {csp_script_nonce: 'mine'}} only %}");
        });

        $html = (string) $response->getContent();
        $this->assertStringContainsString(" nonce='mine'", $html);
        $this->assertSame(1, preg_match('/options\.push\((\{"envelopes".*\})\);/', $html, $first));
        $this->assertStringContainsString('"message":"First"', $first[1]);
        $this->assertStringNotContainsString('"message":"Second"', $first[1]);
    }

    public function testMessageOfTwoHopsIsShownOnceOnEachPage(): void
    {
        $page = fn () => $this->page('{{ flasher_render() }}');

        $first = $this->visit(function () use ($page) {
            $this->flasher()->hops(2)->success('Saved');

            return $page();
        });

        $this->assertSame(['Saved'], $this->messages((string) $first->getContent()));
        $this->assertSame(['Saved'], $this->messages((string) $this->visit($page)->getContent()));
        $this->assertSame([], $this->messages((string) $this->visit($page)->getContent()));
    }

    private function assertScriptHasTheNonceOfThePolicy(Response $response, int $count = 1): void
    {
        $this->assertSame(1, preg_match("/script-src 'self' 'unsafe-inline' 'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $policy));
        $this->assertSame($count, preg_match_all("/<script\b[^>]*class=\"flasher-js\" nonce='([^']+)'[^>]*>/", (string) $response->getContent(), $scripts));
        $this->assertSame([$policy[1]], array_values(array_unique([...$scripts[1], ...$this->nonces((string) $response->getContent())])));
    }

    private function boot(array ...$configs): void
    {
        $this->kernel = new FlasherKernel(...$configs);
        $this->kernel->boot();
    }

    private function shutdown(): void
    {
        $this->kernel->shutdown();

        // Symfony registers an exception handler when a debug kernel boots
        restore_exception_handler();
    }

    private function page(string $template): Response
    {
        return new Response($this->template(\sprintf(self::LAYOUT, $template)), 200, ['Content-Type' => 'text/html', 'Content-Security-Policy' => "script-src 'self'"]);
    }

    private function template(string $template): string
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        $this->assertInstanceOf(ContainerInterface::class, $container);
        $twig = $container->get('twig');
        $this->assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate($template)->render();
    }

    /**
     * @param array<string, string> $server
     */
    private function visit(\Closure $controller, array $server = []): Response
    {
        $request = Request::create('/', cookies: $this->cookies, server: $server);
        $request->attributes->set('_controller', $controller);

        $response = $this->kernel->handle($request);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = $cookie->getValue();
        }

        $this->kernel->terminate($request, $response);

        return $response;
    }

    private function flasher(): FlasherInterface
    {
        $flasher = $this->kernel->getContainer()->get('flasher');
        $this->assertInstanceOf(FlasherInterface::class, $flasher);

        return $flasher;
    }

    /**
     * The nonces the script gives to the files it adds.
     *
     * @return list<string>
     */
    private function nonces(string $html): array
    {
        preg_match_all('/"csp_script_nonce":"([^"]*)"/', $html, $matches);

        return array_values(array_unique($matches[1]));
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
