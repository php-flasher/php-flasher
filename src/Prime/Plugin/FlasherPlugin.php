<?php

declare(strict_types=1);

namespace Flasher\Prime\Plugin;

use Flasher\Prime\Factory\NotificationFactory;
use Flasher\Prime\FlasherInterface;
use Flasher\Prime\Notification\Type;

/**
 * @phpstan-type ConfigType array{
 *     default: string,
 *     main_script: string,
 *     public_path: string,
 *     translate: bool,
 *     inject_assets: bool,
 *     excluded_paths: list<non-empty-string>,
 *     scripts: string[],
 *     styles: string[],
 *     options: array<string, mixed>,
 *     filter: array<string, mixed>,
 *     flash_bag: false|array<string, string[]>,
 *     presets: array<string, array{
 *         type: string,
 *         title: string,
 *         message: string,
 *         options: array<string, mixed>,
 *     }>,
 *     plugins: array<string, array{
 *         scripts?: string[],
 *         styles?: string[],
 *         options?: array<string, mixed>,
 *     }>,
 * }
 */
final class FlasherPlugin extends Plugin
{
    public function getAlias(): string
    {
        return 'flasher';
    }

    public function getName(): string
    {
        return 'flasher';
    }

    public function getServiceId(): string
    {
        return 'flasher';
    }

    public function getFactory(): string
    {
        return NotificationFactory::class;
    }

    public function getServiceAliases(): string
    {
        return FlasherInterface::class;
    }

    public function getDefault(): string
    {
        return 'flasher';
    }

    public function getRootScript(): string
    {
        return '/vendor/flasher/flasher.min.js';
    }

    /**
     * @return string[]
     */
    public function getScripts(): array
    {
        return [];
    }

    public function getStyles(): string
    {
        return '/vendor/flasher/flasher.min.css';
    }

    public function normalizeConfig(array $config = []): array
    {
        $config = parent::normalizeConfig($config);

        $config = $this->normalizePlugins($config);
        $config = $this->normalizeThemes($config);
        $config = $this->normalizePresets($config);
        $config = $this->addDefaultConfig($config);
        $config = $this->normalizeFlashBag($config);
        $config = $this->setPresetsDefaults($config);

        return $config;
    }

    /**
     * @param array{
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     plugins?: array<string, array{
     *         scripts?: string[],
     *         styles?: string[],
     *         options?: array<string, mixed>,
     *     }>,
     * } $config
     *
     * @return array{
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     plugins: array<string, mixed>,
     * }
     */
    private function normalizePlugins(array $config): array
    {
        if (!isset($config['plugins']['flasher'])) {
            $config['plugins']['flasher'] = [
                'scripts' => [],
                'styles' => [],
                'options' => [],
            ];
        }

        if (!empty($config['scripts'])) {
            $config['plugins']['flasher']['scripts'] = array_merge(
                $config['plugins']['flasher']['scripts'] ?? [],
                $config['scripts']
            );
        }

        if (!empty($config['styles'])) {
            $config['plugins']['flasher']['styles'] = array_merge(
                $config['plugins']['flasher']['styles'] ?? [],
                $config['styles']
            );
        }

        if (!empty($config['options'])) {
            $config['plugins']['flasher']['options'] = array_merge(
                $config['options'],
                $config['plugins']['flasher']['options'] ?? []
            );
        }

        foreach ($config['plugins'] as $name => $options) {
            if (isset($options['scripts'])) {
                $config['plugins'][$name]['scripts'] = (array) $options['scripts'];
            }

            if (isset($options['styles'])) {
                $config['plugins'][$name]['styles'] = (array) $options['styles'];
            }
        }

        return $config;
    }

