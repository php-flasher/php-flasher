<?php

declare(strict_types=1);

namespace Flasher\Prime\Http;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\Csp\ContentSecurityPolicyHandlerInterface;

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
        $isPage = $this->isPage($request, $response);

        if ($isPage) {
            $this->renderPage($request, $response);
        } elseif ($request->hasHeader('X-PHPFlasher-Script-Nonce')) {
            $this->renderPart($request, $response);
        }

        // The application may print the notifications itself, or for another request that it handles
        if (TemplateRenderer::hasPrintedNotification($request) || ($isPage && [] !== TemplateRenderer::getIdentifiers($response->getContent()))) {
            $this->keepForTheVisitor($response, true);
        }

        return $response;
    }

    private function renderPage(RequestInterface $request, ResponseInterface $response): void
    {
        $content = $response->getContent();
        $isRenderable = $this->isRenderable($request, $response)
            && null !== (TemplateRenderer::complete($request, $content, [])['place'] ?? $this->findPlace($content));

        // The policy is also for what the template printed, on the pages where nothing else is added
        if (!$isRenderable && !TemplateRenderer::needsNonce($request, $content)) {
            return;
        }

        $nonces = $this->cspHandler->updateResponseHeaders($request, $response);
        ['page' => $page, 'place' => $place, 'identifiers' => $printed] = TemplateRenderer::complete($request, $content, $nonces);
        $added = '';

        if ($isRenderable) {
            // A notification of several hops stays in the storage once the page shows it
            $printed = array_values(array_unique([...$printed, ...TemplateRenderer::getIdentifiers($page)]));
            $criteria = [] === $printed ? [] : ['except' => $printed];

            $added = null === $place ? $this->renderScript($criteria, $nonces) : $this->renderNotifications($criteria);
            $page = '' === $added ? $page : $this->insert($page, $place, $added);
        }

        $this->setContent($response, $content, $page);

        $hasNotification = 1 === preg_match('/"(?:envelopes|rendered)":\[\{/', $added);

        if ([] !== $nonces || $hasNotification) {
            $this->keepForTheVisitor($response, $hasNotification);
        }
    }

    /**
     * A part of a page, that the browser asked for with the nonces of this page.
     */
    private function renderPart(RequestInterface $request, ResponseInterface $response): void
    {
        $content = $response->getContent();

        if (!TemplateRenderer::needsNonce($request, $content)) {
            return;
        }

        if ([] !== $nonces = $this->cspHandler->updateResponseHeaders($request, $response)) {
            $this->setContent($response, $content, TemplateRenderer::complete($request, $content, $nonces)['page']);
            $this->keepForTheVisitor($response, false);
        }
    }

    private function setContent(ResponseInterface $response, string $content, string $page): void
    {
        if ($page === $content) {
            return;
        }

        $response->setContent($page);
        $response->removeHeader('Content-Length');
    }

    /**
     * @param array<string, mixed>                                         $criteria
     * @param array{csp_script_nonce?: ?string, csp_style_nonce?: ?string} $nonces
     */
    private function renderScript(array $criteria, array $nonces): string
    {
        return TemplateRenderer::toText($this->flasher->render('html', $criteria, [
            'envelopes_only' => false,
            'csp_script_nonce' => $nonces['csp_script_nonce'] ?? null,
            'csp_style_nonce' => $nonces['csp_style_nonce'] ?? null,
        ]));
    }

    /**
     * The script that the template printed has its own nonces.
     *
     * @param array<string, mixed> $criteria
     */
    private function renderNotifications(array $criteria): string
    {
        return TemplateRenderer::toText($this->flasher->render('html', $criteria, ['envelopes_only' => true]));
    }

    /**
     * @param int|null $place the place in the script of the template, when there is one
     */
    private function insert(string $page, ?int $place, string $added): string
    {
        if (null === $place) {
            $place = $this->findPlace($page) ?? \strlen($page);

            return substr($page, 0, $place).$added."\n".substr($page, $place);
        }

        [$added, $html] = $this->extractHtml($added);
        $page = substr($page, 0, $place).\sprintf('options.push(%s);', $added)."\n".substr($page, $place);

        if ('' === $html) {
            return $page;
        }

        $place = (int) strripos(substr($page, 0, $place), '<script');

        return substr($page, 0, $place).$html."\n".substr($page, $place);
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

    /**
     * The end of the head of the page, or of its body when it has no head.
     */
    private function findPlace(string $page): ?int
    {
        $place = null;

        foreach (TagReader::read($page) as [$name, , $position]) {
            if ('/head' === $name) {
                return $position;
            }

            if ('/body' === $name) {
                $place = $position;
            }
        }

        return $place;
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

        // With a value, "no-cache" is for the headers it names and not for the page
        if ($hasNotification && [] === array_intersect(['no-cache', 'no-store'], array_map(strtolower(...), array_keys($directives)))) {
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
        if (!$this->injectAssets || $this->isPathExcluded($request)) {
            return false;
        }

        // Turbo takes its frame in the page and leaves the rest: the notifications are for the next page
        if ($request->hasHeader('Turbo-Frame')) {
            return false;
        }

        $isRefusedForm = $response instanceof ResponseStatusInterface && 422 === $response->getStatusCode();

        return $isRefusedForm || $response->isSuccessful();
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
