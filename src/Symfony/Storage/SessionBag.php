<?php

declare(strict_types=1);

namespace Flasher\Symfony\Storage;

use Flasher\Prime\Notification\Envelope;
use Flasher\Prime\Storage\Bag\BagInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Contracts\Service\ResetInterface;

final readonly class SessionBag implements BagInterface, ResetInterface
{
    public const ENVELOPES_NAMESPACE = 'flasher::envelopes';

    private FallbackSessionInterface $fallbackSession;

    public function __construct(private RequestStack $requestStack, ?FallbackSessionInterface $fallbackSession = null)
    {
        $this->fallbackSession = $fallbackSession ?: new FallbackSession();
    }

    public function get(): array
    {
        $session = $this->getSession();

        // Reading a session opens it: the page is then no longer public
        if ($session instanceof SessionInterface && !$this->isKnown($session)) {
            return [];
        }

        /** @var Envelope[] $envelopes */
        $envelopes = $session->get(self::ENVELOPES_NAMESPACE, []);

        return $envelopes;
    }

    public function set(array $envelopes): void
    {
        $session = $this->getSession();

        $session->set(self::ENVELOPES_NAMESPACE, $envelopes);
    }

    /**
     * A worker keeps this service from one visitor to the next.
     */
    public function reset(): void
    {
        FallbackSession::reset();
    }

    private function getSession(): SessionInterface|FallbackSessionInterface
    {
        // The page decides for its fragments, that may have no session
        $request = $this->requestStack->getMainRequest();

        if ($request && !$request->attributes->get('_stateless', false) && $request->hasSession()) {
            return $request->getSession();
        }

        return $this->fallbackSession;
    }

    /**
     * Whether the session may hold something: it is open, it was given an id, or the visitor came back with one.
     */
    private function isKnown(SessionInterface $session): bool
    {
        if ($session->isStarted() || '' !== $session->getId()) {
            return true;
        }

        // The one of the browser: a fragment has an address of its own
        $request = $this->requestStack->getMainRequest();

        if (true === $request?->hasPreviousSession()) {
            return true;
        }

        // PHP then takes the id from the address or from the form too
        return !filter_var(\ini_get('session.use_only_cookies'), \FILTER_VALIDATE_BOOL)
            && (true === $request?->query->has($session->getName()) || true === $request?->request->has($session->getName()));
    }
}
