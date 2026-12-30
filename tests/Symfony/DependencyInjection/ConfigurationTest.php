<?php

declare(strict_types=1);

namespace Flasher\Tests\Symfony\DependencyInjection;

use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Plugin\FlasherPlugin;
use Flasher\Symfony\DependencyInjection\Configuration;
use Flasher\Tests\Symfony\Fixtures\FlasherKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Exception\InvalidTypeException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Filesystem\Filesystem;

final class ConfigurationTest extends TestCase
{
    public function testValidConfiguration(): void
    {
        $configs = [
            'flasher' => [
                'default' => 'flasher',
                'main_script' => 'assets/flasher.js',
                'translate' => true,
                'inject_assets' => true,
                'filter' => ['limit' => 5],
            ],
        ];

        $processedConfig = $this->processConfiguration($configs);

        $this->assertSame('flasher', $processedConfig['default']);
        $this->assertSame('assets/flasher.js', $processedConfig['main_script']);
        $this->assertTrue($processedConfig['translate']);
        $this->assertTrue($processedConfig['inject_assets']);
        $this->assertSame(['limit' => 5], $processedConfig['filter']);
    }

    public function testConfigurationWithDefaults(): void
    {
        $configs = [
            'flasher' => [],
        ];

        $processedConfig = $this->processConfiguration($configs);

        $this->assertSame('flasher', $processedConfig['default']);
        $this->assertSame('/vendor/flasher/flasher.min.js', $processedConfig['main_script']);
        $this->assertTrue($processedConfig['translate']);
        $this->assertTrue($processedConfig['inject_assets']);
    }

    public function testInvalidConfiguration(): void
    {
        $this->expectException(\Exception::class);

        $configs = [
            'flasher' => [
                'default' => null,
            ],
        ];

        $this->processConfiguration($configs);
    }

    public function testMergedConfiguration(): void
    {
        $configs = [
            'flasher' => [
                'main_script' => 'assets/flasher.js',
                'styles' => ['assets/flasher.css'],
            ],
        ];

        $expectedConfig = [
            'default' => 'flasher',
            'main_script' => 'assets/flasher.js',
            'scripts' => [],
            'styles' => ['assets/flasher.css'],
            'options' => [],
            'plugins' => [
                'flasher' => [
                    'styles' => ['assets/flasher.css'],
                    'scripts' => [],
                    'options' => [],
                ],
            ],
            'themes' => [
                'amazon' => [
                    'scripts' => ['/vendor/flasher/themes/amazon/amazon.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/amazon/amazon.min.css',
                    ],
                    'options' => [],
                ],
                'amber' => [
                    'scripts' => ['/vendor/flasher/themes/amber/amber.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/amber/amber.min.css',
                    ],
                    'options' => [],
                ],
                'jade' => [
                    'scripts' => ['/vendor/flasher/themes/jade/jade.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/jade/jade.min.css',
                    ],
                    'options' => [],
                ],
                'crystal' => [
                    'scripts' => ['/vendor/flasher/themes/crystal/crystal.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/crystal/crystal.min.css',
                    ],
                    'options' => [],
                ],
                'emerald' => [
                    'scripts' => ['/vendor/flasher/themes/emerald/emerald.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/emerald/emerald.min.css',
                    ],
                    'options' => [],
                ],
                'sapphire' => [
                    'scripts' => ['/vendor/flasher/themes/sapphire/sapphire.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/sapphire/sapphire.min.css',
                    ],
                    'options' => [],
                ],
                'ruby' => [
                    'scripts' => ['/vendor/flasher/themes/ruby/ruby.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/ruby/ruby.min.css',
                    ],
                    'options' => [],
                ],
                'onyx' => [
                    'scripts' => ['/vendor/flasher/themes/onyx/onyx.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/onyx/onyx.min.css',
                    ],
                    'options' => [],
                ],
                'neon' => [
                    'scripts' => ['/vendor/flasher/themes/neon/neon.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/neon/neon.min.css',
                    ],
                    'options' => [],
                ],
                'aurora' => [
                    'scripts' => ['/vendor/flasher/themes/aurora/aurora.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/aurora/aurora.min.css',
                    ],
                    'options' => [],
                ],
                'minimal' => [
                    'scripts' => ['/vendor/flasher/themes/minimal/minimal.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/minimal/minimal.min.css',
                    ],
                    'options' => [],
                ],
                'material' => [
                    'scripts' => ['/vendor/flasher/themes/material/material.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/material/material.min.css',
                    ],
                    'options' => [],
                ],
                'google' => [
                    'scripts' => ['/vendor/flasher/themes/google/google.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/google/google.min.css',
                    ],
                    'options' => [],
                ],
                'ios' => [
                    'scripts' => ['/vendor/flasher/themes/ios/ios.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/ios/ios.min.css',
                    ],
                    'options' => [],
                ],
                'slack' => [
                    'scripts' => ['/vendor/flasher/themes/slack/slack.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/slack/slack.min.css',
                    ],
                    'options' => [],
                ],
                'facebook' => [
                    'scripts' => ['/vendor/flasher/themes/facebook/facebook.min.js'],
                    'styles' => [
                        '/vendor/flasher/flasher.min.css',
                        '/vendor/flasher/themes/facebook/facebook.min.css',
                    ],
                    'options' => [],
                ],
            ],
            'translate' => true,
            'inject_assets' => true,
            'excluded_paths' => [
                '#^[^?]*/_profiler(/|\?|$)#',
                '#^[^?]*/_fragment(/|\?|$)#',
            ],
            'filter' => [],
            'presets' => [
                'created' => [
                    'type' => 'success',
                    'message' => 'The resource was created',
                    'options' => [],
                ],
                'updated' => [
                    'type' => 'success',
                    'message' => 'The resource was updated',
                    'options' => [],
                ],
                'saved' => [
                    'type' => 'success',
                    'message' => 'The resource was saved',
                    'options' => [],
                ],
                'deleted' => [
                    'type' => 'success',
                    'message' => 'The resource was deleted',
                    'options' => [],
                ],
            ],
            'flash_bag' => [
                'success' => ['success'],
                'error' => ['error', 'danger'],
                'warning' => ['warning', 'alarm'],
                'info' => ['info', 'notice', 'alert'],
            ],
            'public_path' => '',
        ];

        $processedConfig = $this->processConfiguration($configs);

        $this->assertEquals($expectedConfig, $processedConfig);
    }

