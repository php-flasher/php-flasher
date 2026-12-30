<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\Response\Presenter;

use Flasher\Prime\Asset\AssetManager;
use Flasher\Prime\Notification\Envelope;
use Flasher\Prime\Notification\Notification;
use Flasher\Prime\Response\Presenter\HtmlPresenter;
use Flasher\Prime\Response\Resource\ResourceManager;
use Flasher\Prime\Response\Response;
use Flasher\Prime\Stamp\HtmlStamp;
use Flasher\Prime\Stamp\IdStamp;
use Flasher\Prime\Stamp\PluginStamp;
use Flasher\Prime\Template\TemplateEngineInterface;
use Livewire\LivewireManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HtmlPresenterTest extends TestCase
{
    public function testArrayPresenter(): void
    {
        $envelopes = [];

        $notification = new Notification();
        $notification->setMessage('success message');
        $notification->setTitle('PHPFlasher');
        $notification->setType('success');
        $envelopes[] = new Envelope($notification);

        $notification = new Notification();
        $notification->setMessage('warning message');
        $notification->setTitle('yoeunes/toastr');
        $notification->setType('warning');
        $envelopes[] = new Envelope($notification);

        $scriptTagWithNonce = '';
        $livewireListener = $this->getLivewireListenerScript();
        $navigateOnce = class_exists(LivewireManager::class) ? ' data-navigate-once' : '';

        $response = <<<JAVASCRIPT
            <script type="text/javascript" class="flasher-js"{$navigateOnce}>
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

                        const mainScript = "";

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
                    options.push({"envelopes":[{"title":"PHPFlasher","message":"success message","type":"success","options":[],"metadata":[]},{"title":"yoeunes\/toastr","message":"warning message","type":"warning","options":[],"metadata":[]}],"scripts":[],"styles":[],"options":[],"context":[]});
                    /** {--FLASHER_REPLACE_ME--} **/
                    addScriptAndRender(mergeOptions(...options));
                    addRenderListener();
                })(window, document);
            </script>
        JAVASCRIPT;

        $presenter = new HtmlPresenter();

        $this->assertSame($response, $presenter->render(new Response($envelopes, [])));
    }

    public function testItRenderOnlyEnvelopesAsJsonObject(): void
    {
        $envelopes = [];

        $notification = new Notification();
        $notification->setMessage('success message');
        $notification->setTitle('PHPFlasher');
        $notification->setType('success');
        $envelopes[] = new Envelope($notification);

        $notification = new Notification();
        $notification->setMessage('warning message');
        $notification->setTitle('yoeunes/toastr');
        $notification->setType('warning');
        $envelopes[] = new Envelope($notification);

        $response = '{"envelopes":[{"title":"PHPFlasher","message":"success message","type":"success","options":[],"metadata":[]},{"title":"yoeunes\/toastr","message":"warning message","type":"warning","options":[],"metadata":[]}],"scripts":[],"styles":[],"options":[],"context":{"envelopes_only":true}}';

        $presenter = new HtmlPresenter();

        $this->assertSame($response, $presenter->render(new Response($envelopes, ['envelopes_only' => true])));
    }

    public function testRenderWithCspScriptNonce(): void
    {
        $envelopes = [];

        $notification = new Notification();
        $notification->setMessage('success message');
        $envelopes[] = new Envelope($notification);

        $presenter = new HtmlPresenter();
        $response = new Response($envelopes, ['csp_script_nonce' => 'test-nonce-123']);

        $result = $presenter->render($response);

        // Nonce should be HTML-escaped in attribute context
        $this->assertStringContainsString("nonce='test-nonce-123'", $result);
        // Nonce should be JSON-encoded in JavaScript context (uses double quotes)
        $this->assertStringContainsString('tag.setAttribute(\'nonce\', "test-nonce-123");', $result);
    }

    public function testRenderEscapesXssInNonce(): void
    {
        $envelopes = [];

        $notification = new Notification();
        $notification->setMessage('success message');
        $envelopes[] = new Envelope($notification);

        $presenter = new HtmlPresenter();
        // Attempt XSS injection via nonce
        $maliciousNonce = "'; alert('xss'); //";
        $response = new Response($envelopes, ['csp_script_nonce' => $maliciousNonce]);

        $result = $presenter->render($response);

        // The malicious payload should be escaped, not executed as code
        // HTML attribute should use htmlspecialchars escaping (ENT_HTML5 uses &apos;)
        $this->assertStringContainsString("nonce='&apos;; alert(&apos;xss&apos;); //'", $result);
        // JavaScript should use JSON encoding which escapes the single quotes
        $this->assertStringContainsString('tag.setAttribute(\'nonce\', "\'; alert(\'xss\'); \/\/");', $result);
        // The raw malicious string should NOT appear unescaped
        $this->assertStringNotContainsString("nonce=''; alert('xss');", $result);
    }

    public function testRenderEscapesXssInMainScript(): void
    {
        $envelopes = [];

        $notification = new Notification();
        $notification->setMessage('success message');
        $envelopes[] = new Envelope($notification);

        $presenter = new HtmlPresenter();
        // Attempt XSS injection via mainScript
        $maliciousScript = "'; alert('xss'); //";
        $response = new Response($envelopes, []);
        $response->setMainScript($maliciousScript);

        $result = $presenter->render($response);

        // The malicious payload should be JSON-encoded, preventing code execution
        $this->assertStringContainsString('const mainScript = "\'; alert(\'xss\'); \/\/";', $result);
        // The raw malicious string should NOT appear unescaped
        $this->assertStringNotContainsString("const mainScript = ''; alert('xss');", $result);
    }

    public function testRenderEscapesTagsInMessages(): void
    {
        $message = '<!--<script>';

        $notification = new Notification();
        $notification->setMessage($message);

        $envelopes = [new Envelope($notification)];
        $presenter = new HtmlPresenter();

        // "<!--<script>" would stop the browser from seeing the closing </script> tag
        $this->assertStringNotContainsString('<!--', $presenter->render(new Response($envelopes, [])));

        // The message itself is unchanged once the JSON is decoded
        $json = $presenter->render(new Response($envelopes, ['envelopes_only' => true]));
        $options = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        $this->assertSame($message, $options['envelopes'][0]['message']);
    }

    #[DataProvider('unsafePayloadProvider')]
    public function testPayloadNeverContainsRawTags(string $value): void
    {
        $notification = new Notification();
        $notification->setTitle($value);
        $notification->setMessage($value);
        $notification->setOption('footer', $value);

        // On a second render this JSON is injected as is into the script already on the page
        $json = (new HtmlPresenter())->render(new Response([new Envelope($notification)], ['envelopes_only' => true]));

        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('>', $json);

        $envelope = json_decode($json, true, 512, \JSON_THROW_ON_ERROR)['envelopes'][0];
        $this->assertSame([$value, $value, $value], [$envelope['title'], $envelope['message'], $envelope['options']['footer']]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafePayloadProvider(): iterable
    {
        yield 'comment and script' => ['<!--<script>'];
        yield 'uppercase script' => ['<!-- <SCRIPT>alert(1)</SCRIPT>'];
        yield 'closing tags' => ['</script></body></html>'];
        yield 'allowed html, quotes and unicode' => ['<b class="x">L\'été</b> 🎉'];
    }

    public function testRenderWithHtmlMetadata(): void
    {
        $first = new Notification();
        $first->setMessage('First');
        $second = new Notification();
        $second->setMessage('Second');
        $envelopes = [
            new Envelope($first, [new IdStamp('11'), new HtmlStamp('<div>First, by the view</div>')]),
            new Envelope($second, [new IdStamp('22')]),
        ];

        $html = (new HtmlPresenter())->render(new Response($envelopes, []));

        $this->assertStringStartsWith('<div>First, by the view</div>', ltrim($html));
        $this->assertStringContainsString('<script type="text/javascript" class="flasher-js"', $html);

        $this->assertSame(1, preg_match('/options\.push\((.*)\);/', $html, $matches));
        /** @var array{envelopes: array<int, array{message: string}>, rendered: list<array{id: string}>} $options */
        $options = json_decode($matches[1], true, 512, \JSON_THROW_ON_ERROR);
        // The browser reads a list: with a key left out, it would be an object
        $this->assertTrue(array_is_list($options['envelopes']));
        $this->assertSame(['Second'], array_column($options['envelopes'], 'message'));
        $this->assertSame([['id' => '11']], $options['rendered']);

        // What is added to the script of a template has no place for the HTML: it is given apart
        $added = json_decode((new HtmlPresenter())->render(new Response($envelopes, ['envelopes_only' => true])), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertIsArray($added);
        $this->assertSame('<div>First, by the view</div>', $added['html']);
    }

    public function testRenderEmbedsPrefixedMainScriptWhenPublicPathIsConfigured(): void
    {
        $presenter = new HtmlPresenter();
        $response = new Response([new Envelope(new Notification())], []);
        $response->setMainScript('/Symfony/vendor/flasher/flasher.min.js');

        $result = $presenter->render($response);

        $this->assertStringContainsString(
            'const mainScript = "\/Symfony\/vendor\/flasher\/flasher.min.js";',
            $result,
        );
    }

    public function testRenderEmbedsPrefixedStylesAndScriptsInJsonOptions(): void
    {
        $presenter = new HtmlPresenter();
        $response = new Response([new Envelope(new Notification())], []);
        $response->setMainScript('/Symfony/vendor/flasher/flasher.min.js');
        $response->addScripts(['/Symfony/vendor/flasher/extra.min.js']);
        $response->addStyles(['/Symfony/vendor/flasher/flasher.min.css']);

        $result = $presenter->render($response);

        $this->assertStringContainsString('"\/Symfony\/vendor\/flasher\/extra.min.js"', $result);
        $this->assertStringContainsString('"\/Symfony\/vendor\/flasher\/flasher.min.css"', $result);
    }

    public function testRenderEmbedsPrefixedUrlsInAjaxEnvelopesOnlyMode(): void
    {
        $presenter = new HtmlPresenter();
        $response = new Response([new Envelope(new Notification())], ['envelopes_only' => true]);
        $response->setMainScript('/Symfony/vendor/flasher/flasher.min.js');
        $response->addStyles(['/Symfony/vendor/flasher/flasher.min.css']);

        $result = $presenter->render($response);

        // envelopes_only mode returns raw JSON (not wrapped in <script>).
        $this->assertJson($result);
        $decoded = json_decode($result, true);
        $this->assertIsArray($decoded);
        $this->assertSame(['/Symfony/vendor/flasher/flasher.min.css'], $decoded['styles']);
    }

    public function testFullPipelineAppliesPublicPathFromAssetManagerToRenderedOutput(): void
    {
        // End-to-end: AssetManager → ResourceManager → Response → HtmlPresenter.
        // This is the #298 scenario: app mounted at /Symfony, flasher.min.js must resolve there.
        $assetManager = new AssetManager(
            __DIR__.'/../../Fixtures/Asset',
            __DIR__.'/../../Fixtures/Asset/non-existent-manifest.json',
            '/Symfony',
        );

        $templateEngine = $this->createMock(TemplateEngineInterface::class);
        $resourceManager = new ResourceManager($templateEngine, $assetManager, '/vendor/flasher/flasher.min.js', [
            'flasher' => [
                'scripts' => [],
                'styles' => ['/vendor/flasher/flasher.min.css'],
                'options' => [],
            ],
        ]);

        $response = new Response([new Envelope(new Notification(), [new PluginStamp('flasher')])], []);
        $response = $resourceManager->populateResponse($response);

        $result = (new HtmlPresenter())->render($response);

        $this->assertStringContainsString(
            'const mainScript = "\/Symfony\/vendor\/flasher\/flasher.min.js";',
            $result,
        );
        $this->assertStringContainsString('"\/Symfony\/vendor\/flasher\/flasher.min.css"', $result);
        // Also confirm the old un-prefixed form is NOT present anywhere in the output.
        $this->assertStringNotContainsString('"\/vendor\/flasher\/flasher.min.js"', $result);
    }

    public function testFullPipelineLeavesRenderedOutputUnchangedWhenPublicPathIsEmpty(): void
    {
        // Backwards-compat regression guard: document-root deployments must see the
        // same output as before the patch (no prefix, no mutation).
        $assetManager = new AssetManager(
            __DIR__.'/../../Fixtures/Asset',
            __DIR__.'/../../Fixtures/Asset/non-existent-manifest.json',
            '',
        );

        $templateEngine = $this->createMock(TemplateEngineInterface::class);
        $resourceManager = new ResourceManager($templateEngine, $assetManager, '/vendor/flasher/flasher.min.js', [
            'flasher' => [
                'scripts' => [],
                'styles' => ['/vendor/flasher/flasher.min.css'],
                'options' => [],
            ],
        ]);

        $response = new Response([new Envelope(new Notification(), [new PluginStamp('flasher')])], []);
        $response = $resourceManager->populateResponse($response);

        $result = (new HtmlPresenter())->render($response);

        $this->assertStringContainsString(
            'const mainScript = "\/vendor\/flasher\/flasher.min.js";',
            $result,
        );
        $this->assertStringContainsString('"\/vendor\/flasher\/flasher.min.css"', $result);
        $this->assertStringNotContainsString('/Symfony/', $result);
    }

    /**
     * Generate the script for Livewire event handling.
     */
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
