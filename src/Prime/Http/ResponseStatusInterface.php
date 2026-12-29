<?php

declare(strict_types=1);

namespace Flasher\Prime\Http;

/**
 * A response that says its status: the page of a refused form shows its notifications too.
 */
interface ResponseStatusInterface
{
    public function getStatusCode(): int;
}
