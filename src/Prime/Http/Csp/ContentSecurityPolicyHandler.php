<?php

declare(strict_types=1);

namespace Flasher\Prime\Http\Csp;

use Flasher\Prime\Http\RequestInterface;
use Flasher\Prime\Http\ResponseInterface;

final class ContentSecurityPolicyHandler implements ContentSecurityPolicyHandlerInterface
{
    private const SCRIPT_NONCE_HEADER = 'X-PHPFlasher-Script-Nonce';
    private const STYLE_NONCE_HEADER = 'X-PHPFlasher-Style-Nonce';

    private bool $cspDisabled = false;

    public function __construct(private readonly NonceGeneratorInterface $nonceGenerator)
    {
    }

    public function getNonces(RequestInterface $request, ?ResponseInterface $response = null): array
    {
        if ($nonces = $this->getGivenNonces($request, $response)) {
            return $nonces;
        }

        $nonces = [
            'csp_script_nonce' => $this->generateNonce(),
            'csp_style_nonce' => $this->generateNonce(),
        ];

        $response?->setHeader(self::SCRIPT_NONCE_HEADER, $nonces['csp_script_nonce']);
        $response?->setHeader(self::STYLE_NONCE_HEADER, $nonces['csp_style_nonce']);

        return $nonces;
    }

    public function disableCsp(): void
    {
        $this->cspDisabled = true;
    }

    public function reset(): void
    {
        $this->cspDisabled = false;
    }

    public function updateResponseHeaders(RequestInterface $request, ResponseInterface $response): array
    {
        if ($this->cspDisabled) {
            $this->removeCspHeaders($response);

            return [];
        }

        // Given to us, they may be for a policy that is not in this response
        $areGiven = null !== $this->getGivenNonces($request, $response);

        $nonces = $this->getNonces($request, $response);
        $this->cleanHeaders($response);

        return $this->updateCspHeaders($response, $nonces) || $areGiven ? $nonces : [];
    }

    /**
     * @return array{csp_script_nonce: string, csp_style_nonce: string}|null
     */
    private function getGivenNonces(RequestInterface $request, ?ResponseInterface $response): ?array
    {
        return $this->getRequestNonces($request, $response) ?? ($response ? $this->getHeaderNonces($response) : null);
    }

    /**
     * The headers of the request are the choice of the visitor: a page has its own nonces, and only a part of it that
     * XMLHttpRequest asks for, or an update of Livewire, has the ones of these headers.
     *
     * @return array{csp_script_nonce: string, csp_style_nonce: string}|null
     */
    private function getRequestNonces(RequestInterface $request, ?ResponseInterface $response): ?array
    {
        // The answer to Livewire has no policy: a response that gets one is not an update
        if (!$request->isXmlHttpRequest() && ($response instanceof ResponseInterface || !$request->hasHeader('X-Livewire'))) {
            return null;
        }

        $nonces = $this->getHeaderNonces($request);

        return null !== $nonces && $this->isNonce($nonces['csp_script_nonce']) && $this->isNonce($nonces['csp_style_nonce']) ? $nonces : null;
    }

    /**
     * @return array{csp_script_nonce: string, csp_style_nonce: string}|null
     */
    private function getHeaderNonces(RequestInterface|ResponseInterface $object): ?array
    {
        if (!$object->hasHeader(self::SCRIPT_NONCE_HEADER) || !$object->hasHeader(self::STYLE_NONCE_HEADER)) {
            return null;
        }

        return [
            'csp_script_nonce' => (string) $object->getHeader(self::SCRIPT_NONCE_HEADER),
            'csp_style_nonce' => (string) $object->getHeader(self::STYLE_NONCE_HEADER),
        ];
    }

