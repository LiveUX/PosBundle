<?php

declare(strict_types=1);

namespace LiveUX\PosBundle;

use LiveUX\PosBundle\Attribute\AsPosGatewayAdapter;
use LiveUX\PosBundle\Command\BinSyncCommand;
use LiveUX\PosBundle\Command\DoctorCommand;
use LiveUX\PosBundle\Command\ExpireAttemptsCommand;
use LiveUX\PosBundle\Command\TestConnectionCommand;
use LiveUX\PosBundle\Contract\BinProviderInterface;
use LiveUX\PosBundle\Contract\OrderContextProviderInterface;
use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Contract\PosGatewayAdapterInterface;
use LiveUX\PosBundle\Controller\Admin\PosHesapAdminController;
use LiveUX\PosBundle\Controller\Admin\PosIslemAdminController;
use LiveUX\PosBundle\Controller\Admin\PosTaksitAdminController;
use LiveUX\PosBundle\Controller\BinLookupController;
use LiveUX\PosBundle\Controller\PaymentInitiateController;
use LiveUX\PosBundle\DataCollector\PosDataCollector;
use LiveUX\PosBundle\DependencyInjection\Compiler\LiveUXProfilerHubPass;
use LiveUX\PosBundle\DependencyInjection\Compiler\PosGatewayAdapterPass;
use LiveUX\PosBundle\DependencyInjection\Configuration;
use LiveUX\PosBundle\Gateway\Intermediary\IyzicoGatewayAdapter;
use LiveUX\PosBundle\Gateway\Intermediary\ParamPosGatewayAdapter;
use LiveUX\PosBundle\Gateway\Intermediary\PayTrGatewayAdapter;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosGatewayAdapter;
use LiveUX\PosBundle\Gateway\MockPosGatewayAdapter;
use LiveUX\PosBundle\Profiler\PosProfilerRecorder;
use LiveUX\PosBundle\Security\Aes256GcmEncryptor;
use LiveUX\PosBundle\Security\CallbackSignatureService;
use LiveUX\PosBundle\Security\EphemeralCardVault;
use LiveUX\PosBundle\Security\VarDumperRedactor;
use LiveUX\PosBundle\Service\BinResolver;
use LiveUX\PosBundle\Service\DoctrinePosAccountProvider;
use LiveUX\PosBundle\Service\InstallmentCalculator;
use LiveUX\PosBundle\Service\PaymentOrchestrator;
use LiveUX\PosBundle\Service\PosAuditLogger;
use LiveUX\PosBundle\Service\PosTransactionManager;
use LiveUX\PosBundle\Service\SmartPosRouter;
use LiveUX\PosBundle\Twig\Components\CheckoutForm;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\RateLimiter\RateLimiterFactory;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * LiveUX Türkiye Çoklu Sanal POS & BIN Taksit Symfony Bundle giriş noktası.
 */
final class PosBundle extends AbstractBundle
{
    public const string VERSION = '0.1.1';