    public function testSecondFileChangesOnlyWhatItSays(): void
    {
        $first = [
            'default' => 'toastr',
            'main_script' => '/build/flasher.js',
            'public_path' => '/app',
            'inject_assets' => false,
            'styles' => ['/build/flasher.css'],
            'options' => ['timeout' => 1000, 'position' => 'top-left'],
            'filter' => ['limit' => 5],
            'excluded_paths' => ['#^/admin#'],
            'flash_bag' => ['success' => ['done']],
            'presets' => ['created' => ['type' => 'info', 'message' => 'Mine'], 'sent' => 'Sent'],
            'plugins' => ['toastr' => ['scripts' => ['/build/toastr.js'], 'options' => ['closeButton' => true]]],
            'themes' => ['amber' => ['styles' => ['/build/amber.css']], 'mine' => ['scripts' => '/build/mine.js']],
        ];

        $expected = $this->processConfiguration([$first]);
        $this->assertSame('Mine', $expected['presets']['created']['message']);
        $this->assertSame(['/build/amber.css'], $expected['themes']['amber']['styles']);
        $this->assertSame(['/build/toastr.js'], $expected['plugins']['toastr']['scripts']);
        $this->assertSame(['closeButton' => true], $expected['plugins']['toastr']['options']);
        $this->assertSame(['/vendor/flasher/themes/amber/amber.min.js'], $expected['themes']['amber']['scripts']);

        $this->assertEquals($expected, $this->processConfiguration([$first, []]));

        $config = $this->processConfiguration([$first, [
            'options' => ['timeout' => 2000],
            'presets' => ['archived' => ['message' => 'Archived']],
            'themes' => ['amber' => ['scripts' => []]],
            'styles' => ['/build/other.css'],
        ]]);

        $expected['options']['timeout'] = 2000;
        $expected['plugins']['flasher']['options']['timeout'] = 2000;
        $expected['presets']['archived'] = ['type' => 'info', 'message' => 'Archived', 'options' => []];
        $expected['themes']['amber']['scripts'] = [];
        // A list takes the place of the first one
        $expected['styles'] = ['/build/other.css'];
        $expected['plugins']['flasher']['styles'] = ['/build/other.css'];

        $this->assertEquals($expected, $config);
    }