    /**
     * @see https://www.w3.org/TR/CSP3/#grammardef-base64-value
     */
    private function isNonce(string $value): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9_+\/-]+={0,2}$/D', $value);
    }

    private function cleanHeaders(ResponseInterface $response): void
    {
        $response->removeHeader(self::SCRIPT_NONCE_HEADER);
        $response->removeHeader(self::STYLE_NONCE_HEADER);
    }

    private function removeCspHeaders(ResponseInterface $response): void
    {
        $response->removeHeader('X-Content-Security-Policy');
        $response->removeHeader('Content-Security-Policy');
        $response->removeHeader('Content-Security-Policy-Report-Only');
    }

    /**
     * @param array{csp_script_nonce: ?string, csp_style_nonce: ?string} $nonces
     *
     * @return bool Whether a policy needed the nonces
     */
    private function updateCspHeaders(ResponseInterface $response, array $nonces): bool
    {
        $isUpdated = false;

        foreach (['Content-Security-Policy', 'Content-Security-Policy-Report-Only', 'X-Content-Security-Policy'] as $header) {
            if (!$response->hasHeader($header)) {
                continue;
            }

            // A header may hold several policies, separated by commas: a page must respect each of them
            $policies = explode(',', (string) $response->getHeader($header));
            $updated = array_map(fn (string $policy): string => $this->addNonces($policy, $nonces), $policies);

            if ($updated !== $policies) {
                $isUpdated = true;
                $response->setHeader($header, implode(', ', array_map(trim(...), $updated)));
            }
        }

        return $isUpdated;
    }

    /**
     * @param array{csp_script_nonce: ?string, csp_style_nonce: ?string} $nonces
     *
     * @return string The policy, as it was given when it needs no nonce
     */
    private function addNonces(string $policy, array $nonces): string
    {
        $directives = $this->parseDirectives($policy);
        $updated = $directives;

        $types = [
            'script-src' => 'csp_script_nonce',
            'script-src-elem' => 'csp_script_nonce',
            'style-src' => 'csp_style_nonce',
            'style-src-elem' => 'csp_style_nonce',
        ];

        foreach ($types as $type => $tokenName) {
            if ($this->authorizesInline($directives, $type)) {
                continue;
            }

            if (null === $sources = $directives[$type] ?? $this->getDirectiveFallback($directives, $type)) {
                continue;
            }

            // 'none' is invalid if it's not the only expression in the source list, so we leave it out
            $sources = array_filter($sources, static fn (string $source): bool => '\'none\'' !== strtolower($source));

            if (!\in_array('\'unsafe-inline\'', array_map(strtolower(...), $sources), true)) {
                $sources[] = '\'unsafe-inline\'';
            }

            $updated[$type] = [...$sources, \sprintf('\'nonce-%s\'', $nonces[$tokenName])];
        }

        return $updated === $directives ? $policy : $this->generateCspHeader($updated);
    }

    private function generateNonce(): string
    {
        return $this->nonceGenerator->generate();
    }

    /**
     * @param array<string, string[]> $directives
     */
    private function generateCspHeader(array $directives): string
    {
        return implode('; ', array_map(static fn (string $name, array $sources): string => implode(' ', [$name, ...$sources]), array_keys($directives), $directives));
    }

    /**
     * @return array<string, string[]>
     */
    private function parseDirectives(string $policy): array
    {
        $directives = [];

        foreach (explode(';', $policy) as $directive) {
            $parts = preg_split('/\s+/', $directive, -1, \PREG_SPLIT_NO_EMPTY) ?: [];

            if ([] === $parts) {
                continue;
            }

            // Browsers read the name in any case, and keep the first of two directives that have the same one
            $directives[strtolower(array_shift($parts))] ??= $parts;
        }

        return $directives;
    }

    /**
     * @param array<string, string[]> $directivesSet
     */
    private function authorizesInline(array $directivesSet, string $type): bool
    {
        if (isset($directivesSet[$type])) {
            $directives = $directivesSet[$type];
        } elseif (null === $directives = $this->getDirectiveFallback($directivesSet, $type)) {
            return false;
        }

        // Browsers read these words in any case
        $directives = array_map(strtolower(...), $directives);

        // The scripts then need a nonce or a hash, the inline ones too
        if (str_starts_with($type, 'script-') && \in_array('\'strict-dynamic\'', $directives, true)) {
            return false;
        }

        return \in_array('\'unsafe-inline\'', $directives, true) && !$this->hasHashOrNonce($directives);
    }

    /**
     * @param string[] $directives
     */
    private function hasHashOrNonce(array $directives): bool
    {
        foreach ($directives as $directive) {
            if (!str_ends_with($directive, '\'')) {
                continue;
            }
            if (str_starts_with($directive, '\'nonce-')) {
                return true;
            }
            if (\in_array(substr($directive, 0, 8), ['\'sha256-', '\'sha384-', '\'sha512-'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string[]> $directiveSet
     *
     * @return string[]|null
     */
    private function getDirectiveFallback(array $directiveSet, string $type): ?array
    {
        if (\in_array($type, ['script-src-elem', 'style-src-elem'], true) || !isset($directiveSet['default-src'])) {
            // Let the browser fallback on it's own
            return null;
        }

        return $directiveSet['default-src'];
    }
}
