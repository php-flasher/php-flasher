<?php

declare(strict_types=1);

namespace Flasher\Notyf\Laravel;

use Flasher\Prime\EventDispatcher\Event\ResponseEvent;
use Flasher\Prime\EventDispatcher\EventListener\EventListenerInterface;

final readonly class LivewireListener implements EventListenerInterface
{
    public function __invoke(ResponseEvent $event): void
    {
        // Only process HTML responses
        if ('html' !== $event->getPresenter()) {
            return;
        }

        $response = $event->getResponse() ?: '';
        if (!\is_string($response)) {
            return;
        }

        // Avoid duplicate script injection
        if (false === strripos($response, '<script type="text/javascript" class="flasher-js"')) {
            return;
        }

        if (strripos($response, '<script type="text/javascript" class="flasher-notyf-livewire-js"')) {
            return;
        }

        // Inject the Notyf-Livewire bridge JavaScript
        $response .= \sprintf(<<<'JAVASCRIPT'
<script type="text/javascript" class="flasher-notyf-livewire-js"%s>
    (function() {
        const listening = Symbol.for('flasher.notyf.livewire');

        if (window[listening]) {
            return;
        }

        window[listening] = true;
        const events = ['flasher:notyf:click', 'flasher:notyf:dismiss'];

        events.forEach(function(eventName) {
            window.addEventListener(eventName, function(event) {
                if (typeof Livewire === 'undefined') {
                    return;
                }

                const { detail } = event;
                const { envelope } = detail;
                const context = envelope.context || {};

                if (!context.livewire?.id) {
                    return;
                }

                const { livewire: { id: componentId } } = context;
                const component = Livewire.all().find(c => c.id === componentId);

                if (!component) {
                    return;
                }

                const livewireEventName = eventName.replace('flasher:', '').replace(':', ':');
                Livewire.dispatchTo(component.name, livewireEventName, { payload: detail });
            }, false);
        });
    })();
</script>
JAVASCRIPT, $event->getNonceAttribute());

        $event->setResponse($response);
    }

    public function getSubscribedEvents(): string
    {
        return ResponseEvent::class;
    }
}
