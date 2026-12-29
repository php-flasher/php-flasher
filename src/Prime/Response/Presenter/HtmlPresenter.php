<?php

declare(strict_types=1);

namespace Flasher\Prime\Response\Presenter;

use Flasher\Prime\Response\Response;
use Livewire\LivewireManager;

final class HtmlPresenter implements PresenterInterface
{
    public const FLASHER_REPLACE_ME = '/** {--FLASHER_REPLACE_ME--} **/';
    public const HEAD_END_PLACE_HOLDER = '</head>';
    public const BODY_END_PLACE_HOLDER = '</body>';

    /**
     * @throws \JsonException
     */
    public function render(Response $response): string
    {
        /** @var array{csp_script_nonce?: ?string, envelopes_only?: bool} $context */
        $context = $response->getContext();

        /** @var array{envelopes: array<int, array{metadata: array{html?: string}}>} $options */
        $options = $response->toArray();
        $html = '';

        foreach ($options['envelopes'] as $index => $envelope) {
            if (isset($envelope['metadata']['html'])) {
                $html .= $envelope['metadata']['html'];
                unset($options['envelopes'][$index]);
            }
        }

        $options['envelopes'] = array_values($options['envelopes']);
        // Escape < and > so a message cannot break out of the inline script (e.g. "<!--<script>")
        $jsonOptions = json_encode($options, \JSON_THROW_ON_ERROR | \JSON_HEX_TAG);

        if ($context['envelopes_only'] ?? false) {
            return $jsonOptions;
        }

        $nonce = $context['csp_script_nonce'] ?? null;

        $mainScript = $response->getMainScript();
        // Escape mainScript for JavaScript string context (prevent XSS)
        $escapedMainScript = json_encode($mainScript, \JSON_THROW_ON_ERROR);
        $replaceMe = self::FLASHER_REPLACE_ME;
        // Escape nonce for HTML attribute context (prevent XSS)
        $escapedNonceHtml = $nonce ? htmlspecialchars($nonce, \ENT_QUOTES | \ENT_HTML5, 'UTF-8') : '';
        $nonceAttribute = $nonce ? " nonce='{$escapedNonceHtml}'" : '';
        // Escape nonce for JavaScript string context (prevent XSS)
        $escapedNonceJs = $nonce ? json_encode($nonce, \JSON_THROW_ON_ERROR) : '""';
        $scriptTagWithNonce = $nonce ? "tag.setAttribute('nonce', {$escapedNonceJs});" : '';
        $livewireListener = $this->getLivewireListenerScript();
        // When Livewire puts a page back, it runs the scripts of the body again but the ones marked this way
        $navigateOnce = '' !== $livewireListener ? ' data-navigate-once' : '';

        return $html.<<<JAVASCRIPT
            <script type="text/javascript" class="flasher-js"{$nonceAttribute}{$navigateOnce}>
                (function(window, document) {
                    const isObject = (value) => typeof value === 'object' && value !== null;

                    const merge = (first, second) => {
                        if (Array.isArray(first) && Array.isArray(second)) {
                            return [...first, ...second.filter(item => !first.includes(item))];
                        }

                        if (isObject(first) && isObject(second)) {
                            for (const [key, value] of Object.entries(second)) {
                                first[key] = isObject(first[key]) && isObject(value) ? { ...first[key], ...value } : value;
                            }
                            return first;
                        }

                        return undefined;
                    };

                    const mergeOptions = (...options) => {
                        const result = {};

                        options.forEach(option => {
                            Object.entries(option).forEach(([key, value]) => {
                                result[key] = key in result ? merge(result[key], value) : value;
                            });
                        });

                        return result;
                    };

                    const renderCallback = (options) => {
                        if(!window.flasher) {
                            throw new Error('Flasher is not loaded');
                        }

                        window.flasher.render(options);
                    };

                    const render = (options) => {
                        if (options instanceof Event) {
                            options = options.detail;
                        }

                        if (['interactive', 'complete'].includes(document.readyState)) {
                            renderCallback(options);
                        } else {
                            document.addEventListener('DOMContentLoaded', () => renderCallback(options));
                        }
                    };

                    const addScriptAndRender = (options) => {
                        const mainScript = {$escapedMainScript};

                        const existingTag = document.querySelector('script[src="' + mainScript + '"]');

                        if (window.flasher || !mainScript) {
                            render(options);
                        } else if (existingTag) {
                            // The script was added by another block or by the page, but has not run yet
                            existingTag.addEventListener('load', () => render(options), { once: true });
                        } else {
                            const tag = document.createElement('script');
                            tag.src = mainScript;
                            tag.type = 'text/javascript';
                            {$scriptTagWithNonce}
                            tag.onload = () => render(options);

                            document.head.appendChild(tag);
                        }
                    };

                    const addRenderListener = () => {
                        // A navigation may replace the scripts of the page, the document and its listeners stay
                        if (!document.flasherListening) {
                            document.flasherListening = true;
                            document.addEventListener('flasher:render', render);
                            document.addEventListener('turbo:before-cache', () => {
                                document.querySelectorAll('.fl-wrapper').forEach(el => el.remove());
                            });
                        }

                        {$livewireListener}
                    };

                    const options = [];
                    options.push({$jsonOptions});
                    {$replaceMe}
                    addScriptAndRender(mergeOptions(...options));
                    addRenderListener();
                })(window, document);
            </script>
        JAVASCRIPT;
    }

    private function getLivewireListenerScript(): string
    {
        if (!class_exists(LivewireManager::class)) {
            return '';
        }

        return <<<JAVASCRIPT
            document.addEventListener('livewire:navigating', () => {
                document.querySelectorAll('.fl-wrapper').forEach(el => el.remove());
            });
        JAVASCRIPT;
    }
}
