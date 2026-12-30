<?php

declare(strict_types=1);

namespace Flasher\Prime\Plugin;

abstract class Plugin implements PluginInterface
{
    public function getName(): string
    {
        return 'flasher_'.$this->getAlias();
    }

    public function getServiceId(): string
    {
        return 'flasher.'.$this->getAlias();
    }

    public function getServiceAliases(): string|array
    {
        return [];
    }

    public function getScripts(): string|array
    {
        return [];
    }

    public function getStyles(): string|array
    {
        return [];
    }

    public function getOptions(): array
    {
        return [];
    }

    public function getAssetsDir(): string
    {
        $resourcesDir = $this->getResourcesDir();
        $assetsDir = rtrim($resourcesDir, '/').'/public/';

        return realpath($assetsDir) ?: '';
    }

    public function getResourcesDir(): string
    {
        $reflection = new \ReflectionClass($this);
        $pluginDir = pathinfo($reflection->getFileName() ?: '', \PATHINFO_DIRNAME);
        $resourcesDir = is_dir($pluginDir.'/Resources/')
            ? $pluginDir.'/Resources/'
            : $pluginDir.'/../Resources/';

        return realpath($resourcesDir) ?: '';
    }

    public function normalizeConfig(array $config): array
    {
        $config = [
            'scripts' => $this->getScripts(),
            'styles' => $this->getStyles(),
            'options' => $this->getOptions(),
            ...$config,
        ];

        $config['styles'] = $this->toList($config['styles']);
        $config['scripts'] = $this->toList($config['scripts']);

        return $config;
    }

    /**
     * The first version had a list of files for "cdn" and another one for "local".
     *
     * @return string[]
     */
    private function toList(mixed $files): array
    {
        /** @var string[] $list */
        $list = (array) $files;

        if ([] === array_filter((array) $files, is_array(...))) {
            return $list;
        }

        /** @var string[] $list */
        $list = array_merge(...array_map(static fn (mixed $file): array => array_values((array) $file), array_values((array) $files)));

        return $list;
    }
}