    protected string $extensionAlias = Configuration::ALIAS;

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function boot(): void
    {
        parent::boot();
        VarDumperRedactor::register();
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new PosGatewayAdapterPass());
        $container->addCompilerPass(new LiveUXProfilerHubPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $definition->rootNode();
        (new Configuration())->configureRootNode($rootNode);
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $this->prependAssetMapper($builder);
        $this->prependTwig($builder);
        $this->prependDoctrine($builder);
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(
        #[\SensitiveParameter]
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        $container->import('../config/services.php');

        $services = $container->services();

        $encryptionKey = is_string($config['encryption_key'] ?? null) && trim($config['encryption_key']) !== ''
            ? $config['encryption_key']
            : '%kernel.secret%';
        $callbackSecret = is_string($config['callback_secret'] ?? null) && trim($config['callback_secret']) !== ''
            ? $config['callback_secret']
            : '%kernel.secret%';
        $cachePoolId = is_string($config['cache_pool'] ?? null) && trim($config['cache_pool']) !== ''
            ? trim($config['cache_pool'])
            : 'cache.app';
        $lockFactoryId = is_string($config['lock_factory'] ?? null) && trim($config['lock_factory']) !== ''
            ? trim($config['lock_factory'])
            : null;
        $httpClientId = is_string($config['http_client'] ?? null) && trim($config['http_client']) !== ''
            ? trim($config['http_client'])
            : 'http_client';
        $rateLimiterId = is_string($config['rate_limiter'] ?? null) && trim($config['rate_limiter']) !== ''
            ? trim($config['rate_limiter'])
            : null;
        $adminRole = is_string($config['admin_role'] ?? null) && trim($config['admin_role']) !== ''
            ? trim($config['admin_role'])
            : 'ROLE_ADMIN';

        $installmentsCfg = is_array($config['installments'] ?? null) ? $config['installments'] : [];
        $threeDsCfg = is_array($config['three_ds'] ?? null) ? $config['three_ds'] : [];
        $settlementCfg = is_array($config['settlement'] ?? null) ? $config['settlement'] : [];
        $binCfg = is_array($config['bin'] ?? null) ? $config['bin'] : [];
        $widgetCfg = is_array($config['widget'] ?? null) ? $config['widget'] : [];
        $intermediariesCfg = is_array($config['intermediaries'] ?? null) ? $config['intermediaries'] : [];

        $services->get(Aes256GcmEncryptor::class)
            ->arg('$masterKey', $encryptionKey);

        $services->get(CallbackSignatureService::class)
            ->arg('$secret', $callbackSecret);

        $services->get(EphemeralCardVault::class)
            ->arg('$cachePool', service($cachePoolId))
            ->arg('$ttlSeconds', is_int($threeDsCfg['ephemeral_card_ttl'] ?? null) ? $threeDsCfg['ephemeral_card_ttl'] : 300);

        $services->get(BinResolver::class)
            ->arg('$cachePool', service($cachePoolId)->nullOnInvalid())
            ->arg('$cacheTtl', is_int($binCfg['cache_ttl'] ?? null) ? $binCfg['cache_ttl'] : 3600);

        $services->get(InstallmentCalculator::class)
            ->arg('$globalInstallmentsEnabled', (bool) ($installmentsCfg['enabled'] ?? true))
            ->arg('$globalCommercialInstallmentsEnabled', (bool) ($installmentsCfg['commercial_enabled'] ?? true));

        $lockServiceRef = null;
        if ($lockFactoryId !== null && class_exists(LockFactory::class)) {
            $lockServiceRef = $lockFactoryId === 'lock.default.factory'
                ? service($lockFactoryId)->nullOnInvalid()
                : service($lockFactoryId);
        }

        $rateLimiterRef = null;
        if ($rateLimiterId !== null) {
            if (!class_exists(RateLimiterFactory::class)) {
                throw new \LogicException('liveux_pos.rate_limiter ayarı için "symfony/rate-limiter" paketi gereklidir.');
            }
            $rateLimiterRef = service($rateLimiterId);
        }

        $services->get(MewsPosGatewayAdapter::class)
            ->arg('$symfonyHttpClient', service($httpClientId)->nullOnInvalid());

        $services->get(PaymentOrchestrator::class)
            ->arg('$lockFactory', $lockServiceRef)
            ->arg('$attemptTtlSeconds', is_int($threeDsCfg['attempt_ttl'] ?? null) ? $threeDsCfg['attempt_ttl'] : 900);

        $services->get(PosTransactionManager::class)
            ->arg('$lockFactory', $lockServiceRef)
            ->arg('$settlementTimezone', is_string($settlementCfg['timezone'] ?? null) ? $settlementCfg['timezone'] : 'Europe/Istanbul')
            ->arg('$settlementCutoffTime', is_string($settlementCfg['cutoff_time'] ?? null) ? $settlementCfg['cutoff_time'] : '23:55');

        $accountProviderId = is_string($config['account_provider'] ?? null) && trim($config['account_provider']) !== ''
            ? trim($config['account_provider'])
            : DoctrinePosAccountProvider::class;
        $services->alias(PosAccountProviderInterface::class, $accountProviderId);

        $orderContextProviderId = is_string($config['order_context_provider'] ?? null) && trim($config['order_context_provider']) !== ''
            ? trim($config['order_context_provider'])
            : null;
        if ($orderContextProviderId !== null) {
            $services->alias(OrderContextProviderInterface::class, $orderContextProviderId);
            if (is_a($orderContextProviderId, Contract\OrderPayableCheckerInterface::class, true)) {
                $services->alias(Contract\OrderPayableCheckerInterface::class, $orderContextProviderId);
            }
        }

        $services->get(BinLookupController::class)
            ->arg('$rateLimiter', $rateLimiterRef);

        $services->get(PaymentInitiateController::class)
            ->arg('$rateLimiter', $rateLimiterRef)
            ->arg('$orderContextProvider', service(OrderContextProviderInterface::class)->nullOnInvalid());

        $services->get(PosHesapAdminController::class)->arg('$adminRole', $adminRole);
        $services->get(PosTaksitAdminController::class)->arg('$adminRole', $adminRole);
        $services->get(PosIslemAdminController::class)->arg('$adminRole', $adminRole);

        $services->get(CheckoutForm::class)
            ->arg('$defaultSkin', is_string($widgetCfg['skin'] ?? null) ? $widgetCfg['skin'] : 'shadcn')
            ->arg('$defaultTheme', is_string($widgetCfg['theme'] ?? null) ? $widgetCfg['theme'] : 'auto')
            ->arg('$mobileBreakpointPx', is_int($threeDsCfg['mobile_breakpoint_px'] ?? null) ? $threeDsCfg['mobile_breakpoint_px'] : 640)
            ->arg('$iframeTimeoutMs', is_int($threeDsCfg['iframe_timeout_ms'] ?? null) ? $threeDsCfg['iframe_timeout_ms'] : 15000);

        // Opsiyonel aracı POS adaptörleri (PayTR, iyzico, ParamPOS)
        if (($intermediariesCfg['enabled'] ?? false) === true) {
            foreach ([PayTrGatewayAdapter::class, IyzicoGatewayAdapter::class, ParamPosGatewayAdapter::class] as $intermediaryClass) {
                $services->set($intermediaryClass)
                    ->autowire()
                    ->arg('$symfonyHttpClient', service($httpClientId)->nullOnInvalid())
                    ->tag(PosGatewayAdapterPass::TAG, ['priority' => 50]);
            }
        }

        // Yerel test simülatörü adaptörü
        $enableMock = $builder->getParameterBag()->resolveValue($config['enable_mock_adapter'] ?? false);
        if ($enableMock === true) {
            $services->set(MockPosGatewayAdapter::class)
                ->tag(PosGatewayAdapterPass::TAG, ['priority' => 10]);
        }

        $builder->registerAttributeForAutoconfiguration(
            AsPosGatewayAdapter::class,
            static function (ChildDefinition $definition, AsPosGatewayAdapter $attribute): void {
                $definition->addTag(PosGatewayAdapterPass::TAG, ['priority' => $attribute->priority]);
            },
        );
        $builder->registerForAutoconfiguration(PosGatewayAdapterInterface::class)
            ->addTag(PosGatewayAdapterPass::TAG);
        $builder->registerForAutoconfiguration(BinProviderInterface::class)
            ->addTag('liveux_pos.bin_provider');

        $this->registerOptionalConsoleCommands($container, $intermediariesCfg, $lockServiceRef);
        $this->registerOptionalProfiler($container, $builder);
    }

    /**
     * @param array<mixed, mixed> $intermediariesCfg
     */
    private function registerOptionalConsoleCommands(ContainerConfigurator $container, array $intermediariesCfg, mixed $lockServiceRef = null): void
    {
        if (!class_exists(Command::class)) {
            return;
        }

        $services = $container->services();
        $services->set(DoctorCommand::class)
            ->autowire()
            ->arg('$intermediariesEnabled', (bool) ($intermediariesCfg['enabled'] ?? false))
            ->tag('console.command');

        $services->set(BinSyncCommand::class)
            ->autowire()
            ->tag('console.command');

        $services->set(TestConnectionCommand::class)
            ->autowire()
            ->tag('console.command');

        $services->set(ExpireAttemptsCommand::class)
            ->autowire()
            ->arg('$lockFactory', $lockServiceRef)
            ->tag('console.command');
    }

    private function registerOptionalProfiler(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!class_exists(DataCollector::class) || !$this->isBundleActive($builder, 'WebProfilerBundle')) {
            return;
        }

        $services = $container->services();

        $services->set(PosProfilerRecorder::class)
            ->tag('kernel.reset', ['method' => 'reset']);

        $services->get(BinResolver::class)->arg('$profilerRecorder', service(PosProfilerRecorder::class));
        $services->get(SmartPosRouter::class)->arg('$profilerRecorder', service(PosProfilerRecorder::class));
        $services->get(PosAuditLogger::class)->arg('$profilerRecorder', service(PosProfilerRecorder::class));

        $services->set(PosDataCollector::class)
            ->autowire()
            ->tag('data_collector', [
                'id' => 'liveux_pos',
                'template' => '@LiveUXPos/profiler/pos.html.twig',
                'priority' => 235,
            ])
            ->tag(LiveUXProfilerHubPass::PANEL_TAG, [
                'id' => 'liveux_pos',
                'label' => 'Sanal POS',
                'template' => '@LiveUXPos/profiler/pos.html.twig',
                'priority' => 55,
            ]);
    }

