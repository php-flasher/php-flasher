<?php

declare(strict_types=1);

namespace Flasher\Tests\Symfony\Twig;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\Csp\ContentSecurityPolicyHandlerInterface;
use Flasher\Prime\Notification\Envelope;
use Flasher\Prime\Response\Presenter\HtmlPresenter;
use Flasher\Prime\Response\Presenter\PresenterInterface;
use Flasher\Prime\Response\Response as PrimeResponse;
use Flasher\Prime\Response\ResponseManager;
use Flasher\Tests\Symfony\Fixtures\FlasherKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpCache\HttpCache;
use Symfony\Component\HttpKernel\HttpCache\Store;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Twig\Environment;

final class RenderFunctionTest extends TestCase
{
    private const LAYOUT = '<!DOCTYPE html><html><head></head><body>%s</body></html>';

    private ?FlasherKernel $kernel = null;

    /** @var array<string, string|null> */
    private array $cookies = [];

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

    #[DataProvider('changedPageProvider')]
    public function testPageThatChangesAfterItsTemplateShowsTheMessageOnce(string $pattern, string $replacement): void
    {
        $dispatcher = $this->kernel()->getContainer()->get('event_dispatcher');
        $this->assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::RESPONSE, static function (ResponseEvent $event) use ($pattern, $replacement): void {
            $event->getResponse()->setContent((string) preg_replace($pattern, $replacement, (string) $event->getResponse()->getContent()));
        });

        $response = $this->visit(function () {
            $this->flasher()->hops(2)->success('Saved');

            return $this->page('{{ flasher_render() }}');
        });

        $this->assertScriptHasTheNonceOfThePolicy($response);
        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function changedPageProvider(): iterable
    {
        yield 'spaces collapsed' => ['~\s+~', ' '];
        yield 'spaces and comments removed' => ['~/\*.*?\*/|\s+~', ' '];
        yield 'last semicolons removed' => ['~;(?=\s*\})~', ''];
        yield 'files on another host' => ['~\\\\?/vendor\\\\?/~', 'https://cdn.example.com$0'];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('sessionProvider')]
    public function testMessageOfAVisitorIsNotForTheNextOne(bool $hasSession, array $attributes): void
    {
        $this->kernel = new FlasherKernel(hasSession: $hasSession);
        $this->kernel->boot();

        // A worker keeps the kernel from one request to the next
        $this->visit(function () {
            $this->flasher()->success('Order 123 of Alice');

            return new JsonResponse();
        }, attributes: $attributes);

        $response = $this->visit(fn () => new Response($this->template(\sprintf(self::LAYOUT, ''))), attributes: $attributes);

        $this->assertStringContainsString('class="flasher-js"', (string) $response->getContent());
        $this->assertSame([], $this->messages((string) $response->getContent()));
    }

    /**
     * @return iterable<string, array{bool, array<string, mixed>}>
     */
    public static function sessionProvider(): iterable
    {
        yield 'application that has no session' => [false, []];
        yield 'stateless page' => [true, ['_stateless' => true]];
    }

    public function testPolicyThatIsDisabledForAPageIsBackForTheNextOne(): void
    {
        $this->visit(function () {
            $cspHandler = $this->service('flasher.csp_handler');
            $this->assertInstanceOf(ContentSecurityPolicyHandlerInterface::class, $cspHandler);
            $cspHandler->disableCsp();

            return $this->page('');
        });

        $this->assertScriptHasTheNonceOfThePolicy($this->visit(fn () => $this->page('')));
    }

    public function testMessageOfAFragmentThatHasNoSessionIsOnThePage(): void
    {
        $response = $this->visit(function () {
            $fragment = Request::create('/fragment');
            $fragment->attributes->set('_controller', function () {
                $this->flasher()->success('Saved');

                return new Response();
            });
            $this->kernel()->handle($fragment, HttpKernelInterface::SUB_REQUEST);

            return $this->page('');
        });

        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
    }

