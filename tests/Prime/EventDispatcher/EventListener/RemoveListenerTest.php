<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\EventDispatcher\EventListener;

use Flasher\Prime\EventDispatcher\Event\RemoveEvent;
use Flasher\Prime\EventDispatcher\EventDispatcher;
use Flasher\Prime\EventDispatcher\EventListener\EnvelopeRemovalListener;
use Flasher\Prime\Notification\Envelope;
use Flasher\Prime\Notification\Notification;
use Flasher\Prime\Stamp\HopsStamp;
use Flasher\Tests\Prime\Helper\ObjectInvader;
use PHPUnit\Framework\TestCase;

final class RemoveListenerTest extends TestCase
{
    public function testRemoveListener(): void
    {
        $eventDispatcher = new EventDispatcher();
        ObjectInvader::from($eventDispatcher)->set('listeners', []);

        $listener = new EnvelopeRemovalListener();
        $eventDispatcher->addListener($listener);

        $envelopes = [
            new Envelope(new Notification()),
            new Envelope(new Notification(), new HopsStamp(2)),
            new Envelope(new Notification(), new HopsStamp(1)),
            new Envelope(new Notification(), new HopsStamp(3)),
        ];
        $event = new RemoveEvent($envelopes);

        $eventDispatcher->dispatch($event);

        $this->assertEquals([$envelopes[0], $envelopes[2]], $event->getEnvelopesToRemove());

        $hops = static fn (Envelope $envelope): ?int => $envelope->get(HopsStamp::class)?->getAmount();
        $this->assertSame([1, 2], array_map($hops, $event->getEnvelopesToKeep()));
        $this->assertSame([null, 2, 1, 3], array_map($hops, $envelopes), 'the page shows the notifications as they were');

        // What this page does to the text, a translation for instance, is not for the next one
        $envelopes[1]->setMessage('Bonjour');
        $this->assertSame('', $event->getEnvelopesToKeep()[0]->getMessage());
    }
}
