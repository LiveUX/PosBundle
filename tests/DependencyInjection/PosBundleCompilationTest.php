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
use Symfony\Component\DependencyInjection\ContainerBuilder;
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