    /**
     * The files of the theme and its options are at the root, or under "plugins.flasher": it is the same thing.
     *
     * @param list<array<string, mixed>> $files
     * @param array<string, mixed>       $expected
     */
    #[DataProvider('twoNamesProvider')]
    public function testLastFileWinsUnderEitherName(array $files, array $expected): void
    {
        /** @var array{plugins: array{flasher: array<string, mixed>}} $config */
        $config = $this->processConfiguration($files);
        $theme = $config['plugins']['flasher'];

        // The order of the options is not looked at, the one of the files is
        $this->assertEquals($expected, array_intersect_key($theme, $expected));
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>, array<string, mixed>}>
     */
    public static function twoNamesProvider(): iterable
    {
        $plugin = static fn (array $theme): array => ['plugins' => ['flasher' => $theme]];
        $default = '/vendor/flasher/flasher.min.css';

        yield 'nothing' => [[[]], ['styles' => [$default]]];
        yield 'an option, the root last' => [[$plugin(['options' => ['timeout' => 1000]]), ['options' => ['timeout' => 9000]]], ['options' => ['timeout' => 9000]]];
        yield 'an option, the plugin last' => [[['options' => ['timeout' => 9000]], $plugin(['options' => ['timeout' => 1000]])], ['options' => ['timeout' => 1000]]];
        yield 'an option, both in a file' => [[['options' => ['timeout' => 9000], ...$plugin(['options' => ['timeout' => 1000]])]], ['options' => ['timeout' => 1000]]];
        yield 'options without a name' => [[['options' => ['a', 'b']]], ['options' => ['a', 'b']]];
        yield 'two options' => [[$plugin(['options' => ['timeout' => 1000]]), ['options' => ['position' => 'top-left']]], ['options' => ['timeout' => 1000, 'position' => 'top-left']]];
        yield 'a script, the root last' => [[$plugin(['scripts' => ['/a.js']]), ['scripts' => ['/b.js']]], ['scripts' => ['/b.js']]];
        yield 'a script, the plugin last' => [[['scripts' => '/b.js'], $plugin(['scripts' => '/a.js'])], ['scripts' => ['/a.js']]];
        yield 'no script, the plugin last' => [[['scripts' => ['/b.js']], $plugin(['scripts' => []])], ['scripts' => []]];
        yield 'a script, both in a file' => [[['scripts' => ['/b.js'], ...$plugin(['scripts' => ['/a.js']])]], ['scripts' => ['/a.js', '/b.js']]];
        yield 'a script, the plugins as a list' => [[['scripts' => ['/b.js'], 'plugins' => [['name' => 'flasher', 'scripts' => ['/a.js']]]]], ['scripts' => ['/a.js', '/b.js']]];
        yield 'a script, then nothing' => [[$plugin(['scripts' => ['/a.js']]), []], ['scripts' => ['/a.js']]];
        yield 'a style, the root last' => [[$plugin(['styles' => ['/a.css']]), ['styles' => ['/b.css']]], ['styles' => ['/b.css']]];
        yield 'a style of the plugin' => [[$plugin(['styles' => ['/a.css']])], ['styles' => ['/a.css', $default]]];
        yield 'a style of the plugin, then nothing' => [[$plugin(['styles' => ['/a.css']]), []], ['styles' => ['/a.css', $default]]];
        yield 'no style' => [[['styles' => []], ['options' => ['timeout' => 1000]]], ['styles' => []]];
        yield 'an option of the plugin only' => [[$plugin(['options' => ['timeout' => 1000]])], ['styles' => [$default], 'options' => ['timeout' => 1000]]];
    }

