<?php

declare(strict_types=1);

namespace Flasher\Prime\Stamp;

final readonly class HopsStamp implements PresentableStampInterface, StampInterface
{
    /**
     * @throws \InvalidArgumentException
     */
    public function __construct(private int $amount)
    {
        if ($amount < 1) {
            throw new \InvalidArgumentException('Hops amount must be a positive integer (>= 1).');
        }
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    /**
     * How many pages still show the notification, this one included. Livewire and Turbo do not run a script that is the
     * same as one of the page before: this number makes them different.
     *
     * @return array{hops: int}
     */
    public function toArray(): array
    {
        return ['hops' => $this->amount];
    }
}
