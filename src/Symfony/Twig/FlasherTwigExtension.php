<?php

declare(strict_types=1);

namespace Flasher\Symfony\Twig;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\Csp\ContentSecurityPolicyHandlerInterface;
use Flasher\Symfony\Http\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class FlasherTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly FlasherInterface $flasher,
        private readonly ?ContentSecurityPolicyHandlerInterface $cspHandler = null,
        private readonly ?RequestStack $requestStack = null,
    ) {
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
        if ('html' === $presenter) {
            $context += $this->getNonces();
        }

        return $this->flasher->render($presenter, $criteria, $context);
    }

    /**
     * The nonces of the page: the policy of a fragment is not sent to the browser.
     *
     * @return array{csp_script_nonce?: ?string, csp_style_nonce?: ?string}
     */
    private function getNonces(): array
    {
        $request = $this->requestStack?->getMainRequest();

        if (null === $request || null === $this->cspHandler) {
            return [];
        }

        return $this->cspHandler->getNonces(new Request($request));
    }
}
