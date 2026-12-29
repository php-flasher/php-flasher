<?php

declare(strict_types=1);

namespace Flasher\Laravel\Http;

use Flasher\Prime\Http\RequestAttributesInterface;
use Flasher\Prime\Http\RequestInterface;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request as LaravelRequest;

final readonly class Request implements RequestInterface, RequestAttributesInterface
{
    public function __construct(private LaravelRequest $request)
    {
    }

    public function getUri(): string
    {
        return $this->request->getUri();
    }

    public function isXmlHttpRequest(): bool
    {
        return $this->request->ajax();
    }

    public function isHtmlRequestFormat(): bool
    {
        return $this->request->acceptsHtml();
    }

    public function hasSession(): bool
    {
        return $this->request->hasSession();
    }

    public function isSessionStarted(): bool
    {
        $session = $this->getSession();

        return $session?->isStarted() ?: false;
    }

    public function hasType(string $type): bool
    {
        if (!$this->hasSession() || !$this->isSessionStarted()) {
            return false;
        }

        $session = $this->getSession();

        return $session?->has($type) ?: false;
    }

    public function getType(string $type): string|array
    {
        $session = $this->getSession();

        /** @var false|string|string[] $value */
        $value = $session?->get($type);

        if (!\is_string($value) && !\is_array($value)) {
            return [];
        }

        return $value;
    }

    public function forgetType(string $type): void
    {
        $session = $this->getSession();

        $session?->forget($type);
    }

    private function getSession(): ?Session
    {
        try {
            return $this->request->session();
        } catch (\RuntimeException) {
            return null;
        }
    }

    public function hasHeader(string $key): bool
    {
        return $this->request->headers->has($key);
    }

    public function getHeader(string $key): ?string
    {
        return $this->request->headers->get($key);
    }

    public function getAttribute(string $name): mixed
    {
        return $this->request->attributes->get($name);
    }

    public function setAttribute(string $name, mixed $value): void
    {
        $this->request->attributes->set($name, $value);
    }
}
