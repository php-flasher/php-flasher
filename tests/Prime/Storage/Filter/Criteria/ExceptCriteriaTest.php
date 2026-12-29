<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\Storage\Filter\Criteria;

use Flasher\Prime\Notification\Envelope;
use Flasher\Prime\Notification\Notification;
use Flasher\Prime\Stamp\IdStamp;
use Flasher\Prime\Storage\Filter\Criteria\ExceptCriteria;
use Flasher\Prime\Storage\Filter\FilterFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExceptCriteriaTest extends TestCase
{
    /**
     * @param string|string[] $identifiers
     * @param string[]        $expected
     */
    #[DataProvider('identifierProvider')]
    public function testEnvelopesOfTheIdentifiersAreLeftOut(string|array $identifiers, array $expected): void
    {
        $envelopes = [
            'first' => new Envelope(new Notification(), new IdStamp('1')),
            'second' => new Envelope(new Notification(), new IdStamp('2')),
            'without' => new Envelope(new Notification()),
        ];

        $filter = (new FilterFactory())->createFilter(['except' => $identifiers]);

        $names = array_map(static fn (Envelope $envelope): mixed => array_search($envelope, $envelopes, true), $filter->apply($envelopes));

        $this->assertSame($expected, $names);
    }

    /**
     * @return iterable<string, array{string|string[], string[]}>
     */
    public static function identifierProvider(): iterable
    {
        yield 'none' => [[], ['first', 'second', 'without']];
        yield 'one' => ['2', ['first', 'without']];
        yield 'several' => [['1', '2'], ['without']];
        yield 'unknown' => [['12', ''], ['first', 'second', 'without']];
    }

    public function testInvalidTypeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid type for criteria "except". Expect a "string" or an "array", got "int".');

        new ExceptCriteria(2);
    }
}
