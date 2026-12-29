<?php

declare(strict_types=1);

namespace Flasher\Prime\EventDispatcher\Event;

final class ResponseEvent
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        private mixed $response,
        private readonly string $presenter,
        private readonly array $context = [],
    ) {
    }

    public function getResponse(): mixed
    {
        return $this->response;
    }

    public function setResponse(mixed $response): void
    {
        $this->response = $response;
    }

    public function getPresenter(): string
    {
        return $this->presenter;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    /**
     * The attribute that a script added to an HTML response needs when the page has a Content Security Policy.
     */
    public function getNonceAttribute(): string
    {
        $nonce = $this->context['csp_script_nonce'] ?? null;

        return \is_string($nonce) && '' !== $nonce ? \sprintf(" nonce='%s'", htmlspecialchars($nonce, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')) : '';
    }
}
