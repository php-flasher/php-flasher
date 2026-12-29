<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\Response\Presenter;

use Flasher\Prime\Notification\Envelope;
use Flasher\Prime\Notification\Notification;
use Flasher\Prime\Response\Presenter\ArrayPresenter;
use Flasher\Prime\Response\Response;
use PHPUnit\Framework\TestCase;

final class ArrayPresenterTest extends TestCase
{
    public function testArrayPresenter(): void
    {
        $envelopes = [];

        $notification = new Notification();
        $notification->setMessage('success message');
        $notification->setTitle('PHPFlasher');
        $notification->setType('success');
        $envelopes[] = new Envelope($notification);

        $notification = new Notification();
        $notification->setMessage('warning message');
        $notification->setTitle('yoeunes/toastr');
        $notification->setType('warning');
        $envelopes[] = new Envelope($notification);

        $response = [
            'envelopes' => [
                [
                    'title' => 'PHPFlasher',
                    'message' => 'success message',
                    'type' => 'success',
                    'options' => [],
                    'metadata' => [],
                ],
                [
                    'title' => 'yoeunes/toastr',
                    'message' => 'warning message',
                    'type' => 'warning',
                    'options' => [],
                    'metadata' => [],
                ],
            ],
            'scripts' => [],
            'styles' => [],
            'options' => [],
            'context' => [],
        ];

        $presenter = new ArrayPresenter();

        $this->assertSame($response, $presenter->render(new Response($envelopes, [])));
    }

    public function testTextThatIsNotUtf8CanBeSentAsJson(): void
    {
        $notification = new Notification();
        $notification->setMessage("caf\xe9 cr\u{e8}me");
        $notification->setOptions(['titles' => ["a\xe9", 1, null]]);

        $data = (new ArrayPresenter())->render(new Response([new Envelope($notification)], ["k\xe9y" => true]));

        $this->assertSame("caf\u{FFFD} cr\u{e8}me", $data['envelopes'][0]['message']);
        $this->assertSame('{"titles":["a\ufffd",1,null]}', json_encode($data['envelopes'][0]['options'], \JSON_THROW_ON_ERROR));
        $this->assertSame(["k\u{FFFD}y" => true], $data['context']);
    }

    public function testDataThatCannotBeJsonStaysAsItIs(): void
    {
        $data = (new ArrayPresenter())->render(new Response([], ['timeout' => \INF, 'name' => "caf\xe9"]));

        $this->assertSame(['timeout' => \INF, 'name' => "caf\xe9"], $data['context']);
    }
}