    public function testNotificationIsTranslatedOnEachOfItsPages(): void
    {
        $page = function (string $locale, bool $isNew): string {
            $response = $this->visit(function () use ($locale, $isNew) {
                $translator = $this->service('translator');
                $this->assertInstanceOf(LocaleAwareInterface::class, $translator);
                $translator->setLocale($locale);

                if ($isNew) {
                    $this->flasher()->hops(2)->success('success');
                }

                return $this->page('{{ flasher_render() }}');
            });

            return implode('', $this->messages((string) $response->getContent()));
        };

        $this->assertSame('Succès', $page('fr', true));
        $this->assertSame('Success', $page('en', false));
    }

    public function testTextOfAVisitorIsNoPlaceForAMessage(): void
    {
        $field = \sprintf('<input name="q" value="%s onfocus=alert(1) autofocus y">', HtmlPresenter::FLASHER_REPLACE_ME);

        foreach ([$field, "{{ flasher_render() }}$field"] as $template) {
            $response = $this->visit(function () use ($template) {
                $page = $this->page($template);
                $this->flasher()->success('No result');

                return $page;
            });

            $html = (string) $response->getContent();
            $this->assertStringContainsString($field, $html);
            $this->assertSame(['No result'], $this->messages($html));
        }
    }

    public function testRefusedFormShowsItsMessage(): void
    {
        $response = $this->visit(function () {
            $this->flasher()->error('Correct the form');

            return $this->page('')->setStatusCode(422);
        });

        $this->assertSame(['Correct the form'], $this->messages((string) $response->getContent()));
    }

