<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\EventDispatcher\Event;

use Flasher\Prime\EventDispatcher\Event\ResponseEvent;
use PHPUnit\Framework\TestCase;

final class ResponseEventTest extends TestCase
{
    public function testResponseEvent(): void
    {
        $event = new ResponseEvent('{"foo": "bar"}', 'json');

        $this->assertSame('{"foo": "bar"}', $event->getResponse());
        $this->assertSame('json', $event->getPresenter());

        $event->setResponse('{"foo": "baz"}');

        $this->assertSame('{"foo": "baz"}', $event->getResponse());
        $this->assertSame([], $event->getContext());
        $this->assertSame('', $event->getNonceAttribute());
    }

    public function testNonceAttributeIsEscaped(): void
    {
        $event = new ResponseEvent('', 'html', ['csp_script_nonce' => "a'><b>"]);

        $this->assertSame(['csp_script_nonce' => "a'><b>"], $event->getContext());
        $this->assertSame(" nonce='a&apos;&gt;&lt;b&gt;'", $event->getNonceAttribute());
        $this->assertSame('', (new ResponseEvent('', 'html', ['csp_script_nonce' => null]))->getNonceAttribute());
    }
}
