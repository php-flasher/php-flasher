<?php

declare(strict_types=1);

namespace Flasher\Symfony\EventListener;

use Flasher\Prime\Http\Csp\ContentSecurityPolicyHandlerInterface;
use Flasher\Symfony\Storage\FallbackSession;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Empties what PHPFlasher keeps from one request to the next in a worker: FrankenPHP, Swoole or RoadRunner.
 *
 * @deprecated since 2.6.6, the services of PHPFlasher are reset without it
 */
final readonly class WorkerListener implements ResetInterface
{
    public function __construct(
        private ContentSecurityPolicyHandlerInterface $cspHandler,
    ) {
    }

    public function reset(): void
    {
        FallbackSession::reset();
        $this->cspHandler->reset();
    }
}
