<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\Http;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Http\Csp\ContentSecurityPolicyHandlerInterface;
use Flasher\Prime\Http\RequestAttributesInterface;
use Flasher\Prime\Http\RequestInterface;
use Flasher\Prime\Http\ResponseExtension;
use Flasher\Prime\Http\ResponseInterface;
use Flasher\Prime\Http\TemplateRenderer;
use Flasher\Prime\Response\Presenter\HtmlPresenter;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResponseExtensionTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function testRenderWithHtmlInjection(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);
        $htmlResponse = '<div>Flasher HTML</div>';

        $contentBefore = 'before content '.HtmlPresenter::BODY_END_PLACE_HOLDER.' after content';

        $cspHandler->expects()->updateResponseHeaders($request, $response)->once()->andReturn([
            'csp_script_nonce' => 'script-nonce',
            'csp_style_nonce' => 'style-nonce',
        ]);

        $flasher->expects()->render('html', [], [
            'envelopes_only' => false,
            'csp_script_nonce' => 'script-nonce',
            'csp_style_nonce' => 'style-nonce',
        ])->once()->andReturn($htmlResponse);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'hasHeader' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);
        $response->expects('setContent')->with('before content '.$htmlResponse."\n</body> after content");

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $modifiedResponse = $responseExtension->render($request, $response);

        $this->assertInstanceOf(ResponseInterface::class, $modifiedResponse);
    }

    #[DataProvider('noPageProvider')]
    public function testNothingIsAddedToWhatIsNoPage(bool $isXmlHttpRequest, bool $isHtmlRequestFormat, bool $isHtml): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $request->allows([
            'isXmlHttpRequest' => $isXmlHttpRequest,
            'isHtmlRequestFormat' => $isHtmlRequestFormat,
            'hasHeader' => false,
        ]);
        $response->allows([
            'isSuccessful' => true,
            'isHtml' => $isHtml,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
        ]);

        $response->allows('getContent')->never();
        $flasher->allows('render')->never();

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $unmodifiedResponse = $responseExtension->render($request, $response);

        $this->assertSame($response, $unmodifiedResponse);
    }

    /**
     * @return iterable<string, array{bool, bool, bool}>
     */
    public static function noPageProvider(): iterable
    {
        yield 'part of a page' => [true, true, true];
        yield 'request for another format' => [false, false, true];
        yield 'response in another format' => [false, true, false];
    }

    public function testRenderWithoutPlaceholder(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $contentBefore = 'content without placeholder';

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);

        $flasher->allows('render')->never();

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $unmodifiedResponse = $responseExtension->render($request, $response);

        $this->assertSame($response, $unmodifiedResponse);
    }

    #[DataProvider('placeholderProvider')]
    public function testRenderWithDifferentPlaceholders(string $placeholder): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);
        $htmlResponse = '<div>Flasher HTML</div>';

        $contentBefore = "before content {$placeholder} after content";

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->allows()->render('html', [], \Mockery::any())->andReturn($htmlResponse);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
            'setContent' => \Mockery::any(),
        ]);

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $responseExtension->render($request, $response);

        $expectedContent = str_replace($placeholder, "{$htmlResponse}\n{$placeholder}", $contentBefore);

        $response->shouldHaveReceived('setContent')->with($expectedContent)->once();
    }

    public function testRenderWithCspNonces(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $cspNonceScript = 'nonce-script';
        $cspNonceStyle = 'nonce-style';
        $contentBefore = 'content '.HtmlPresenter::BODY_END_PLACE_HOLDER;

        $cspHandler->expects()->updateResponseHeaders($request, $response)->once()->andReturn([
            'csp_script_nonce' => $cspNonceScript,
            'csp_style_nonce' => $cspNonceStyle,
        ]);

        $flasher->expects()->render('html', [], [
            'envelopes_only' => false,
            'csp_script_nonce' => $cspNonceScript,
            'csp_style_nonce' => $cspNonceStyle,
        ])->once()->andReturn('<div>Flasher HTML with CSP</div>');

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'hasHeader' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
            'setContent' => \Mockery::any(),
        ]);

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $responseExtension->render($request, $response);
    }

    public static function placeholderProvider(): \Iterator
    {
        yield [HtmlPresenter::HEAD_END_PLACE_HOLDER];
        yield [HtmlPresenter::BODY_END_PLACE_HOLDER];
    }

    public function testRenderWithEmptyHtmlResponse(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $contentBefore = 'content '.HtmlPresenter::BODY_END_PLACE_HOLDER;

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->expects()->render('html', [], \Mockery::any())->andReturn('');

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);

        $response->shouldNotHaveReceived('setContent');

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $result = $responseExtension->render($request, $response);

        $this->assertSame($response, $result);
    }

    public function testRenderWithExcludedPath(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $response = \Mockery::mock(ResponseInterface::class, [
            'isHtml' => true,
            'isSuccessful' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => '<body></body>',
        ]);
        $response->allows('setContent')->never();

        // Create a concrete request class with getUri method for method_exists to work
        $request = new class implements RequestInterface {
            public function isXmlHttpRequest(): bool
            {
                return false;
            }

            public function isHtmlRequestFormat(): bool
            {
                return true;
            }

            public function getUri(): string
            {
                return '/admin/dashboard';
            }

            public function hasSession(): bool
            {
                return false;
            }

            public function isSessionStarted(): bool
            {
                return false;
            }

            public function hasType(string $type): bool
            {
                return false;
            }

            public function getType(string $type): string|array
            {
                return [];
            }

            public function forgetType(string $type): void
            {
            }

            public function hasHeader(string $name): bool
            {
                return false;
            }

            public function getHeader(string $name): ?string
            {
                return null;
            }
        };

        $responseExtension = new ResponseExtension($flasher, $cspHandler, ['#^/admin#']);
        $result = $responseExtension->render($request, $response);

        $this->assertSame($response, $result);
    }

    public function testRenderWithExcludedPathNotMatching(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);
        $htmlResponse = '<div>Flasher</div>';

        $contentBefore = 'content '.HtmlPresenter::BODY_END_PLACE_HOLDER;

        // Create a concrete request class with getUri method for method_exists to work
        $request = new class implements RequestInterface {
            public function isXmlHttpRequest(): bool
            {
                return false;
            }

            public function isHtmlRequestFormat(): bool
            {
                return true;
            }

            public function getUri(): string
            {
                return '/user/profile';
            }

            public function hasSession(): bool
            {
                return false;
            }

            public function isSessionStarted(): bool
            {
                return false;
            }

            public function hasType(string $type): bool
            {
                return false;
            }

            public function getType(string $type): string|array
            {
                return [];
            }

            public function forgetType(string $type): void
            {
            }

            public function hasHeader(string $name): bool
            {
                return false;
            }

            public function getHeader(string $name): ?string
            {
                return null;
            }
        };

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->allows()->render('html', [], \Mockery::any())->andReturn($htmlResponse);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);
        $response->expects('setContent')->with(\Mockery::pattern('#'.preg_quote($htmlResponse, '#').'\n</(head|body)>#'));

        $responseExtension = new ResponseExtension($flasher, $cspHandler, ['#^/admin#']);
        $result = $responseExtension->render($request, $response);

        $this->assertInstanceOf(ResponseInterface::class, $result);
    }

    public function testRenderNotRenderableDueToRedirection(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => true,
            'isAttachment' => false,
            'isJson' => false,
        ]);

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $result = $responseExtension->render($request, $response);

        $this->assertSame($response, $result);
    }

    public function testRenderNotRenderableDueToJson(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => true,
        ]);

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $result = $responseExtension->render($request, $response);

        $this->assertSame($response, $result);
    }

    public function testRenderNotRenderableDueToAttachment(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => true,
            'isJson' => false,
        ]);

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $result = $responseExtension->render($request, $response);

        $this->assertSame($response, $result);
    }

    public function testRenderWithInvalidRegexPatternInExcludedPaths(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);
        $htmlResponse = '<div>Flasher</div>';

        $contentBefore = 'content '.HtmlPresenter::BODY_END_PLACE_HOLDER;

        // Create a concrete request class with getUri method
        $request = new class implements RequestInterface {
            public function isXmlHttpRequest(): bool
            {
                return false;
            }

            public function isHtmlRequestFormat(): bool
            {
                return true;
            }

            public function getUri(): string
            {
                return '/user/profile';
            }

            public function hasSession(): bool
            {
                return false;
            }

            public function isSessionStarted(): bool
            {
                return false;
            }

            public function hasType(string $type): bool
            {
                return false;
            }

            public function getType(string $type): string|array
            {
                return [];
            }

            public function forgetType(string $type): void
            {
            }

            public function hasHeader(string $name): bool
            {
                return false;
            }

            public function getHeader(string $name): ?string
            {
                return null;
            }
        };

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->allows()->render('html', [], \Mockery::any())->andReturn($htmlResponse);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);
        $response->expects('setContent')->with(\Mockery::pattern('#'.preg_quote($htmlResponse, '#').'\n</(head|body)>#'));

        // Test with invalid regex - should trigger warning but continue
        $invalidPatterns = ['[invalid regex'];

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, \E_USER_WARNING);

        try {
            $responseExtension = new ResponseExtension($flasher, $cspHandler, $invalidPatterns);
            $responseExtension->render($request, $response);
        } finally {
            restore_error_handler();
        }

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('[invalid regex', $warnings[0]);
    }

    public function testRenderWithUnicodeContent(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $unicodeHtmlResponse = '<div>已保存 – 🎉</div>';
        $contentBefore = '<!DOCTYPE html><html><head></head><body>Größe, 名前'.HtmlPresenter::BODY_END_PLACE_HOLDER.'</body></html>';

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->allows()->render('html', [], \Mockery::any())->andReturn($unicodeHtmlResponse);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);
        $response->expects('setContent')->with("<!DOCTYPE html><html><head>{$unicodeHtmlResponse}\n</head><body>Größe, 名前</body></body></html>");

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $result = $responseExtension->render($request, $response);

        $this->assertInstanceOf(ResponseInterface::class, $result);
    }

    public function testRenderWithSpecialHtmlCharacters(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $specialHtmlResponse = '<div class="flasher" data-message="Test &amp; &lt;script&gt;">Notification</div>';
        $contentBefore = '<html><body>Content with &amp; special <characters>'.HtmlPresenter::BODY_END_PLACE_HOLDER.'</body></html>';

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->allows()->render('html', [], \Mockery::any())->andReturn($specialHtmlResponse);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);

        $response->expects('setContent')->once()->with(\Mockery::on(function ($content) use ($specialHtmlResponse) {
            $this->assertStringContainsString($specialHtmlResponse, $content);
            $this->assertStringContainsString('&amp; special', $content);

            return true;
        }));

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $responseExtension->render($request, $response);
    }

    public function testRenderWithVeryLargeResponseBody(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $htmlResponse = '<div>Flasher notification</div>';
        // Create a large content body (simulate a large HTML page)
        $largeContent = str_repeat('<p>Lorem ipsum dolor sit amet</p>', 10000);
        $contentBefore = '<html><body>'.$largeContent.HtmlPresenter::BODY_END_PLACE_HOLDER.'</body></html>';

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->allows()->render('html', [], \Mockery::any())->andReturn($htmlResponse);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);

        $response->expects('setContent')->once()->with(\Mockery::on(function ($content) use ($htmlResponse, $largeContent, $contentBefore) {
            $this->assertStringContainsString($htmlResponse, $content);
            $this->assertStringContainsString($largeContent, $content);
            // Verify content length increased by the HTML response
            $this->assertGreaterThan(\strlen($contentBefore), \strlen($content));

            return true;
        }));

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $responseExtension->render($request, $response);
    }

    public function testScriptGoesInTheHeadWhenThePageHasBoth(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $htmlResponse = '<div>Flasher notification</div>';
        $contentBefore = '<html>'.HtmlPresenter::HEAD_END_PLACE_HOLDER.'<body>content'.HtmlPresenter::BODY_END_PLACE_HOLDER.'</body></html>';

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->allows()->render('html', [], \Mockery::any())->andReturn($htmlResponse);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);

        $response->expects('setContent')->with("<html>{$htmlResponse}\n</head><body>content</body></body></html>");

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $responseExtension->render($request, $response);
    }

    public function testRenderPreservesContentEncoding(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        $htmlResponse = '<div>Notification</div>';
        // Content with various encodings and character sets
        $contentBefore = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"></head><body>Content with special chars: &copy; &trade; &nbsp;'.HtmlPresenter::BODY_END_PLACE_HOLDER.'</body></html>';

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->allows()->render('html', [], \Mockery::any())->andReturn($htmlResponse);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);

        $response->expects('setContent')->once()->with(\Mockery::on(function ($content) {
            // Verify HTML entities are preserved
            $this->assertStringContainsString('&copy;', $content);
            $this->assertStringContainsString('&trade;', $content);
            $this->assertStringContainsString('&nbsp;', $content);
            $this->assertStringContainsString('charset="UTF-8"', $content);

            return true;
        }));

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $responseExtension->render($request, $response);
    }

    public function testRenderWithEmptyBody(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class);
        $response = \Mockery::mock(ResponseInterface::class);

        // Empty body but with placeholder
        $contentBefore = HtmlPresenter::BODY_END_PLACE_HOLDER;
        $htmlResponse = '<div>Flasher</div>';

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        $flasher->allows()->render('html', [], \Mockery::any())->andReturn($htmlResponse);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);

        $response->expects('setContent')->once()->with(\Mockery::on(function ($content) use ($htmlResponse) {
            $this->assertStringContainsString($htmlResponse, $content);

            return true;
        }));

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $responseExtension->render($request, $response);
    }

    #[DataProvider('printedProvider')]
    public function testWhatThePageAlreadyHoldsIsNotAskedAgain(string $page, array $criteria): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = \Mockery::mock(RequestInterface::class, ['isXmlHttpRequest' => false, 'isHtmlRequestFormat' => true, 'hasHeader' => false]);
        $response = \Mockery::mock(ResponseInterface::class, [
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'hasHeader' => false,
            'removeHeader' => null,
            'getContent' => $page,
        ]);
        $response->allows('setContent');

        $cspHandler->allows('updateResponseHeaders')->andReturn([]);
        $flasher->expects('render')->with('html', $criteria, \Mockery::any())->andReturn('{"envelopes":[]}');

        (new ResponseExtension($flasher, $cspHandler))->render($request, $response);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function printedProvider(): iterable
    {
        $end = HtmlPresenter::FLASHER_REPLACE_ME.'</script></body>';

        yield 'nothing printed' => ['<script>options.push({"envelopes":[]});'.$end, []];
        yield 'two printed' => ['<script>options.push({"envelopes":[{"message":"a","metadata":{"id":"11"}},{"message":"b","metadata":{"id":"22"}}]});'.$end, ['except' => ['11', '22']]];
        yield 'escaped identifier' => ['<script>options.push({"envelopes":[{"metadata":{"id":"a\/b\"c\u003C"}}]});'.$end, ['except' => ['a/b"c<']]];
        yield 'identifier in the text of a message' => ['<script>options.push({"envelopes":[{"message":"\"id\":\"11\""}]});'.$end, []];
        yield 'text of a visitor' => ['<p>options.push({"envelopes":[{"metadata":{"id":"11"}}]});</p></body>', []];
        yield 'identifier of another script' => ['<script>var user = {"id":"11"}</script></body>', []];
    }

    /**
     * @param array{csp_script_nonce?: string, csp_style_nonce?: string} $nonces
     */
    #[DataProvider('cacheControlProvider')]
    public function testPageOfOneVisitorIsKeptByNoSharedCache(array $nonces, string $html, ?string $cacheControl, ?string $expected): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class, ['render' => $html]);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class, ['updateResponseHeaders' => $nonces]);
        $request = \Mockery::mock(RequestInterface::class, ['isXmlHttpRequest' => false, 'isHtmlRequestFormat' => true, 'hasHeader' => false]);

        $headers = array_filter(['Cache-Control' => $cacheControl, 'ETag' => '"page"', 'Last-Modified' => 'Tue, 29 Dec 2026 10:00:00 GMT'], is_string(...));
        $response = \Mockery::mock(ResponseInterface::class, [
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => '<body></body>',
        ]);
        $response->allows('setContent');
        $response->allows('hasHeader')->andReturnUsing(static function (string $name) use (&$headers) {
            return isset($headers[$name]);
        });
        $response->allows('getHeader')->andReturnUsing(static function (string $name) use (&$headers) {
            return $headers[$name] ?? null;
        });
        $response->allows('setHeader')->andReturnUsing(static function (string $name, string $value) use (&$headers) {
            $headers[$name] = $value;
        });
        $response->allows('removeHeader')->andReturnUsing(static function (string $name) use (&$headers) {
            unset($headers[$name]);
        });

        (new ResponseExtension($flasher, $cspHandler))->render($request, $response);

        $this->assertSame($expected, $headers['Cache-Control'] ?? null);

        $isForOneVisitor = [] !== $nonces || str_contains($html, 'Saved');
        $this->assertSame(!$isForOneVisitor, isset($headers['ETag']));
        $this->assertSame(!$isForOneVisitor, isset($headers['Last-Modified']));
    }

    /**
     * @return iterable<string, array{array{csp_script_nonce?: string, csp_style_nonce?: string}, string, ?string, ?string}>
     */
    public static function cacheControlProvider(): iterable
    {
        $nonces = ['csp_script_nonce' => 'abc', 'csp_style_nonce' => 'def'];
        $empty = 'options.push({"envelopes":[],"scripts":[]});';
        $message = 'options.push({"envelopes":[{"message":"Saved"}],"scripts":[]});';
        $view = '<p>Saved</p>options.push({"envelopes":[],"scripts":[],"rendered":[{"id":"11"}]});';

        yield 'nothing for this visitor' => [[], $empty, 'public, max-age=60, s-maxage=600', 'public, max-age=60, s-maxage=600'];

        yield 'nonce, public' => [$nonces, $empty, 'public', 'private'];
        yield 'nonce, public first' => [$nonces, $empty, 'public, max-age=3600', 'max-age=3600, private'];
        yield 'nonce, public last' => [$nonces, $empty, 'max-age=3600, public', 'max-age=3600, private'];
        yield 'nonce, both, without spaces' => [$nonces, $empty, 'max-age=60,Public,S-MaxAge=7200,must-revalidate', 'max-age=60, must-revalidate, private'];
        yield 'nonce, shared age only' => [$nonces, $empty, 's-maxage=7200', 'private'];
        yield 'nonce, already private' => [$nonces, $empty, 'max-age=3600, private', 'max-age=3600, private'];
        yield 'nonce, name that starts the same way' => [$nonces, $empty, 'max-age=60, public-data', 'max-age=60, public-data, private'];
        yield 'nonce, names in quotes' => [$nonces, $empty, 'private="a, public, b", public', 'private="a, public, b", private'];
        yield 'nonce, no cache header' => [$nonces, $empty, null, null];

        yield 'message, public' => [[], $message, 'public, max-age=60', 'no-cache, private'];
        yield 'message, kept without asking' => [[], $message, 'private, immutable, stale-while-revalidate=30, stale-if-error=60', 'private, no-cache'];
        yield 'message, kept by the browser' => [[], $message, 'private, max-age=60', 'private, no-cache'];
        yield 'message, kept by nobody' => [[], $message, 'no-store, private', 'no-store, private'];
        yield 'message, default of the frameworks' => [[], $message, 'no-cache, private', 'no-cache, private'];
        yield 'message, no cache header' => [[], $message, null, null];
        yield 'message, a header kept by nobody' => [[], $message, 'max-age=60, no-cache="Set-Cookie"', 'no-cache="Set-Cookie", no-cache, private'];
        yield 'message, printed by a view' => [[], $view, 'public', 'no-cache, private'];
    }

    #[DataProvider('placeProvider')]
    public function testScriptGoesInThePageItself(string $page, ?string $expected): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class, ['render' => 'HERE']);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class, ['updateResponseHeaders' => []]);
        $request = \Mockery::mock(RequestInterface::class, ['isXmlHttpRequest' => false, 'isHtmlRequestFormat' => true, 'hasHeader' => false]);
        $response = \Mockery::mock(ResponseInterface::class, [
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $page,
        ]);

        $content = null;
        $response->allows('setContent')->andReturnUsing(static function (string $value) use (&$content): void {
            $content = $value;
        });

        (new ResponseExtension($flasher, $cspHandler))->render($request, $response);

        $this->assertSame($expected, $content);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function placeProvider(): iterable
    {
        $print = "<script>w.document.write('<html><head></head><body></body></html>')</script>";

        yield 'page' => ['<head></head><body></body>', "<head>HERE\n</head><body></body>"];
        yield 'page in capitals' => ['<HEAD></HEAD><BODY></BODY>', "<HEAD>HERE\n</HEAD><BODY></BODY>"];
        yield 'page without a head' => ['<body></body>', "<body>HERE\n</body>"];
        yield 'other page in a script of the body' => ["<head></head><body>$print</body>", "<head>HERE\n</head><body>$print</body>"];
        yield 'other page in a script of the head' => ["<head>$print</head><body></body>", "<head>{$print}HERE\n</head><body></body>"];
        yield 'other page in a script, no head' => ["<body>$print</body>", "<body>{$print}HERE\n</body>"];
        yield 'other page in a script, and no page' => [$print, null];
        yield 'other page in a comment' => ['<!-- <head></head> --><head></head>', "<!-- <head></head> --><head>HERE\n</head>"];
        yield 'other page in a field' => ['<head></head><textarea><head></head></textarea>', "<head>HERE\n</head><textarea><head></head></textarea>"];
        yield 'other page in a frame' => ['<head></head><iframe srcdoc="<head></head>"></iframe>', "<head>HERE\n</head><iframe srcdoc=\"<head></head>\"></iframe>"];
        yield 'comment in a title' => ['<head><title>Use <!-- in HTML</title></head>', "<head><title>Use <!-- in HTML</title>HERE\n</head>"];
        yield 'comment in a script' => ["<head><script>a = '<!--'</script></head>", "<head><script>a = '<!--'</script>HERE\n</head>"];
        yield 'comment that has no end' => ['<head></head><body></body><!-- end', "<head>HERE\n</head><body></body><!-- end"];
        yield 'many comments that have no end' => ['<body></body>'.str_repeat('<!--', 50000), "<body>HERE\n</body>".str_repeat('<!--', 50000)];
        yield 'two ends of the body' => ['<body></body></body>', "<body></body>HERE\n</body>"];
        yield 'mark that no template printed' => ['<head></head><p>'.HtmlPresenter::FLASHER_REPLACE_ME.'</p>', "<head>HERE\n</head><p>".HtmlPresenter::FLASHER_REPLACE_ME.'</p>'];
        yield 'mark that no template printed, and no page' => ['<p>'.HtmlPresenter::FLASHER_REPLACE_ME.'</p>', null];
    }

    public function testRenderWithFlasherReplaceMePlaceholder(): void
    {
        $flasher = \Mockery::mock(FlasherInterface::class);
        $cspHandler = \Mockery::mock(ContentSecurityPolicyHandlerInterface::class);
        $request = $this->createRequestWithAttributes();
        $response = \Mockery::mock(ResponseInterface::class);

        $script = '<script>'.HtmlPresenter::FLASHER_REPLACE_ME.'</script>';
        $printer = new TemplateRenderer(\Mockery::mock(FlasherInterface::class, ['render' => $script]));
        $contentBefore = 'content '.$printer->render($request).' more content';
        $htmlResponse = '{"envelopes":[]}';

        $cspHandler->allows()->updateResponseHeaders($request, $response)->andReturn([]);
        // When FLASHER_REPLACE_ME is used, envelopes_only should be true
        $flasher->expects()->render('html', [], \Mockery::on(function ($context) {
            return true === $context['envelopes_only'];
        }))->once()->andReturn($htmlResponse);

        $request->allows([
            'isXmlHttpRequest' => false,
            'isHtmlRequestFormat' => true,
            'hasHeader' => false,
        ]);

        $response->allows([
            'isSuccessful' => true,
            'isHtml' => true,
            'isRedirection' => false,
            'isAttachment' => false,
            'isJson' => false,
            'removeHeader' => null,
            'getContent' => $contentBefore,
        ]);

        $response->expects('setContent')->once()->with("content <script>options.push({\"envelopes\":[]});\n".HtmlPresenter::FLASHER_REPLACE_ME.'</script> more content');

        $responseExtension = new ResponseExtension($flasher, $cspHandler);
        $responseExtension->render($request, $response);
    }

    private function createRequestWithAttributes(): RequestInterface&RequestAttributesInterface&MockInterface
    {
        $attributes = new \ArrayObject();
        $request = \Mockery::mock(RequestInterface::class, RequestAttributesInterface::class);
        $request->allows('getAttribute')->andReturnUsing(static function (string $name) use ($attributes): mixed {
            return $attributes[$name] ?? null;
        });
        $request->allows('setAttribute')->andReturnUsing(static function (string $name, mixed $value) use ($attributes): void {
            $attributes[$name] = $value;
        });

        return $request;
    }
}
