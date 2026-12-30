<?php

declare(strict_types=1);

namespace Flasher\Tests\Symfony\DependencyInjection;

use Flasher\Prime\EventDispatcher\EventListener\EnvelopeRemovalListener;
use Flasher\Prime\Plugin\FlasherPlugin;
use Flasher\Symfony\DependencyInjection\FlasherExtension;
use Flasher\Symfony\EventListener\WorkerListener;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class FlasherExtensionTest extends MockeryTestCase
{
    private ContainerBuilder $container;

    private FlasherExtension $extension;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = new ContainerBuilder();
        $this->extension = new FlasherExtension(new FlasherPlugin());

        $this->container->setParameter('kernel.environment', 'test');
        $this->container->setParameter('kernel.build_dir', __DIR__.'/../Fixtures/project/build');
        $this->container->setParameter('kernel.project_dir', __DIR__.'/../Fixtures/project');
    }

    public function testConfigurationIsLoadedAndParametersAreSet(): void
    {
        $config = [
            'default' => 'flasher',
            'main_script' => 'assets/flasher.js',
            'inject_assets' => true,
        ];

        $this->extension->load([$config], $this->container);

        $this->assertSame('flasher', $this->container->getParameter('flasher.default'));
        $this->assertTrue($this->container->getParameter('flasher.inject_assets'));
    }

    public function testServiceDefinitionsAreRegistered(): void
    {
        $config = [
            'default' => 'flasher',
            'main_script' => 'assets/flasher.js',
            'inject_assets' => true,
        ];

        $this->extension->load([$config], $this->container);
        $this->extension->process($this->container);

        // Assert core services are registered
        $this->assertTrue($this->container->has('flasher'));
        $this->assertTrue($this->container->has('flasher.asset_manager'));
        $this->assertTrue($this->container->has('flasher.event_dispatcher'));
    }

    public function testAutoConfigurationAppliesTagsCorrectly(): void
    {
        $config = [
            'inject_assets' => true,
        ];

        $this->extension->load([$config], $this->container);
        $this->extension->process($this->container);

        $this->container->register('dummy.event_listener', EnvelopeRemovalListener::class)->setAutoconfigured(true);
        $this->container->register('dummy.other', \stdClass::class)->setAutoconfigured(true);

        (new ResolveInstanceofConditionalsPass())->process($this->container);

        $this->assertTrue($this->container->getDefinition('dummy.event_listener')->hasTag('flasher.event_listener'));
        $this->assertFalse($this->container->getDefinition('dummy.other')->hasTag('flasher.event_listener'));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('flashBagProvider')]
    public function testFlashBagIsReadWhenAskedAndWithASession(array $config, bool $session, bool $expected): void
    {
        if ($session) {
            $this->container->register('session.factory', \stdClass::class);
        }

        $this->extension->load([$config], $this->container);
        $this->extension->process($this->container);

        $this->assertSame($expected, $this->container->has('flasher.session_listener'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, bool}>
     */
    public static function flashBagProvider(): iterable
    {
        yield 'by default' => [[], true, true];
        yield 'turned off' => [['flash_bag' => false], true, false];
        yield 'no session' => [[], false, false];
    }

    public function testWorkerListenerKeepsItsName(): void
    {
        $this->extension->load([[]], $this->container);

        $definition = $this->container->getDefinition('flasher.worker_listener');
        $this->assertSame(WorkerListener::class, $definition->getClass());
        $this->assertTrue($definition->isDeprecated());
        // The services it empties have the tag themselves
        $this->assertFalse($definition->hasTag('kernel.reset'));
    }

    #[TestWith([['enabled' => true], true])]
    #[TestWith([['enabled' => false], false])]
    public function testLegacyFlashBagKeepsOrRemovesTheSessionListener(mixed $flashBag, bool $expected): void
    {
        $this->container->register('session.factory', \stdClass::class);

        $this->extension->load([['flash_bag' => $flashBag]], $this->container);
        $this->extension->process($this->container);

        $this->assertSame($expected, $this->container->has('flasher.session_listener'));
    }

    public function testPluginNameAliasIsSetCorrectly(): void
    {
        $alias = $this->extension->getAlias();
        $this->assertSame('flasher', $alias);
    }

    public function testPublicPathDefaultsToEmptyStringWhenNotConfigured(): void
    {
        $this->extension->load([[]], $this->container);

        $this->assertTrue($this->container->hasParameter('flasher.public_path'));
        $this->assertSame('', $this->container->getParameter('flasher.public_path'));
    }

    public function testPublicPathParameterReflectsUserConfiguration(): void
    {
        $this->extension->load([['public_path' => '/Symfony']], $this->container);

        $this->assertSame('/Symfony', $this->container->getParameter('flasher.public_path'));
    }

    public function testAssetManagerServiceReceivesPublicPathArgument(): void
    {
        $this->extension->load([['public_path' => '/Symfony']], $this->container);

        $definition = $this->container->getDefinition('flasher.asset_manager');
        $args = $definition->getArguments();

        // Third positional argument is the public_path parameter reference.
        $this->assertCount(3, $args);
        $this->assertSame('%flasher.public_path%', (string) $args[2]);
    }
}
