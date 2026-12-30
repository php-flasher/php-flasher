<?php

declare(strict_types=1);

namespace Flasher\Tests\Symfony\Fixtures;

use Flasher\Prime\Container\FlasherContainer;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;

final class FlasherKernel extends Kernel
{
    /** The folder of this kernel: another run may share the temporary one */
    private readonly string $folder;

    /**
     * @param array<array-key, array<string, mixed>> $configs    what each configuration file of the application says of PHPFlasher
     * @param bool                                   $components whether the application has the components of Symfony UX
     * @param bool                                   $hasSession whether the application has sessions
     */
    public function __construct(string $environment = 'test', bool $debug = true, private readonly array $configs = [], private readonly bool $components = false, private readonly bool $hasSession = true)
    {
        $this->folder = sys_get_temp_dir().'/flasher'.bin2hex(random_bytes(8));

        parent::__construct($environment, $debug);
    }

    public function shutdown(): void
    {
        $isBooted = $this->booted;

        parent::shutdown();

        if ($isBooted) {
            (new Filesystem())->remove($this->folder);
            // The first container given stays: the next test would read the files of this kernel
            FlasherContainer::reset();
        }
    }

    public function registerBundles(): iterable
    {
        return [
            new \Symfony\Bundle\FrameworkBundle\FrameworkBundle(),
            new \Symfony\Bundle\TwigBundle\TwigBundle(),
            ...($this->components ? [new \Symfony\UX\TwigComponent\TwigComponentBundle()] : []),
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
                'enabled' => $this->hasSession,
                'handler_id' => null,
                'storage_factory_id' => 'session.storage.factory.mock_file',
            ],
        ]);

        $container->loadFromExtension('twig', [
            'debug' => true,
            'strict_variables' => true,
        ]);

        if ($this->components) {
            $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components', 'defaults' => []]);
        }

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
        return $this->folder.'/cache';
    }

    public function getLogDir(): string
    {
        return $this->folder.'/logs';
    }

    /**
     * Two kernels that have the same configuration would share the first class, that reads its files in a removed folder.
     */
    protected function getContainerClass(): string
    {
        return parent::getContainerClass().'_'.basename($this->folder);
    }
}