    /**
     * @param array{
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     plugins: array<string, mixed>,
     *     themes?: array<string, array{
     *         scripts?: string[],
     *         styles?: string[],
     *         options?: array<string, mixed>,
     *     }>,
     * } $config
     *
     * @return array{
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     plugins: array<string, mixed>,
     *     themes: array<string, mixed>,
     * }
     */
    private function normalizeThemes(array $config): array
    {
        // Define default themes with their assets
        $defaultThemes = $this->getDefaultThemes();

        // Initialize themes config if not set
        if (!isset($config['themes'])) {
            $config['themes'] = [];
        }

        // Merge default themes with user-defined themes, prioritizing user configs
        foreach ($defaultThemes as $themeName => $themeConfig) {
            if (!isset($config['themes'][$themeName])) {
                $config['themes'][$themeName] = $themeConfig;
            } else {
                // Make sure all required theme properties exist
                if (!isset($config['themes'][$themeName]['scripts'])) {
                    $config['themes'][$themeName]['scripts'] = $themeConfig['scripts'];
                }
                if (!isset($config['themes'][$themeName]['styles'])) {
                    $config['themes'][$themeName]['styles'] = $themeConfig['styles'];
                }
                if (!isset($config['themes'][$themeName]['options'])) {
                    $config['themes'][$themeName]['options'] = $themeConfig['options'];
                }
            }
        }

        // Normalize theme configs
        foreach ($config['themes'] as $name => $options) {
            if (isset($options['scripts'])) {
                $config['themes'][$name]['scripts'] = (array) $options['scripts'];
            }
            if (isset($options['styles'])) {
                $config['themes'][$name]['styles'] = (array) $options['styles'];
            }
            if (!isset($options['options'])) {
                $config['themes'][$name]['options'] = [];
            }
        }

        return $config;
    }

    /**
     * @param array{
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     presets?: array<string, false|string|array<string, mixed>>,
     *     plugins: array<string, mixed>,
     * } $config
     *
     * @return array{
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     presets?: array<string, array<string, mixed>>,
     *     plugins: array<string, mixed>,
     * }
     */
    private function normalizePresets(array $config): array
    {
        foreach ($config['presets'] ?? [] as $name => $options) {
            if (\is_string($options)) {
                $options = ['message' => $options];
            }

            // Turned off: it keeps its name, and has no message
            if (false === $options) {
                $options = ['type' => Type::INFO, 'message' => ''];
            }

            $config['presets'][$name] = $options;
        }

        return $config; // @phpstan-ignore-line
    }

    /**
     * @param array{
     *     default?: string|null,
     *     main_script?: string|null,
     *     public_path?: string,
     *     translate?: bool,
     *     inject_assets?: bool,
     *     excluded_paths?: list<non-empty-string>,
     *     filter?: array<string, mixed>,
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     presets?: array<string, array<string, mixed>>,
     *     plugins: array<string, mixed>,
     * } $config
     *
     * @return array{
     *     default: string|null,
     *     main_script: string|null,
     *     public_path: string,
     *     translate: bool,
     *     inject_assets: bool,
     *     excluded_paths?: list<non-empty-string>,
     *     filter: array<string, mixed>,
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     presets: array<string, array<string, mixed>>,
     *     plugins: array<string, mixed>,
     * }
     */
    private function addDefaultConfig(array $config): array
    {
        $defaultPresets = [
            'created' => ['type' => Type::SUCCESS, 'message' => 'The resource was created'],
            'updated' => ['type' => Type::SUCCESS, 'message' => 'The resource was updated'],
            'saved' => ['type' => Type::SUCCESS, 'message' => 'The resource was saved'],
            'deleted' => ['type' => Type::SUCCESS, 'message' => 'The resource was deleted'],
        ];

        $config['default'] = \array_key_exists('default', $config) ? $config['default'] : $this->getDefault();
        $config['main_script'] = \array_key_exists('main_script', $config) ? $config['main_script'] : $this->getRootScript();
        $config['public_path'] = \array_key_exists('public_path', $config) ? $config['public_path'] : '';
        $config['translate'] = \array_key_exists('translate', $config) ? $config['translate'] : true;
        $config['inject_assets'] = \array_key_exists('inject_assets', $config) ? $config['inject_assets'] : true;
        $config['filter'] = \array_key_exists('filter', $config) ? $config['filter'] : [];

        foreach ($defaultPresets as $name => $preset) {
            $config['presets'][$name] = ($config['presets'][$name] ?? []) + $preset;
        }

        return $config;
    }

