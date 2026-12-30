<?php

declare(strict_types=1);

namespace Flasher\Symfony\DependencyInjection;

use Flasher\Prime\Notification\Type;
use Flasher\Prime\Plugin\FlasherPlugin;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final readonly class Configuration implements ConfigurationInterface
{
    /**
     * A list has a default value, that must not be the one of an empty list.
     */
    private const NOT_SET = [null];

    public function __construct(private FlasherPlugin $plugin)
    {
    }

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder($this->plugin->getName());
        $rootNode = $treeBuilder->getRootNode();

        $this->addGeneralSection($rootNode);
        $this->addFlashBagSection($rootNode);
        $this->addPresetsSection($rootNode);
        $this->addPluginsSection($rootNode);
        $this->addThemesSection($rootNode);

        $rootNode
            ->beforeNormalization()
                ->ifArray()
                ->then($this->normalizeFile(...))
            ->end()
            // Once the files are merged: in each of them, the defaults would replace what the previous ones say
            ->validate()
                ->always($this->addDefaults(...))
            ->end();

        return $treeBuilder;
    }

    private function addGeneralSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->scalarNode('default')
                    ->info('Default notification library (e.g., "flasher", "toastr", "noty", "notyf", "sweetalert")')
                    ->cannotBeEmpty()
                    ->defaultValue($this->plugin->getDefault())
                ->end()
                ->scalarNode('main_script')
                    ->info('Path to the main PHPFlasher JavaScript file')
                    ->defaultValue($this->plugin->getRootScript())
                ->end()
                ->scalarNode('public_path')
                    ->info('Prefix prepended to every flasher asset URL. Useful when the app is served from a subdirectory (e.g. "/Symfony") or a separate asset host (e.g. "https://cdn.example.com"). Defaults to "".')
                    ->defaultValue('')
                    ->treatNullLike('')
                ->end()
                ->booleanNode('inject_assets')
                    ->info('Automatically inject assets into HTML pages')
                    ->defaultTrue()
                ->end()
                ->booleanNode('translate')
                    ->info('Has no effect: messages are translated when a translation exists')
                    ->defaultTrue()
                ->end()
                ->arrayNode('excluded_paths')
                    ->info('Regular expressions of the paths where no asset is injected')
                    ->defaultValue([
                        '#^[^?]*/_profiler(/|\?|$)#',
                        '#^[^?]*/_fragment(/|\?|$)#',
                    ])
                    ->scalarPrototype()->end()
                ->end()
                ->arrayNode('filter')
                    ->info('Criteria to filter notifications')
                    ->variablePrototype()->end()
                ->end()
                ->arrayNode('scripts')
                    ->info('Additional JavaScript files')
                    ->beforeNormalization()->always($this->toList(...))->end()
                    ->performNoDeepMerging()
                    ->defaultValue($this->plugin->getScripts())
                    ->scalarPrototype()->end()
                ->end()
                ->arrayNode('styles')
                    ->info('CSS files to style notifications')
                    ->beforeNormalization()->always($this->toList(...))->end()
                    ->performNoDeepMerging()
                    ->defaultValue((array) $this->plugin->getStyles())
                    ->scalarPrototype()->end()
                ->end()
                ->arrayNode('options')
                    ->info('Options of the default theme, the ones of a library go in "plugins"')
                    ->variablePrototype()->end()
                ->end()
            ->end();
    }

    private function addFlashBagSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->children()
                ->variableNode('flash_bag')
                    ->info('Map Symfony flash messages to notification types')
                    ->defaultTrue()
                ->end()
            ->end();
    }

    private function addPresetsSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->fixXmlConfig('preset')
            ->children()
                ->arrayNode('presets')
                    ->info('Notification presets (optional)')
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->beforeNormalization()
                            ->ifString()
                            ->then(static fn (string $message): array => ['message' => $message])
                        ->end()
                        ->beforeNormalization()
                            ->ifTrue(static fn (mixed $preset): bool => false === $preset)
                            ->then(static fn (): array => ['type' => Type::INFO, 'message' => ''])
                        ->end()
                        ->children()
                            ->scalarNode('type')
                                ->info('Notification type (e.g., "success", "error")')
                            ->end()
                            ->scalarNode('title')
                                ->info('Default title')
                            ->end()
                            ->scalarNode('message')
                                ->info('Default message')
                            ->end()
                            ->arrayNode('options')
                                ->info('Additional options')
                                ->variablePrototype()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    private function addPluginsSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->fixXmlConfig('plugin')
            ->children()
                ->arrayNode('plugins')
                    ->info('Additional plugins')
                    ->treatFalseLike([])
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->treatFalseLike([])
                        ->children()
                            ->scalarNode('view')
                                ->info('Custom twig view template')
                            ->end()
                            ->arrayNode('styles')
                                ->info('CSS files for the plugin')
                                ->beforeNormalization()->always($this->toList(...))->end()
                                ->performNoDeepMerging()
                                ->scalarPrototype()->end()
                            ->end()
                            ->arrayNode('scripts')
                                ->info('JavaScript files for the plugin')
                                ->beforeNormalization()->always($this->toList(...))->end()
                                ->performNoDeepMerging()
                                ->scalarPrototype()->end()
                            ->end()
                            ->arrayNode('options')
                                ->info('Plugin-specific options')
                                ->variablePrototype()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    private function addThemesSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode
            ->fixXmlConfig('theme')
            ->children()
                ->arrayNode('themes')
                    ->info('Additional themes')
                    ->treatFalseLike([])
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->treatFalseLike([])
                        ->validate()
                            // An empty list takes the files of the theme away, a list that is not set leaves them
                            ->always(static fn (array $theme): array => array_filter($theme, static fn (mixed $value): bool => self::NOT_SET !== $value))
                        ->end()
                        ->children()
                            ->arrayNode('styles')
                                ->info('CSS files for the theme, its own ones when nothing is said')
                                ->beforeNormalization()->always($this->toFilesOfATheme(...))->end()
                                ->validate()->ifTrue($this->isNotAListOfFiles(...))->thenInvalid('Expected a list of files, got %s.')->end()
                                ->performNoDeepMerging()
                                ->defaultValue(self::NOT_SET)
                                ->scalarPrototype()->end()
                            ->end()
                            ->arrayNode('scripts')
                                ->info('JavaScript files for the theme, its own ones when nothing is said')
                                ->beforeNormalization()->always($this->toFilesOfATheme(...))->end()
                                ->validate()->ifTrue($this->isNotAListOfFiles(...))->thenInvalid('Expected a list of files, got %s.')->end()
                                ->performNoDeepMerging()
                                ->defaultValue(self::NOT_SET)
                                ->scalarPrototype()->end()
                            ->end()
                            ->arrayNode('options')
                                ->info('Theme-specific options')
                                ->variablePrototype()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * The files and the options at the root are the ones of the default plugin. They are joined in each file, for the last
     * one to win whatever the name it uses.
     *
     * @param array<array-key, mixed> $config
     *
     * @return array<array-key, mixed>
     */
    private function normalizeFile(array $config): array
    {
        // Without its "s", a name has no effect: it is not read as an element of XML
        unset($config['plugin'], $config['theme'], $config['preset']);

        $plugins = \is_array($config['plugins'] ?? null) ? $config['plugins'] : [];

        $plugin = $plugins['flasher'] ?? [];
        foreach ($plugins as $item) {
            if (\is_array($item) && 'flasher' === ($item['name'] ?? null)) {
                $plugin = $item;
            }
        }

        if (!\is_array($plugin)) {
            return $config;
        }

        foreach (['scripts' => $this->plugin->getScripts(), 'styles' => $this->plugin->getStyles()] as $key => $default) {
            if (isset($plugin[$key])) {
                $files = \array_key_exists($key, $config) ? $config[$key] : $default;
                $config[$key] = array_merge($this->toList($plugin[$key]), $this->toList($files));
            }
        }

        if (\is_array($plugin['options'] ?? null) && \is_array($config['options'] ?? [])) {
            $config['options'] = array_merge($config['options'] ?? [], $plugin['options']);
        }

        return $config;
    }

    /**
     * @param array{
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     plugins: array<string, array<string, mixed>>,
     * } $config
     *
     * @return array<string, mixed>
     */
    private function addDefaults(array $config): array
    {
        // The root holds them all, once each file is read
        if (isset($config['plugins']['flasher'])) {
            $config['plugins']['flasher'] = ['scripts' => [], 'styles' => [], 'options' => []] + $config['plugins']['flasher'];
        }

        return $this->plugin->normalizeConfig($config);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function toFilesOfATheme(mixed $files): array
    {
        if (null === $files || self::NOT_SET === $files) {
            return self::NOT_SET;
        }

        // An item left empty is no file
        return array_values(array_filter($this->toList($files), static fn (mixed $file): bool => null !== $file && false !== $file));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function toList(mixed $files): array
    {
        return (array) $files;
    }

    /**
     * @param array<array-key, mixed> $files
     */
    private function isNotAListOfFiles(array $files): bool
    {
        return self::NOT_SET !== $files && array_filter($files, is_string(...)) !== $files;
    }
}
