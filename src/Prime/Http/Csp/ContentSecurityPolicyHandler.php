<?php

declare(strict_types=1);

namespace Flasher\Prime\Http\Csp;

use Flasher\Prime\Http\RequestAttributesInterface;
use Flasher\Prime\Http\RequestInterface;
use Flasher\Prime\Http\ResponseInterface;

final class ContentSecurityPolicyHandler implements ContentSecurityPolicyHandlerInterface
{
    private const SCRIPT_NONCE_HEADER = 'X-PHPFlasher-Script-Nonce';
    private const STYLE_NONCE_HEADER = 'X-PHPFlasher-Style-Nonce';
    private const ATTRIBUTE = '_flasher_nonces';

    private bool $cspDisabled = false;

    public function __construct(private readonly NonceGeneratorInterface $nonceGenerator)
    {
    }

    public function getNonces(RequestInterface $request, ?ResponseInterface $response = null): array
    {
        if ($nonces = $this->getRequestNonces($request, $response)) {
            return $nonces;
        }

        if ($response && $nonces = $this->getHeaderNonces($response)) {
            return $nonces;
        }

        $nonces = [
            'csp_script_nonce' => $this->generateNonce(),
            'csp_style_nonce' => $this->generateNonce(),
        ];

        $response?->setHeader(self::SCRIPT_NONCE_HEADER, $nonces['csp_script_nonce']);
        $response?->setHeader(self::STYLE_NONCE_HEADER, $nonces['csp_style_nonce']);

        // A template asks before there is a response: the policy must then get the nonces that are in the page
        if (!$response instanceof ResponseInterface && $request instanceof RequestAttributesInterface) {
            $request->setAttribute(self::ATTRIBUTE, $nonces);
        }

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

        $nonces = $this->getNonces($request, $response);
        $this->cleanHeaders($response);
        $this->updateCspHeaders($response, $nonces);

        return $nonces;
    }

    /**
     * The headers of the request are the choice of the visitor: a page has its own nonces, and only a part of it that
     * XMLHttpRequest asks for, or an update of Livewire, has the ones of these headers.
     *
     * @return array{csp_script_nonce: string, csp_style_nonce: string}|null
     */
    private function getRequestNonces(RequestInterface $request, ?ResponseInterface $response): ?array
    {
        if ($request instanceof RequestAttributesInterface) {
            /** @var array{csp_script_nonce: string, csp_style_nonce: string}|null $nonces */
            $nonces = $request->getAttribute(self::ATTRIBUTE);

            if (null !== $nonces) {
                return $nonces;
            }
        }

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
        return 1 === preg_match('/^[\w+\/-]+={0,2}$/D', $value);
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
     * @param array{csp_script_nonce?: ?string, csp_style_nonce?: ?string} $nonces
     *
     * @return array{csp_script_nonce?: ?string, csp_style_nonce?: ?string}
     */
    private function updateCspHeaders(ResponseInterface $response, array $nonces = []): array
    {
        $nonces = array_replace([
            'csp_script_nonce' => $this->generateNonce(),
            'csp_style_nonce' => $this->generateNonce(),
        ], $nonces);

        $ruleIsSet = false;

        $headers = $this->getCspHeaders($response);

        $types = [
            'script-src' => 'csp_script_nonce',
            'script-src-elem' => 'csp_script_nonce',
            'style-src' => 'csp_style_nonce',
            'style-src-elem' => 'csp_style_nonce',
        ];

        foreach ($headers as $header => $directives) {
            foreach ($types as $type => $tokenName) {
                if ($this->authorizesInline($directives, $type)) {
                    continue;
                }
                if (!isset($headers[$header][$type])) {
                    if (null === $fallback = $this->getDirectiveFallback($directives, $type)) {
                        continue;
                    }

                    if (['\'none\''] === $fallback) {
                        // Fallback came from "default-src: 'none'"
                        // 'none' is invalid if it's not the only expression in the source list, so we leave it out
                        $fallback = [];
                    }

                    $headers[$header][$type] = $fallback;
                }
                $ruleIsSet = true;
                if (!\in_array('\'unsafe-inline\'', $headers[$header][$type], true)) {
                    $headers[$header][$type][] = '\'unsafe-inline\'';
                }
                $headers[$header][$type][] = \sprintf('\'nonce-%s\'', $nonces[$tokenName]);
            }
        }

        if (!$ruleIsSet) {
            return $nonces;
        }

        foreach ($headers as $header => $directives) {
            $response->setHeader($header, $this->generateCspHeader($directives));
        }

        $this->makePrivate($response);

        return $nonces;
    }

    /**
     * A nonce is for one response: a shared cache must not send it to the next visitors.
     */
    private function makePrivate(ResponseInterface $response): void
    {
        if (!$response->hasHeader('Cache-Control')) {
            return;
        }

        $directives = preg_replace('/(?:^|,)\s*(?:public|s-maxage\s*=[^,]*)\s*(?=,|$)/i', '', (string) $response->getHeader('Cache-Control'), -1, $count);

        if (0 < $count) {
            $response->setHeader('Cache-Control', ltrim($directives.', private', ', '));
        }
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
        return array_reduce(array_keys($directives), fn ($res, $name) => ('' !== $res ? $res.'; ' : '').\sprintf('%s %s', $name, implode(' ', $directives[$name])), '');
    }

    /**
     * @return array<string, string[]>
     */
    private function parseDirectives(?string $header): array
    {
        $directives = [];

        foreach (explode(';', $header ?: '') as $directive) {
            $directive = trim($directive);

            if ('' === $directive) {
                continue;
            }

            $parts = explode(' ', $directive);
            $name = array_shift($parts);
            $directives[$name] = $parts;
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

    /**
     * @return array{
     *     Content-Security-Policy?: array<string, string[]>,
     *     Content-Security-Policy-Report-Only?: array<string, string[]>,
     *     X-Content-Security-Policy?: array<string, string[]>,
     * }
     */
    private function getCspHeaders(ResponseInterface $response): array
    {
        $headers = [];

        if ($response->hasHeader('Content-Security-Policy')) {
            $headers['Content-Security-Policy'] = $this->parseDirectives($response->getHeader('Content-Security-Policy'));
        }

        if ($response->hasHeader('Content-Security-Policy-Report-Only')) {
            $headers['Content-Security-Policy-Report-Only'] = $this->parseDirectives($response->getHeader('Content-Security-Policy-Report-Only'));
        }

        if ($response->hasHeader('X-Content-Security-Policy')) {
            $headers['X-Content-Security-Policy'] = $this->parseDirectives($response->getHeader('X-Content-Security-Policy'));
        }

        return $headers;
    }
}
