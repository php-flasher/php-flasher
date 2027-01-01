<?php

declare(strict_types=1);

namespace Flasher\Prime\Http;

/**
 * A request that keeps values until its response is sent.
 *
 * @internal
 */
interface RequestAttributesInterface
{
    public function getAttribute(string $name): mixed;

    public function setAttribute(string $name, mixed $value): void;
}
