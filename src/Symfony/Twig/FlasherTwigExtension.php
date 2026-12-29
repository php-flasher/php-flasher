<?php

declare(strict_types=1);

namespace Flasher\Symfony\Twig;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\TemplateRenderer;
use Flasher\Symfony\Http\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class FlasherTwigExtension extends AbstractExtension
{
    private readonly TemplateRenderer $renderer;

    public function __construct(private readonly FlasherInterface $flasher, private readonly ?RequestStack $requestStack = null)
    {
        $this->renderer = new TemplateRenderer($flasher);
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('flasher_render', $this->render(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * @param array<string, mixed> $criteria
     * @param array<string, mixed> $context
     */
    public function render(array $criteria = [], string $presenter = 'html', array $context = []): mixed
    {
        // What a fragment prints is a part of the page: only the policy of the page is sent to the browser
        $request = 'html' === $presenter ? $this->requestStack?->getMainRequest() : null;

        if (null === $request) {
            return $this->flasher->render($presenter, $criteria, $context);
        }

        return $this->renderer->render(new Request($request), $criteria, $context);
    }
}