    private function isBundleActive(ContainerBuilder $builder, string $bundleName): bool
    {
        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];

        return is_array($bundles) && isset($bundles[$bundleName]);
    }

    private function prependAssetMapper(ContainerBuilder $builder): void
    {
        if (!interface_exists(AssetMapperInterface::class)) {
            return;
        }

        $assetsPath = $this->getPath() . '/assets';
        if (!is_dir($assetsPath)) {
            return;
        }

        $paths = [];
        foreach (['controllers', 'styles'] as $subDir) {
            $candidate = $assetsPath . '/' . $subDir;
            if (is_dir($candidate)) {
                $paths[$candidate] = '@liveux/pos-bundle/' . $subDir;
            }
        }

        if ($paths === []) {
            return;
        }

        if ($builder->hasExtension('asset_mapper')) {
            $builder->prependExtensionConfig('asset_mapper', ['paths' => $paths]);
        } elseif ($builder->hasExtension('framework')) {
            $builder->prependExtensionConfig('framework', ['asset_mapper' => ['paths' => $paths]]);
        }
    }

    private function prependTwig(ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('twig')) {
            return;
        }

        $templatesPath = $this->getPath() . '/templates';
        if (!is_dir($templatesPath)) {
            return;
        }

        $paths = [];
        if ($builder->hasParameter('kernel.project_dir')) {
            $projectDir = $builder->getParameter('kernel.project_dir');
            if (is_string($projectDir) && $projectDir !== '') {
                foreach (['LiveUXPosBundle', 'PosBundle'] as $overrideDirName) {
                    $overridePath = $projectDir . '/templates/bundles/' . $overrideDirName;
                    if ($builder->fileExists($overridePath, false) && is_dir($overridePath)) {
                        $paths[$overridePath] = 'LiveUXPos';
                    }
                }
            }
        }

        $paths[$templatesPath] = 'LiveUXPos';

        $builder->prependExtensionConfig('twig', [
            'paths' => $paths,
        ]);
    }

    private function prependDoctrine(ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('doctrine')) {
            return;
        }

        if (!$this->isDoctrineAutoMappingEnabled($builder->getExtensionConfig($this->extensionAlias))) {
            return;
        }

        $builder->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'LiveUXPosBundle' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => $this->getPath() . '/src/Entity',
                        'prefix' => 'LiveUX\PosBundle\Entity',
                    ],
                ],
            ],
        ]);
    }

    /**
     * @param array<mixed> $extensionConfigs
     */
    private function isDoctrineAutoMappingEnabled(array $extensionConfigs): bool
    {
        $autoMapping = true;
        foreach ($extensionConfigs as $extCfg) {
            if (is_array($extCfg) && is_array($extCfg['doctrine'] ?? null) && array_key_exists('auto_mapping', $extCfg['doctrine'])) {
                $autoMapping = (bool) $extCfg['doctrine']['auto_mapping'];
            }
        }

        return $autoMapping;
    }
}
