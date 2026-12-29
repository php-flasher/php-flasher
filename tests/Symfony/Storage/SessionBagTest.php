<?php

declare(strict_types=1);

namespace Flasher\Tests\Symfony\Storage;

use Flasher\Prime\Notification\Envelope;
use Flasher\Prime\Notification\Notification;
use Flasher\Prime\Stamp\IdStamp;
use Flasher\Symfony\Storage\FallbackSessionInterface;
use Flasher\Symfony\Storage\SessionBag;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class SessionBagTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private MockInterface&RequestStack $requestStackMock;
    private MockInterface&FallbackSessionInterface $fallbackSessionMock;
    private SessionBag $sessionBag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requestStackMock = \Mockery::mock(RequestStack::class);
        $this->fallbackSessionMock = \Mockery::mock(FallbackSessionInterface::class);
        $this->sessionBag = new SessionBag($this->requestStackMock, $this->fallbackSessionMock);
    }

    public function testGet(): void
    {
        $sessionMock = \Mockery::mock(SessionInterface::class);
        $sessionMock->allows('isStarted')->andReturns(true);
        $sessionMock->expects('get')->andReturns([new Envelope(new Notification(), new IdStamp('1111'))]);

        $parameterBagMock = \Mockery::mock(ParameterBag::class);
        $parameterBagMock->expects()->get('_stateless', false)->andReturns(false);

        $requestMock = \Mockery::mock(SymfonyRequest::class);
        $requestMock->attributes = $parameterBagMock;
        $requestMock->allows(['hasSession' => true, 'getSession' => $sessionMock]);

        $this->requestStackMock->expects()->getMainRequest()->andReturns($requestMock);

        $result = $this->sessionBag->get();

        $this->assertInstanceOf(Envelope::class, $result[0]);
    }

    #[DataProvider('requestProvider')]
    public function testOnlyASessionThatMayHoldAMessageIsOpened(SymfonyRequest $request, bool $opened): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);

        $requestStack = new RequestStack();
        $requestStack->push($request);

        $this->assertSame([], (new SessionBag($requestStack))->get());
        $this->assertSame($opened, $session->isStarted());
    }

    /**
     * @return iterable<string, array{SymfonyRequest, bool}>
     */
    public static function requestProvider(): iterable
    {
        yield 'new visitor' => [SymfonyRequest::create('/?page=2', cookies: ['theme' => 'dark']), false];
        yield 'identifier in the cookie' => [SymfonyRequest::create('/', cookies: ['MOCKSESSID' => 'abc']), true];
        yield 'its name in the address' => [SymfonyRequest::create('/?MOCKSESSID=abc'), false];
        yield 'its name in the form' => [SymfonyRequest::create('/', 'POST', ['MOCKSESSID' => 'abc']), false];
    }

    public function testIdentifierIsLookedForWherePhpReadsIt(): void
    {
        // The setting cannot change once the output of the tests has begun
        $command = array_map(escapeshellarg(...), [\PHP_BINARY, '-d', 'session.use_only_cookies=0', '-d', 'display_errors=0', __DIR__.'/../Fixtures/session_identifier.php']);
        exec(implode(' ', $command), $output, $status);

        $this->assertSame([0, ['new visitor: closed', 'address: open', 'form: open', 'address, in a fragment: open']], [$status, $output]);
    }

    public function testSet(): void
    {
        $sessionMock = \Mockery::mock(SessionInterface::class);
        $sessionMock->expects('set');

        $parameterBagMock = \Mockery::mock(ParameterBag::class);
        $parameterBagMock->expects()->get('_stateless', false)->andReturns(false);

        $requestMock = \Mockery::mock(SymfonyRequest::class);
        $requestMock->attributes = $parameterBagMock;
        $requestMock->allows(['hasSession' => true, 'getSession' => $sessionMock]);

        $this->requestStackMock->expects()->getMainRequest()->andReturns($requestMock);

        $this->sessionBag->set([]);
    }

    public function testMessageIsForgottenWhenThereIsNoSession(): void
    {
        $requestStack = new RequestStack();
        $requestStack->push(new SymfonyRequest());

        $envelope = new Envelope(new Notification(), new IdStamp('1111'));
        $sessionBag = new SessionBag($requestStack);
        $sessionBag->set([$envelope]);
        $this->assertSame([$envelope], $sessionBag->get());

        $sessionBag->reset();
        $this->assertSame([], $sessionBag->get());
    }

    public function testFragmentOfAStatelessPageOpensNoSession(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $requestStack = new RequestStack();

        foreach ([['_stateless' => true], []] as $attributes) {
            $request = new SymfonyRequest(attributes: $attributes);
            $request->setSession($session);
            $requestStack->push($request);
        }

        $envelope = new Envelope(new Notification(), new IdStamp('1111'));
        $sessionBag = new SessionBag($requestStack);
        $sessionBag->set([$envelope]);

        $this->assertFalse($session->isStarted());
        $this->assertSame([$envelope], $sessionBag->get());
        $sessionBag->set([]);
    }

    public function testFallbackSession(): void
    {
        $this->fallbackSessionMock->allows('get')
            ->andReturns([new Envelope(new Notification(), new IdStamp('1111'))]);

        $this->requestStackMock->expects()->getMainRequest()->andReturns(null);

        $result = $this->sessionBag->get();

        $this->assertInstanceOf(Envelope::class, $result[0]);
    }
}
