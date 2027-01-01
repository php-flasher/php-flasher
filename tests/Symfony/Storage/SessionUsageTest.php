<?php

declare(strict_types=1);

namespace Flasher\Tests\Symfony\Storage;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Notification\Envelope;
use Flasher\Symfony\Storage\SessionBag;
use Flasher\Tests\Symfony\Fixtures\FlasherKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A session is opened for a visitor who has a message, not for each visitor of each page.
 */
final class SessionUsageTest extends TestCase
{
    private const PAGE = '<!DOCTYPE html><html><head></head><body></body></html>';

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

    public function testPublicPageWithoutMessageStaysPublic(): void
    {
        $response = $this->visit(fn () => (new Response(self::PAGE))->setPublic()->setMaxAge(3600));

        $this->assertStringContainsString('class="flasher-js"', (string) $response->getContent());
        $this->assertSame([], $response->headers->getCookies());
        $this->assertTrue($response->headers->hasCacheControlDirective('public'));
        $this->assertSame('3600', $response->headers->getCacheControlDirective('max-age'));
    }

    public function testPublicPageWithANonceIsKeptOutOfSharedCaches(): void
    {
        $page = fn () => (new Response(self::PAGE, 200, ['Content-Security-Policy' => "script-src 'self'"]))->setPublic()->setMaxAge(3600)->setSharedMaxAge(7200);

        $response = $this->visit($page);

        $this->assertStringContainsString("'nonce-", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertSame([], $response->headers->getCookies());
        $this->assertSame('max-age=3600, private', $response->headers->get('Cache-Control'));
    }

    public function testVisitorDoesNotChooseTheNonceOfAPage(): void
    {
        foreach (['chosen', "chosen' https://cdn.example.com 'unsafe-eval"] as $chosen) {
            $response = $this->visit(function (Request $request) use ($chosen) {
                // The headers that a browser sent
                $this->assertSame($chosen, $request->headers->get('X-PHPFlasher-Script-Nonce'));
                $this->flasher()->success('Saved');

                return new Response(self::PAGE, 200, ['Content-Security-Policy' => "script-src 'self'"]);
            }, ['HTTP_X_PHPFLASHER_SCRIPT_NONCE' => $chosen, 'HTTP_X_PHPFLASHER_STYLE_NONCE' => $chosen]);

            $policy = (string) $response->headers->get('Content-Security-Policy');
            $this->assertSame(1, preg_match("/^script-src 'self' 'unsafe-inline' 'nonce-([0-9a-f]{32})'$/", $policy, $matches));
            $this->assertStringContainsString("nonce='$matches[1]'", (string) $response->getContent());
            $this->assertStringNotContainsString('chosen', (string) $response->getContent());
        }
    }

    public function testMessageOfANewVisitorIsShownAfterARedirect(): void
    {
        $redirect = $this->visit(function () {
            $this->flasher()->success('Saved');

            return new RedirectResponse('/next');
        });

        $this->assertCount(1, $redirect->headers->getCookies());

        $page = fn () => (new Response(self::PAGE))->setPublic()->setMaxAge(3600);
        $response = $this->visit($page);

        $this->assertStringContainsString('"message":"Saved"', (string) $response->getContent());
        $this->assertFalse($response->headers->hasCacheControlDirective('public'));
        $this->assertStringNotContainsString('"message"', (string) $this->visit($page)->getContent());
    }

    public function testMessageOfThePageIsShownOnThePage(): void
    {
        $response = $this->visit(function () {
            $this->flasher()->success('Saved');

            return new Response(self::PAGE);
        });

        $this->assertStringContainsString('"message":"Saved"', (string) $response->getContent());
    }

    public function testNothingIsWrittenInTheSessionOfAVisitorWithoutMessage(): void
    {
        $this->visit(function (Request $request) {
            $request->getSession()->set('cart', 3);

            return new Response(self::PAGE);
        });

        $stored = null;
        $this->visit(function (Request $request) use (&$stored) {
            $stored = $request->getSession()->all();

            return new Response(self::PAGE);
        });

        $this->assertSame(['cart' => 3], $stored);
    }

    public function testMessagesOfASessionKnownByItsIdOnlyAreKept(): void
    {
        $identifier = bin2hex(random_bytes(16));

        // An application may name the session itself, from a header for instance, and send no cookie
        foreach (['First', 'Second'] as $message) {
            $this->cookies = [];
            $this->visit(function (Request $request) use ($identifier, $message) {
                $request->getSession()->setId($identifier);
                $this->flasher()->success($message);

                return new RedirectResponse('/next');
            });
        }

        $this->cookies = [];
        $messages = [];
        $this->visit(function (Request $request) use ($identifier, &$messages) {
            $request->getSession()->setId($identifier);

            /** @var Envelope[] $envelopes */
            $envelopes = $request->getSession()->get(SessionBag::ENVELOPES_NAMESPACE);
            $messages = array_map(static fn (Envelope $envelope) => $envelope->getMessage(), $envelopes);

            return new RedirectResponse('/next');
        });

        $this->assertSame(['First', 'Second'], $messages);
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
}
