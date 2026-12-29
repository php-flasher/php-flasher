<?php

declare(strict_types=1);

namespace Flasher\Laravel\Template;

use Flasher\Laravel\Http\Request;
use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\TemplateRenderer as PrimeTemplateRenderer;
use Illuminate\Http\Request as LaravelRequest;

/**
 * Prints the notifications where a Blade template asks for them.
 *
 * @internal
 */
final readonly class TemplateRenderer
{
    private PrimeTemplateRenderer $renderer;

    /**
     * @param \Closure(): LaravelRequest $request
     * @param \Closure(): bool           $isLivewireUpdate
     */
    public function __construct(FlasherInterface $flasher, private \Closure $request, private \Closure $isLivewireUpdate)
    {
        $this->renderer = new PrimeTemplateRenderer($flasher);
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

        return $this->renderer->render(new Request(($this->request)()), $criteria, $context);
    }
}