    /**
     * @param array{
     *     default: string|null,
     *     main_script: string|null,
     *     public_path: string,
     *     translate: bool,
     *     inject_assets: bool,
     *     excluded_paths?: list<non-empty-string>,
     *     filter: array<string, mixed>,
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>,
     *     presets: array<string, array<string, mixed>>,
     *     plugins: array<string, mixed>,
     *     flash_bag?: bool|array<string, string[]>,
     * } $config
     *
     * @return array{
     *      default: string|null,
     *      main_script: string|null,
     *      public_path: string,
     *      translate: bool,
     *      inject_assets: bool,
     *      excluded_paths?: list<non-empty-string>,
     *      filter: array<string, mixed>,
     *      scripts: string[],
     *      styles: string[],
     *      options: array<string, mixed>,
     *      presets: array<string, array<string, mixed>>,
     *      plugins: array<string, mixed>,
     *      flash_bag: false|array<string, string[]>,
     * }
     */
    private function normalizeFlashBag(array $config): array
    {
        $mapping = [
            'success' => ['success'],
            'error' => ['error', 'danger'],
            'warning' => ['warning', 'alarm'],
            'info' => ['info', 'notice', 'alert'],
        ];

        if (!isset($config['flash_bag']) || true === $config['flash_bag']) {
            $config['flash_bag'] = $mapping;
        }

        if (\is_array($config['flash_bag'])) {
            $config['flash_bag'] = $this->unwrapLegacyFlashBag($config['flash_bag']);
        }

        if (false === $config['flash_bag']) {
            return $config;
        }

        $config['flash_bag'] = array_merge($mapping, $config['flash_bag']);

        return $config;
    }

    /**
     * Before v2.0, the types were under "mapping", beside "enabled". Either key may be there without the other.
     *
     * @param array<array-key, mixed> $flashBag
     *
     * @return false|array<string, string[]>
     */
    private function unwrapLegacyFlashBag(array $flashBag): false|array
    {
        // An array holds the aliases of a type that is named "enabled"
        if (!\is_array($flashBag['enabled'] ?? null)) {
            if (!($flashBag['enabled'] ?? true)) {
                return false;
            }

            unset($flashBag['enabled']);
        }

        // A list holds the aliases of a type that is named "mapping"
        $mapping = $flashBag['mapping'] ?? [];
        if (!\is_array($mapping) || [] === $mapping || !array_is_list($mapping)) {
            unset($flashBag['mapping']);
            $flashBag = array_merge($flashBag, \is_array($mapping) ? $mapping : []);
        }

        return $this->flashBagAliasMap($flashBag);
    }

    /**
     * @param array<array-key, mixed> $flashBag
     *
     * @return array<string, string[]>
     */
    private function flashBagAliasMap(array $flashBag): array
    {
        $mapping = [];

        foreach ($flashBag as $type => $aliases) {
            if (\is_string($type)) {
                $mapping[$type] = array_values(array_filter((array) $aliases, is_string(...)));
            }
        }

        return $mapping;
    }

    /**
     * @param array{
     *      default: string|null,
     *      main_script: string|null,
     *      public_path: string,
     *      translate: bool,
     *      inject_assets: bool,
     *      excluded_paths?: list<non-empty-string>,
     *      filter: array<string, mixed>,
     *      scripts: string[],
     *      styles: string[],
     *      options: array<string, mixed>,
     *      presets: array<string, array<string, mixed>>,
     *      plugins: array<string, mixed>,
     *      flash_bag: false|array<string, string[]>,
     * } $config
     *
     * @return array{
     *      default: string|null,
     *      main_script: string|null,
     *      public_path: string,
     *      translate: bool,
     *      inject_assets: bool,
     *      excluded_paths?: list<non-empty-string>,
     *      filter: array<string, mixed>,
     *      scripts: string[],
     *      styles: string[],
     *      options: array<string, mixed>,
     *      presets: array<string, array<string, mixed>>,
     *      plugins: array<string, mixed>,
     *      flash_bag: false|array<string, string[]>,
     * }
     */
    private function setPresetsDefaults(array $config): array
    {
        foreach ($config['presets'] as $name => $options) {
            $config['presets'][$name]['type'] ??= Type::INFO;
            $config['presets'][$name]['options'] ??= [];
        }

        return $config;
    }

    private const DEFAULT_THEME_NAMES = [
        'amazon',
        'amber',
        'jade',
        'crystal',
        'emerald',
        'sapphire',
        'ruby',
        'onyx',
        'neon',
        'aurora',
        'minimal',
        'material',
        'google',
        'ios',
        'slack',
        'facebook',
    ];

    /**
     * @return array<string, array{
     *     scripts: string[],
     *     styles: string[],
     *     options: array<string, mixed>
     * }>
     */
    private function getDefaultThemes(): array
    {
        $themes = [];

        foreach (self::DEFAULT_THEME_NAMES as $name) {
            $themes[$name] = [
                'scripts' => ["/vendor/flasher/themes/{$name}/{$name}.min.js"],
                'styles' => [
                    '/vendor/flasher/flasher.min.css',
                    "/vendor/flasher/themes/{$name}/{$name}.min.css",
                ],
                'options' => [],
            ];
        }

        return $themes;
    }
}
