<?php

declare(strict_types=1);

namespace Flasher\Prime\Storage\Filter\Criteria;

use Flasher\Prime\Notification\Envelope;
use Flasher\Prime\Stamp\IdStamp;

/**
 * Leaves out the notifications that have one of the given identifiers.
 */
final readonly class ExceptCriteria implements CriteriaInterface
{
    /**
     * @var array<array-key, mixed>
     */
    private array $identifiers;

    /**
     * @throws \InvalidArgumentException
     */
    public function __construct(mixed $criteria)
    {
        if (!\is_string($criteria) && !\is_array($criteria)) {
            throw new \InvalidArgumentException(\sprintf('Invalid type for criteria "except". Expect a "string" or an "array", got "%s".', get_debug_type($criteria)));
        }

        $this->identifiers = (array) $criteria;
    }

    /**
     * @param Envelope[] $envelopes
     *
     * @return Envelope[]
     */
    public function apply(array $envelopes): array
    {
        return array_filter($envelopes, fn (Envelope $envelope): bool => !\in_array($envelope->get(IdStamp::class)?->getId(), $this->identifiers, true));
    }
}