    public function testNothingIsAddedToAPageWhenAssetsAreNotInjected(): void
    {
        $page = function () {
            $this->flasher()->success('Saved');

            return $this->page('<p>Hello</p>');
        };

        $this->assertSame(['Saved'], $this->messages((string) $this->visit($page)->getContent()));

        $this->boot(['inject_assets' => false]);
        $response = $this->visit($page);
        $this->assertStringNotContainsString('flasher', (string) $response->getContent());
        $this->assertSame("script-src 'self'", $response->headers->get('Content-Security-Policy'));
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
            $content = (string) $this->kernel()->handle($fragment, HttpKernelInterface::SUB_REQUEST)->getContent();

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
        $this->boot($config);

        $directory = sys_get_temp_dir().'/flasher-http-cache-'.bin2hex(random_bytes(8));
        $cache = new HttpCache($this->kernel(), new Store($directory), null, ['debug' => true]);
        $page = fn () => (new Response($this->template(\sprintf(self::LAYOUT, $template))))->setPublic()->setSharedMaxAge(600);

        $requests = [];
        foreach ([['HTTP_X_PHPFLASHER_SCRIPT_NONCE' => '<!--<script>', 'HTTP_X_PHPFLASHER_STYLE_NONCE' => 'x'], []] as $server) {
            $requests[] = $request = Request::create('/', server: $server);
            $request->attributes->set('_controller', $page);
        }

        $cache->handle($requests[0]);
        $response = $cache->handle($requests[1]);
        (new Filesystem())->remove($directory);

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
        $this->assertStringContainsString([] === $config ? '"message":"Second"' : '<div class="notification">Second</div>', $html);
        $this->assertSame(1, substr_count($html, 'class="flasher-js"'));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('viewProvider')]
    public function testMessageOfTwoHopsIsOnTwoPages(array $config): void
    {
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

    #[DataProvider('componentProvider')]
    public function testComponentShowsTheMessages(string $template, string $tag): void
    {
        $this->boot(components: true);

        $response = $this->visit(function () use ($template) {
            $this->flasher()->success('Saved');

            return $this->page($template);
        });

        $this->assertScriptHasTheNonceOfThePolicy($response);
        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
        $this->assertMatchesRegularExpression("~$tag~", (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function componentProvider(): iterable
    {
        yield 'tag' => ['<twig:flasher />', '<div\s*>'];
        yield 'function' => ["{{ component('flasher') }}", '<div\s*>'];
        yield 'attribute' => ['<twig:flasher class="messages" />', '<div\s+class="messages">'];
    }

    #[DataProvider('dataPresenterProvider')]
    public function testComponentShowsThePresentersThatGiveNoText(string $presenter): void
    {
        $this->boot(['inject_assets' => false], components: true);

        $response = $this->visit(function () use ($presenter) {
            $this->flasher()->success('Saved <b>now</b>');

            return $this->page("<twig:flasher presenter=\"$presenter\" />");
        });

        $this->assertSame(1, preg_match('~<div\b[^>]*>\s*(\{.*\})\s*</div>~', (string) $response->getContent(), $matches));
        /** @var array{envelopes: list<array{message: string}>} $data */
        $data = json_decode(html_entity_decode($matches[1]), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertSame(['Saved <b>now</b>'], array_column($data['envelopes'], 'message'));
        $this->assertStringNotContainsString('<b>', (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dataPresenterProvider(): iterable
    {
        yield 'json' => ['json'];
        yield 'array' => ['array'];
    }

    public function testComponentUsesItsProperties(): void
    {
        $this->boot(['inject_assets' => false], components: true);

        $response = $this->visit(function () {
            $this->flasher()->success('First');
            $this->flasher()->success('Second');
            $responseManager = $this->service('flasher.response_manager');
            $this->assertInstanceOf(ResponseManager::class, $responseManager);
            $responseManager->addPresenter('text', new class implements PresenterInterface {
                public function render(PrimeResponse $response): string
                {
                    return implode(', ', array_map(static fn (Envelope $envelope): string => $envelope->getMessage(), $response->getEnvelopes()));
                }
            });

            return $this->page("{{ component('flasher', {criteria: {limit: 1}, context: {csp_script_nonce: 'mine'}}) }}<pre>{{ component('flasher', {presenter: 'text'}) }}</pre>");
        });

        $html = (string) $response->getContent();
        $this->assertStringContainsString(" nonce='mine'", $html);
        $this->assertSame(['First'], $this->messages($html));
        $this->assertMatchesRegularExpression('~<pre><div >\s*Second\s*</div>\s*</pre>~', $html);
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

    /**
     * @param array<string, mixed> $config
     */
    private function boot(array $config = [], bool $components = false): FlasherKernel
    {
        $this->shutdown();

        $this->kernel = new FlasherKernel(configs: [$config], components: $components);
        $this->kernel->boot();

        return $this->kernel;
    }

    private function kernel(): FlasherKernel
    {
        return $this->kernel ?? $this->boot();
    }

    private function shutdown(): void
    {
        if (null === $this->kernel) {
            return;
        }

        $this->kernel->shutdown();
        $this->kernel = null;

        // Symfony registers an exception handler when a debug kernel boots
        restore_exception_handler();
    }

    private function page(string $template): Response
    {
        return new Response($this->template(\sprintf(self::LAYOUT, $template)), 200, ['Content-Type' => 'text/html', 'Content-Security-Policy' => "script-src 'self'"]);
    }

    private function template(string $template): string
    {
        $twig = $this->service('twig');
        $this->assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate($template)->render();
    }

    private function service(string $name): ?object
    {
        $container = $this->kernel()->getContainer()->get('test.service_container');
        $this->assertInstanceOf(ContainerInterface::class, $container);

        return $container->get($name);
    }

    /**
     * @param array<string, string> $server
     * @param array<string, mixed>  $attributes
     */
    private function visit(\Closure $controller, array $server = [], array $attributes = []): Response
    {
        $request = Request::create('/', cookies: $this->cookies, server: $server);
        $request->attributes->add(['_controller' => $controller] + $attributes);

        $response = $this->kernel()->handle($request);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = $cookie->getValue();
        }

        $this->kernel()->terminate($request, $response);

        return $response;
    }

    private function flasher(): FlasherInterface
    {
        $flasher = $this->kernel()->getContainer()->get('flasher');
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
