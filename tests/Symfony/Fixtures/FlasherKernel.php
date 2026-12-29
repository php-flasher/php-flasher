<?php

declare(strict_types=1);

namespace Flasher\Tests\Symfony\Fixtures;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

final class FlasherKernel extends Kernel
{
    /**
     * @var array<array-key, array<string, mixed>>
     */
    private readonly array $configs;

    /**
     * @param array<string, mixed> ...$configs what each configuration file of the application says of PHPFlasher
     */
    public function __construct(array ...$configs)
    {
        $this->configs = $configs;

        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        return [
            new \Symfony\Bundle\FrameworkBundle\FrameworkBundle(),
            new \Symfony\Bundle\TwigBundle\TwigBundle(),
            new \Flasher\Symfony\FlasherSymfonyBundle(),
            new \Flasher\Noty\Symfony\FlasherNotySymfonyBundle(),
            new \Flasher\Notyf\Symfony\FlasherNotyfSymfonyBundle(),
            new \Flasher\SweetAlert\Symfony\FlasherSweetAlertSymfonyBundle(),
            new \Flasher\Toastr\Symfony\FlasherToastrSymfonyBundle(),
        ];
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $container->register('kernel', static::class)
                ->setPublic(true);

            $this->configureContainer($container);
            $container->addObjectResource($this);
        });
    }

    public function configureContainer(ContainerBuilder $container): void
    {
        $container->loadFromExtension('framework', [
            'secret' => 'foo',
            'test' => true,
            'session' => [
                'handler_id' => null,
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
        ]);

        $container->loadFromExtension('twig', [
            'debug' => true,
            'strict_variables' => true,
        ]);

        foreach ($this->configs as $config) {
            $container->loadFromExtension('flasher', $config);
        }
    }

    public function getProjectDir(): string
    {
        return __DIR__.'/project';
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/cache'.spl_object_hash($this).md5(serialize($this->configs));
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/logs'.spl_object_hash($this);
    }
}
