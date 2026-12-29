<?php

declare(strict_types=1);

namespace Flasher\Laravel\Template;

use Flasher\Laravel\Http\Request;
use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\Csp\ContentSecurityPolicyHandlerInterface;
use Illuminate\Http\Request as LaravelRequest;

/**
 * Prints the notifications where a Blade template asks for them.
 *
 * @internal
 */
final readonly class TemplateRenderer
{
    /**
     * @param \Closure(): LaravelRequest $request
     * @param \Closure(): bool           $isLivewireUpdate
     */
    public function __construct(
        private FlasherInterface $flasher,
        private ContentSecurityPolicyHandlerInterface $cspHandler,
        private \Closure $request,
        private \Closure $isLivewireUpdate,
    ) {
    }

    /**
     * @param array<string, mixed> $criteria
     * @param array<string, mixed> $context
     */
    public function render(array $criteria = [], array $context = []): string
    {
        // The browser runs no script that comes in the HTML of an update: the notifications are sent beside it
        if (($this->isLivewireUpdate)()) {
            return '';
        }

        $context += $this->cspHandler->getNonces(new Request(($this->request)()));

        return $this->flasher->render('html', $criteria, $context);
    }
}
