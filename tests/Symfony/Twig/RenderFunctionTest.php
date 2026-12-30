<?php

declare(strict_types=1);

namespace Flasher\Tests\Symfony\Twig;

use Flasher\Prime\FlasherInterface;
use Flasher\Tests\Symfony\Fixtures\FlasherKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Twig\Environment;

final class RenderFunctionTest extends TestCase
{
    private FlasherKernel $kernel;

    /** @var array<string, string|null> */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->kernel = new FlasherKernel();
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();

        // Symfony registers an exception handler when a debug kernel boots
        restore_exception_handler();

        parent::tearDown();
    }

    public function testScriptHasTheNonceOfThePolicy(): void
    {
        $response = $this->visit(function () {
            $this->flasher()->success('Saved');

            return $this->page('{{ flasher_render() }}');
        });

        $this->assertScriptHasTheNonceOfThePolicy($response);
        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
    }

    public function testScriptOfAFragmentHasTheNonceOfThePage(): void
    {
        $response = $this->visit(function (Request $request) {
            $this->flasher()->success('Saved');

            $fragment = $request->duplicate(attributes: ['_controller' => fn () => $this->page('{{ flasher_render() }}', '%s')]);

            return $this->page((string) $this->kernel->handle($fragment, HttpKernelInterface::SUB_REQUEST)->getContent());
        });

        $this->assertScriptHasTheNonceOfThePolicy($response);
        $this->assertSame(['Saved'], $this->messages((string) $response->getContent()));
    }

    public function testNonceGivenInTheTemplateIsUsed(): void
    {
        $response = $this->visit(fn () => $this->page("{{ flasher_render([], 'html', {csp_script_nonce: 'mine'}) }}"));

        $this->assertStringContainsString(" nonce='mine'", (string) $response->getContent());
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

    private function assertScriptHasTheNonceOfThePolicy(Response $response): void
    {
        $this->assertSame(1, preg_match("/script-src 'self' 'unsafe-inline' 'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $policy));
        $this->assertSame(1, preg_match_all('/<script\b[^>]*class="flasher-js"[^>]*>/', (string) $response->getContent(), $scripts));
        $this->assertStringContainsString(" nonce='{$policy[1]}'", $scripts[0][0]);
    }

    private function page(string $template, string $layout = '<!DOCTYPE html><html><head></head><body>%s</body></html>'): Response
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        $this->assertInstanceOf(ContainerInterface::class, $container);
        $twig = $container->get('twig');
        $this->assertInstanceOf(Environment::class, $twig);

        $content = str_contains($template, '{{') ? $twig->createTemplate($template)->render() : $template;

        return new Response(\sprintf($layout, $content), 200, ['Content-Type' => 'text/html', 'Content-Security-Policy' => "script-src 'self'"]);
    }

    private function visit(\Closure $controller): Response
    {
        $request = Request::create('/', cookies: $this->cookies);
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
