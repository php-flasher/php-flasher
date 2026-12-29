<?php

declare(strict_types=1);

namespace Flasher\Symfony\DependencyInjection;

use Flasher\Prime\Plugin\FlasherPlugin;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final readonly class Configuration implements ConfigurationInterface
{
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

        // Once the files are merged: in each of them, the defaults would replace what the previous ones say
        $rootNode
            ->validate()
                ->always(fn (array $config): array => $this->plugin->normalizeConfig($config))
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
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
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
                    ->useAttributeAsKey('name')
                    ->arrayPrototype()
                        ->children()
                            // An array node would be empty when it is not set, and the files of the theme would be lost
                            ->variableNode('styles')
                                ->info('CSS files for the theme')
                                ->beforeNormalization()->ifString()->then($this->toList(...))->end()
                                ->validate()->ifTrue($this->isNotAListOfFiles(...))->thenInvalid('Expected a list of files, got %s.')->end()
                            ->end()
                            ->variableNode('scripts')
                                ->info('JavaScript files for the theme')
                                ->beforeNormalization()->ifString()->then($this->toList(...))->end()
                                ->validate()->ifTrue($this->isNotAListOfFiles(...))->thenInvalid('Expected a list of files, got %s.')->end()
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
     * @return array<array-key, mixed>
     */
    private function toList(mixed $files): array
    {
        return (array) $files;
    }

    private function isNotAListOfFiles(mixed $files): bool
    {
        return null !== $files && (!\is_array($files) || array_filter($files, is_string(...)) !== $files);
    }
}
