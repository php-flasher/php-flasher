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

        /** @var array{envelopes: array<int, array{metadata: array{html?: string, id?: string}}>, rendered?: list<array{id: string}>, html?: string} $options */
        $options = $response->toArray();
        $html = '';

        foreach ($options['envelopes'] as $index => $envelope) {
            if (isset($envelope['metadata']['html'])) {
                $html .= $envelope['metadata']['html'];
                unset($options['envelopes'][$index]);

                // The page says what it shows, so that nothing is printed in it twice
                if (isset($envelope['metadata']['id'])) {
                    $options['rendered'][] = ['id' => $envelope['metadata']['id']];
                }
            }
        }

        $options['envelopes'] = array_values($options['envelopes']);

        if ($context['envelopes_only'] ?? false) {
            if ('' !== $html) {
                $options['html'] = $html;
            }

            return $this->encode($options);
        }

        $jsonOptions = $this->encode($options);
        $nonce = $context['csp_script_nonce'] ?? null;

        $escapedMainScript = $this->encode($response->getMainScript());
        $replaceMe = self::FLASHER_REPLACE_ME;
        // Escape nonce for HTML attribute context (prevent XSS)
        $escapedNonceHtml = $nonce ? htmlspecialchars($nonce, \ENT_QUOTES | \ENT_HTML5, 'UTF-8') : '';
        $nonceAttribute = $nonce ? " nonce='{$escapedNonceHtml}'" : '';
        $scriptTagWithNonce = $nonce ? "tag.setAttribute('nonce', {$this->encode($nonce)});" : '';
        $livewireListener = $this->getLivewireListenerScript();
        // When Livewire puts a page back, it runs the scripts of the body again but the ones marked this way
        $navigateOnce = '' !== $livewireListener ? ' data-navigate-once' : '';

        // The script holds no line comment: some applications remove the ends of line of their pages.
        // - The tag of the main script may be there already, from another block or from the page, and not have run yet.
        // - A navigation may replace the scripts of the page: the document stays, with its listeners.
        // - Turbo runs the scripts of the next head while the body of the page it leaves is still there. Livewire may
        //   load a page too: the first of the two that says it is done is the one that did.
        //   jQuery runs the scripts of a part of a page through a copy in the head, and the copy has no class.
        // - The attribute on a container says that PHPFlasher made it: the application may have one of the same name.
        // - Turbo keeps the page it leaves, and runs the scripts of its body again when the visitor comes back.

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

                    const isBeforeTheBody = () => {
                        const script = document.currentScript;

                        return Boolean(window.Turbo && document.readyState !== 'loading' && script && script.classList.contains('flasher-js') && script.parentNode === document.head);
                    };

                    const addScriptAndRender = (options) => {
                        if (isBeforeTheBody()) {
                            const events = ['turbo:render', 'livewire:navigated'];
                            const start = () => {
                                events.forEach(event => document.removeEventListener(event, start));
                                addScriptAndRender(options);
                            };

                            events.forEach(event => document.addEventListener(event, start));

                            return;
                        }

                        const mainScript = {$escapedMainScript};

                        const existingTag = document.querySelector('script[src="' + mainScript + '"]');

                        if (window.flasher || !mainScript) {
                            render(options);
                        } else if (existingTag) {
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
                        const listening = Symbol.for('flasher.listening');

                        if (document[listening]) {
                            return;
                        }

                        document[listening] = true;
                        document.addEventListener('flasher:render', render);
                        document.addEventListener('turbo:before-cache', () => {
                            document.querySelectorAll('.fl-wrapper, body script.flasher-js').forEach(el => el.remove());
                        });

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

    /**
     * Without "<" and ">", a value cannot break out of the inline script (e.g. "<!--<script>").
     * The notifications have left the storage: a message that is not UTF-8 is shown as well as it can be.
     *
     * @throws \JsonException
     */
    private function encode(mixed $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_HEX_TAG | \JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function getLivewireListenerScript(): string
    {
        if (!class_exists(LivewireManager::class)) {
            return '';
        }

        return <<<JAVASCRIPT
            document.addEventListener('livewire:navigating', () => {
                document.querySelectorAll('.fl-wrapper, .noty_modal, .notyf[data-turbo-temporary], .notyf-announcer[data-turbo-temporary], .noty_layout[data-turbo-temporary], #toast-container[data-turbo-temporary]').forEach(el => el.remove());
            });
        JAVASCRIPT;
    }
}