    public function testPresetThatIsFalseHasNoMessage(): void
    {
        $presets = $this->processConfiguration([['presets' => ['created' => false]]])['presets'];

        $this->assertSame(['type' => 'info', 'message' => '', 'options' => []], $presets['created']);
    }

    public function testFilesOfAThemeThatAreFalseAreTakenAway(): void
    {
        $theme = $this->processConfiguration([['themes' => ['amber' => ['styles' => false, 'scripts' => false]]]])['themes']['amber'];

        $this->assertSame([], $theme['styles']);
        $this->assertSame([], $theme['scripts']);
    }

    public function testLegacyFlashBagIsRead(): void
    {
        $processedConfig = $this->processConfiguration([
            'flasher' => ['flash_bag' => ['enabled' => true, 'mapping' => ['error' => ['failure']]]],
        ]);

        $this->assertSame([
            'success' => ['success'],
            'error' => ['failure'],
            'warning' => ['warning', 'alarm'],
            'info' => ['info', 'notice', 'alert'],
        ], $processedConfig['flash_bag']);
    }

    /**
     * @param array<string, mixed>|null $config
     * @param array<string, mixed>      $expected
     */
    #[DataProvider('shortFormProvider')]
    public function testShortForms(?array $config, array $expected): void
    {
        $this->assertEquals($this->processConfiguration([$expected]), $this->processConfiguration([$config]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null, array<string, mixed>}>
     */
    public static function shortFormProvider(): iterable
    {
        yield 'nothing' => [null, []];
        yield 'one file' => [['scripts' => '/a.js', 'styles' => '/a.css'], ['scripts' => ['/a.js'], 'styles' => ['/a.css']]];
        yield 'files of a plugin' => [
            ['plugins' => ['noty' => ['scripts' => '/a.js', 'styles' => '/a.css']]],
            ['plugins' => ['noty' => ['scripts' => ['/a.js'], 'styles' => ['/a.css']]]],
        ];
        yield 'files of a theme' => [
            ['themes' => ['mine' => ['scripts' => '/a.js', 'styles' => '/a.css']]],
            ['themes' => ['mine' => ['scripts' => ['/a.js'], 'styles' => ['/a.css']]]],
        ];
        yield 'files of a theme left empty' => [['themes' => ['amazon' => ['styles' => null, 'scripts' => null]]], []];
        yield 'options of a default preset' => [
            ['presets' => ['created' => ['options' => ['timeout' => 3000]]]],
            ['presets' => ['created' => ['type' => 'success', 'message' => 'The resource was created', 'options' => ['timeout' => 3000]]]],
        ];
        yield 'file of a theme that is left empty' => [
            ['themes' => ['mine' => ['scripts' => [null, '/a.js', false], 'styles' => ['/a.css', false]]]],
            ['themes' => ['mine' => ['scripts' => ['/a.js'], 'styles' => ['/a.css']]]],
        ];
        // The name of an option without its "s" has no effect
        yield 'theme' => [['theme' => 'amber'], []];
        yield 'theme, as a map' => [['theme' => ['mine' => ['styles' => '/a.css']]], []];
        yield 'theme, false' => [['theme' => false], []];
        yield 'preset' => [['preset' => ['sent' => ['message' => 'Sent']]], []];
        yield 'plugin' => [['plugin' => 'toastr'], []];
        yield 'themes that are false' => [['themes' => false], []];
        yield 'theme that is false' => [['themes' => ['amazon' => false]], []];
        yield 'own theme that is false' => [['themes' => ['mine' => false]], ['themes' => ['mine' => null]]];
        yield 'plugins that are false' => [['plugins' => false], []];
        yield 'default plugin that is false' => [['plugins' => ['flasher' => false]], []];
        yield 'default plugin that is false, with an option' => [['plugins' => ['flasher' => false], 'options' => ['timeout' => 1000]], ['options' => ['timeout' => 1000]]];
        yield 'message of a preset' => [['presets' => ['sent' => 'Sent']], ['presets' => ['sent' => ['message' => 'Sent']]]];
        yield 'list of presets' => [
            ['presets' => [['name' => 'created', 'type' => 'info', 'message' => 'Mine']]],
            ['presets' => ['created' => ['type' => 'info', 'message' => 'Mine']]],
        ];
        yield 'default flash bag' => [['flash_bag' => true], []];
        yield 'flash bag left empty' => [['flash_bag' => null], []];
        yield 'public path left empty' => [['public_path' => null], []];
    }

    public function testPublicPathLeftEmptyIsAText(): void
    {
        $this->assertSame('', $this->processConfiguration([['public_path' => null]])['public_path']);
    }

    #[DataProvider('invalidFileProvider')]
    public function testFilesOfAThemeAreStrings(mixed $files): void
    {
        foreach (['scripts', 'styles'] as $key) {
            try {
                $this->processConfiguration([['themes' => ['mine' => [$key => $files]]]]);
                $this->fail("The $key are accepted.");
            } catch (InvalidConfigurationException $exception) {
                $this->assertStringContainsString("flasher.themes.mine.$key", $exception->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidFileProvider(): iterable
    {
        yield 'list in the list' => [[['/a.js']]];
        yield 'boolean' => [true];
        yield 'boolean in the list' => [['/a.js', true]];
        yield 'number in the list' => [['/a.js', 1]];
    }

    public function testListOfTheEnvironmentIsNotOneFile(): void
    {
        // The type of a variable is known when the container is compiled, and not the first time the theme is used
        $kernel = new FlasherKernel(configs: [['themes' => ['mine' => ['styles' => '%env(csv:THEME_STYLES)%']]]]);

        $this->expectException(InvalidTypeException::class);
        $this->expectExceptionMessage('flasher.themes.mine.styles.0');

        try {
            $kernel->boot();
        } finally {
            (new Filesystem())->remove(\dirname($kernel->getCacheDir()));
        }
    }

    public function testFileOfAThemeComesFromTheEnvironment(): void
    {
        $_ENV['THEME_STYLE'] = '/build/mine.css';
        $_ENV['THEME_SCRIPT'] = '/build/mine.js';

        $kernel = new FlasherKernel(configs: [['themes' => ['mine' => ['styles' => '%env(THEME_STYLE)%', 'scripts' => ['%env(THEME_SCRIPT)%']]]]]);
        $kernel->boot();

        try {
            $flasher = $kernel->getContainer()->get('flasher');
            $this->assertInstanceOf(FlasherInterface::class, $flasher);
            $flasher->use('theme.mine')->success('Saved');
            $response = $flasher->render('array');

            $this->assertIsArray($response);
            $this->assertSame(['/build/mine.css'], $response['styles']);
            $this->assertSame(['/build/mine.js'], $response['scripts']);
        } finally {
            unset($_ENV['THEME_STYLE'], $_ENV['THEME_SCRIPT']);
            $kernel->shutdown();

            // Symfony registers an exception handler when a debug kernel boots
            restore_exception_handler();
        }
    }

    /**
     * @param array<array-key, array<string, mixed>|null> $configs
     *
     * @return array<string, mixed>
     */
    private function processConfiguration(array $configs): array
    {
        $processor = new Processor();
        $configuration = new Configuration(new FlasherPlugin());

        return $processor->processConfiguration($configuration, $configs);
    }

    #[DataProvider('pathProvider')]
    public function testPagesOfTheProfilerAreExcluded(string $path, bool $isExcluded): void
    {
        /** @var array{excluded_paths: list<string>} $config */
        $config = $this->processConfiguration([]);

        $matches = array_filter($config['excluded_paths'], static fn (string $pattern): bool => 1 === preg_match($pattern, $path));

        $this->assertSame($isExcluded, [] !== $matches);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function pathProvider(): iterable
    {
        yield 'profiler' => ['/_profiler/abc', true];
        yield 'profiler with a query' => ['/_profiler?limit=1', true];
        yield 'profiler of a site in a folder' => ['/shop/_profiler/abc', true];
        yield 'profiler with the front controller' => ['/index.php/_profiler/abc', true];
        yield 'fragment' => ['/_fragment?_path=x', true];
        yield 'page that names it in its query' => ['/contact?from=/_profiler/abc', false];
        yield 'page whose name begins the same' => ['/_profilers', false];
        yield 'page' => ['/contact', false];
    }
}
