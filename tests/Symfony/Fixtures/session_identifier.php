<?php

declare(strict_types=1);

use Flasher\Symfony\Storage\SessionBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

require __DIR__.'/../../../vendor/autoload.php';

$requests = [
    'new visitor' => Request::create('/?page=2'),
    'address' => Request::create('/?MOCKSESSID=abc'),
    'form' => Request::create('/', 'POST', ['MOCKSESSID' => 'abc']),
];

foreach ($requests as $name => $request) {
    $session = new Session(new MockArraySessionStorage());
    $request->setSession($session);

    $requestStack = new RequestStack();
    $requestStack->push($request);
    (new SessionBag($requestStack))->get();

    echo $name, ': ', $session->isStarted() ? 'open' : 'closed', \PHP_EOL;
}
