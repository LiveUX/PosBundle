<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\DependencyInjection;

use LiveUX\PosBundle\Gateway\Intermediary\IyzicoGatewayAdapter;
use LiveUX\PosBundle\Gateway\Intermediary\ParamPosGatewayAdapter;
use LiveUX\PosBundle\Gateway\Intermediary\PayTrGatewayAdapter;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosGatewayAdapter;
use LiveUX\PosBundle\Gateway\MockPosGatewayAdapter;
use LiveUX\PosBundle\PosBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

final class PosBundleCompilationTest extends TestCase
{
    public function testDefaultConfigurationRegistersOnlyDirectBankAdapter(): void
    {
        $container = $this->buildContainer(['enable_mock_adapter' => false]);

        self::assertTrue($container->hasDefinition(MewsPosGatewayAdapter::class));
        self::assertFalse($container->hasDefinition(PayTrGatewayAdapter::class));
        self::assertFalse($container->hasDefinition(IyzicoGatewayAdapter::class));
        self::assertFalse($container->hasDefinition(ParamPosGatewayAdapter::class));
        self::assertFalse($container->hasDefinition(MockPosGatewayAdapter::class));
    }

    public function testIntermediariesAndMockCanBeEnabledViaSingleConfigOption(): void
    {
        $container = $this->buildContainer([
            'intermediaries' => ['enabled' => true],
            'enable_mock_adapter' => true,
        ]);

        self::assertTrue($container->hasDefinition(MewsPosGatewayAdapter::class));
        self::assertTrue($container->hasDefinition(PayTrGatewayAdapter::class));
        self::assertTrue($container->hasDefinition(IyzicoGatewayAdapter::class));
        self::assertTrue($container->hasDefinition(ParamPosGatewayAdapter::class));
        self::assertTrue($container->hasDefinition(MockPosGatewayAdapter::class));
    }

    public function testPrependDoctrineOmitsDeprecatedMappingAlias(): void
    {
        $bundle = new PosBundle();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $container = new ContainerBuilder(new ParameterBag([
            'kernel.debug' => false,
            'kernel.environment' => 'test',
            'kernel.build_dir' => sys_get_temp_dir(),
            'kernel.cache_dir' => sys_get_temp_dir(),
            'kernel.secret' => 'symfony-test-secret-anahtari-2026',
            'kernel.project_dir' => \dirname(__DIR__, 2),
            'kernel.bundles' => ['PosBundle' => PosBundle::class],
        ]));
        $container->registerExtension($this->dummyExtension('doctrine'));
        $container->registerExtension($extension);

        $extension->prepend($container);

        $mapping = self::extractMapping($container->getExtensionConfig('doctrine'), 'LiveUXPosBundle');
        self::assertSame('attribute', $mapping['type'] ?? null);
        self::assertFalse($mapping['is_bundle'] ?? null);
        self::assertSame('LiveUX\PosBundle\Entity', $mapping['prefix'] ?? null);
        self::assertArrayNotHasKey('alias', $mapping);
    }

    /**
     * Symfony 7.4 ve 8.2 getExtensionConfig() dönüş tipi farkları için PHPStan Seviye 10 güvenli okuyucu.
     *
     * @param array<mixed> $extensionConfigs
     *
     * @return array<mixed>
     */
    private static function extractMapping(array $extensionConfigs, string $name): array
    {
        self::assertNotEmpty($extensionConfigs);
        $first = $extensionConfigs[0] ?? null;
        self::assertIsArray($first);
        $orm = $first['orm'] ?? null;
        self::assertIsArray($orm);
        $mappings = $orm['mappings'] ?? null;
        self::assertIsArray($mappings);
        $mapping = $mappings[$name] ?? null;
        self::assertIsArray($mapping);

        return $mapping;
    }

    private function dummyExtension(string $alias): Extension
    {
        return new class($alias) extends Extension {
            public function __construct(private readonly string $alias)
            {
            }

            /** @param array<mixed> $configs */
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return $this->alias;
            }

            /** @param array<mixed> $config */
            public function getConfiguration(array $config, ContainerBuilder $container): ConfigurationInterface
            {
                return new class($this->alias) implements ConfigurationInterface {
                    public function __construct(private readonly string $name)
                    {
                    }

                    public function getConfigTreeBuilder(): TreeBuilder
                    {
                        return new TreeBuilder($this->name);
                    }
                };
            }
        };
    }

    /**
     * @param array<string, mixed> $bundleConfig
     */
    private function buildContainer(array $bundleConfig): ContainerBuilder
    {
        $bundle = new PosBundle();
        $container = new ContainerBuilder(new ParameterBag([
            'kernel.debug' => false,
            'kernel.environment' => 'test',
            'kernel.build_dir' => sys_get_temp_dir(),
            'kernel.cache_dir' => sys_get_temp_dir(),
            'kernel.secret' => 'symfony-test-secret-anahtari-2026',
            'kernel.project_dir' => \dirname(__DIR__, 2),
            'kernel.bundles' => ['PosBundle' => PosBundle::class],
        ]));

        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);

        $container->registerExtension($extension);
        $container->loadFromExtension($extension->getAlias(), $bundleConfig);
        $bundle->build($container);

        // Yalnızca extension yükleme ve compiler pass zincirini doğrula
        $extension->load([$bundleConfig], $container);

        return $container;
    }
}
