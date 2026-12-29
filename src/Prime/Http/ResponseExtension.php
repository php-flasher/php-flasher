<?php

declare(strict_types=1);

namespace Flasher\Prime\Http;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\Csp\ContentSecurityPolicyHandlerInterface;
use Flasher\Prime\Response\Presenter\HtmlPresenter;

final readonly class ResponseExtension implements ResponseExtensionInterface
{
    /**
     * @param list<non-empty-string> $excludedPaths
     * @param bool                   $injectAssets  whether the notifications are added to the pages that do not print them
     */
    public function __construct(
        private FlasherInterface $flasher,
        private ContentSecurityPolicyHandlerInterface $cspHandler,
        private array $excludedPaths = [],
        private bool $injectAssets = true,
    ) {
    }

    public function render(RequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if ($this->isPage($request, $response)) {
            $this->renderPage($request, $response);
        }

        if (TemplateRenderer::hasPrintedNotification($request)) {
            $this->keepForTheVisitor($response, true);
        }

        return $response;
    }

    private function renderPage(RequestInterface $request, ResponseInterface $response): void
    {
        $content = $response->getContent();
        $placeHolder = $this->isRenderable($request, $response) ? $this->findPlaceHolder($content) : null;

        // The policy is also for what the template printed, on the pages where nothing else is added
        if (null === $placeHolder && !TemplateRenderer::isPrinted($request, $content)) {
            return;
        }

        $nonces = $this->cspHandler->updateResponseHeaders($request, $response);
        $page = TemplateRenderer::addNonces($request, $content, $nonces);
        $added = '';

        if (null !== $placeHolder) {
            $added = $this->renderNotifications($page, $placeHolder, $nonces);
            $page = '' === $added ? $page : $this->insert($page, $placeHolder, $added);
        }

        if ($page !== $content) {
            $response->setContent($page);
        }

        $hasNotification = 1 === preg_match('/"(?:envelopes|rendered)":\[\{/', $added);

        if ([] !== $nonces || $hasNotification) {
            $this->keepForTheVisitor($response, $hasNotification);
        }
    }

    /**
     * @param array{csp_script_nonce?: ?string, csp_style_nonce?: ?string} $nonces
     */
    private function renderNotifications(string $page, string $placeHolder, array $nonces): string
    {
        if (HtmlPresenter::FLASHER_REPLACE_ME !== $placeHolder) {
            return $this->flasher->render('html', [], [
                'envelopes_only' => false,
                'csp_script_nonce' => $nonces['csp_script_nonce'] ?? null,
                'csp_style_nonce' => $nonces['csp_style_nonce'] ?? null,
            ]);
        }

        // A notification of several hops stays in the storage once the template has printed it
        $printed = TemplateRenderer::getIdentifiers($page);

        // The script that the template printed has its own nonces
        return $this->flasher->render('html', [] === $printed ? [] : ['except' => $printed], ['envelopes_only' => true]);
    }

    private function insert(string $page, string $placeHolder, string $added): string
    {
        $position = (int) strripos($page, $placeHolder);

        if (HtmlPresenter::FLASHER_REPLACE_ME !== $placeHolder) {
            return substr($page, 0, $position).$added."\n".substr($page, $position);
        }

        [$added, $html] = $this->extractHtml($added);
        $page = substr($page, 0, $position).\sprintf('options.push(%s);', $added)."\n".substr($page, $position);

        if ('' === $html) {
            return $page;
        }

        $position = (int) strripos(substr($page, 0, $position), '<script');

        return substr($page, 0, $position).$html."\n".substr($page, $position);
    }

    /**
     * The HTML of the notifications that have a view has no place in the script of the template: it goes before it.
     *
     * @return array{string, string}
     */
    private function extractHtml(string $json): array
    {
        $options = json_decode($json);

        if (!$options instanceof \stdClass || !isset($options->html) || !\is_string($options->html)) {
            return [$json, ''];
        }

        $html = $options->html;
        unset($options->html);

        return [json_encode($options, \JSON_THROW_ON_ERROR | \JSON_HEX_TAG), $html];
    }

    private function findPlaceHolder(string $content): ?string
    {
        foreach ([HtmlPresenter::FLASHER_REPLACE_ME, HtmlPresenter::HEAD_END_PLACE_HOLDER, HtmlPresenter::BODY_END_PLACE_HOLDER] as $placeHolder) {
            if (false !== stripos($content, $placeHolder)) {
                return $placeHolder;
            }
        }

        return null;
    }

    /**
     * What a page says to one visitor, or its nonce, must not be sent to the next ones, nor shown again.
     */
    private function keepForTheVisitor(ResponseInterface $response, bool $hasNotification): void
    {
        // The page was compared by them before this was added to it
        $response->removeHeader('ETag');
        $response->removeHeader('Last-Modified');

        if (!$response->hasHeader('Cache-Control')) {
            return;
        }

        preg_match_all('/(?:[^,"]|"[^"]*"?)+/', (string) $response->getHeader('Cache-Control'), $matches);

        $directives = [];
        foreach (array_filter(array_map(trim(...), $matches[0]), static fn (string $directive): bool => '' !== $directive) as $directive) {
            $directives[$directive] = strtolower(trim(explode('=', $directive, 2)[0]));
        }

        $directives = array_diff($directives, ['public', 's-maxage'], $hasNotification ? ['max-age', 'immutable', 'stale-while-revalidate', 'stale-if-error'] : []);

        if ($hasNotification && [] === array_intersect(['no-cache', 'no-store'], $directives)) {
            $directives['no-cache'] = 'no-cache';
        }

        $directives['private'] = 'private';

        $response->setHeader('Cache-Control', implode(', ', array_keys($directives)));
    }

    private function isPage(RequestInterface $request, ResponseInterface $response): bool
    {
        return !$request->isXmlHttpRequest()
            && $request->isHtmlRequestFormat()
            && $response->isHtml()
            && !$response->isRedirection()
            && !$response->isAttachment()
            && !$response->isJson();
    }

    private function isRenderable(RequestInterface $request, ResponseInterface $response): bool
    {
        return $this->injectAssets && $response->isSuccessful() && !$this->isPathExcluded($request);
    }

    private function isPathExcluded(RequestInterface $request): bool
    {
        if (!method_exists($request, 'getUri')) { // @phpstan-ignore-line
            return false;
        }

        $url = $request->getUri();

        foreach ($this->excludedPaths as $regexPattern) {
            $result = @preg_match($regexPattern, $url);

            if (false === $result) {
                trigger_error(\sprintf('Invalid regex pattern "%s" in excluded_paths configuration', $regexPattern), \E_USER_WARNING);

                continue;
            }

            if (1 === $result) {
                return true;
            }
        }

        return false;
    }
}
