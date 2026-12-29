<?php

declare(strict_types=1);

namespace Flasher\Laravel\EventListener;

use Flasher\Laravel\Http\Request;
use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\Csp\ContentSecurityPolicyHandlerInterface;
use Flasher\Prime\Notification\Envelope;
use Illuminate\Http\Request as LaravelRequest;
use Livewire\Component;
use Livewire\LivewireManager;
use Livewire\Mechanisms\HandleComponents\ComponentContext;

final readonly class LivewireListener
{
    private const ATTRIBUTE = '_flasher_sent';

    public function __construct(
        private LivewireManager $livewire,
        private FlasherInterface $flasher,
        private ContentSecurityPolicyHandlerInterface $cspHandler,
        private \Closure $request,
    ) {
    }

    public function __invoke(Component $component, ComponentContext $context): void
    {
        if ($this->shouldSkip($context)) {
            return;
        }

        /** @var LaravelRequest $laravelRequest */
        $laravelRequest = ($this->request)();
        $request = new Request($laravelRequest);

        /** @var list<string> $sent */
        $sent = $request->getAttribute(self::ATTRIBUTE) ?? [];

        // A notification of several hops stays in the storage: it is for the next page, not for the next component
        /** @var array{envelopes: Envelope[]} $data */
        $data = $this->flasher->render('array', [] === $sent ? [] : ['except' => $sent], $this->createContext($request));

        if (\count($data['envelopes']) > 0) {
            $request->setAttribute(self::ATTRIBUTE, [...$sent, ...array_column(array_column($data['envelopes'], 'metadata'), 'id')]);
            $this->dispatchNotifications($component, $context, $data);
        }
    }

    /**
     * @param array{envelopes: Envelope[]} $data
     */
    private function dispatchNotifications(Component $component, ComponentContext $context, array $data): void
    {
        $data['context']['livewire'] = [
            'id' => $component->getId(),
            'name' => $component->getName(),
        ];

        $dispatches = $context->effects['dispatches'] ?? [];
        $dispatches[] = ['name' => 'flasher:render', 'params' => $data];

        $context->addEffect('dispatches', $dispatches);
    }

    private function shouldSkip(ComponentContext $context): bool
    {
        return !$this->livewire->isLivewireRequest() || $context->mounting || isset($context->effects['redirect']);
    }

    /**
     * @return array<string, mixed>
     */
    private function createContext(Request $request): array
    {
        $nonces = $this->cspHandler->getNonces($request);

        return [
            'csp_script_nonce' => $nonces['csp_script_nonce'] ?? null,
            'csp_style_nonce' => $nonces['csp_style_nonce'] ?? null,
        ];
    }
}
