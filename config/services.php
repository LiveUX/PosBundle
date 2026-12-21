<?php

declare(strict_types=1);

use LiveUX\PosBundle\Contract\CredentialEncryptorInterface;
use LiveUX\PosBundle\Contract\OrderPayableCheckerInterface;
use LiveUX\PosBundle\Controller\Admin\PosHesapAdminController;
use LiveUX\PosBundle\Controller\Admin\PosIslemAdminController;
use LiveUX\PosBundle\Controller\Admin\PosTaksitAdminController;
use LiveUX\PosBundle\Controller\BinLookupController;
use LiveUX\PosBundle\Controller\PaymentInitiateController;
use LiveUX\PosBundle\Controller\PayTrWebhookController;
use LiveUX\PosBundle\Controller\ThreeDsCallbackController;
use LiveUX\PosBundle\DependencyInjection\Compiler\PosGatewayAdapterPass;
use LiveUX\PosBundle\Form\BinKayitType;
use LiveUX\PosBundle\Form\PosHesapType;
use LiveUX\PosBundle\Form\PosTaksitOranType;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosAccountMapper;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosConfigResolver;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosGatewayAdapter;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosResponseNormalizer;
use LiveUX\PosBundle\Gateway\PosGatewayRegistry;
use LiveUX\PosBundle\Repository\BinKayitRepository;
use LiveUX\PosBundle\Repository\OdemeDenemeRepository;
use LiveUX\PosBundle\Repository\PosHesapRepository;
use LiveUX\PosBundle\Repository\PosIslemLogRepository;
use LiveUX\PosBundle\Repository\PosTaksitOranRepository;
use LiveUX\PosBundle\Security\Aes256GcmEncryptor;
use LiveUX\PosBundle\Security\CallbackSignatureService;
use LiveUX\PosBundle\Security\EphemeralCardVault;
use LiveUX\PosBundle\Security\PosCredentialManager;
use LiveUX\PosBundle\Service\BinResolver;
use LiveUX\PosBundle\Service\DefaultTurkishBinCatalog;
use LiveUX\PosBundle\Service\DefaultTurkishBinSeeder;
use LiveUX\PosBundle\Service\DoctrineBinProvider;
use LiveUX\PosBundle\Service\DoctrinePosAccountProvider;
use LiveUX\PosBundle\Service\InstallmentCalculator;
use LiveUX\PosBundle\Service\PaymentOrchestrator;
use LiveUX\PosBundle\Service\PosAuditLogger;
use LiveUX\PosBundle\Service\PosConnectionTester;
use LiveUX\PosBundle\Service\PosTransactionManager;
use LiveUX\PosBundle\Service\SmartPosRouter;
use LiveUX\PosBundle\Twig\Components\CheckoutForm;
use LiveUX\PosBundle\Twig\PosExtension;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Güvenlik ve Şifreleme
    $services->set(Aes256GcmEncryptor::class)
        ->args(['$masterKey' => '%kernel.secret%']);
    $services->alias(CredentialEncryptorInterface::class, Aes256GcmEncryptor::class);

    $services->set(CallbackSignatureService::class)
        ->args(['$secret' => '%kernel.secret%']);

    $services->set(PosCredentialManager::class)
        ->autowire();

    $services->set(EphemeralCardVault::class)
        ->autowire()
        ->args([
            '$cachePool' => service('cache.app'),
            '$ttlSeconds' => 300,
        ]);

    // Doctrine ORM 3.8 Depoları
    $services->set(PosHesapRepository::class)->autowire();
    $services->set(PosTaksitOranRepository::class)->autowire();
    $services->set(BinKayitRepository::class)->autowire();
    $services->set(OdemeDenemeRepository::class)->autowire();
    $services->set(PosIslemLogRepository::class)->autowire();

    $services->set(DoctrinePosAccountProvider::class)->autowire();

    // BIN Sağlayıcı Zinciri (önce yerel DB, sonra yerleşik Türkiye kataloğu)
    $services->set(DoctrineBinProvider::class)
        ->autowire()
        ->tag('liveux_pos.bin_provider', ['priority' => 100]);

    $services->set(DefaultTurkishBinCatalog::class)
        ->tag('liveux_pos.bin_provider', ['priority' => -100]);

    $services->set(DefaultTurkishBinSeeder::class)->autowire();

    $services->set(BinResolver::class)
        ->args([
            '$providers' => tagged_iterator('liveux_pos.bin_provider'),
            '$cachePool' => service('cache.app')->nullOnInvalid(),
            '$cacheTtl' => 3600,
            '$profilerRecorder' => null,
        ]);

    // Gateway Adaptörleri
    $services->set(MewsPosConfigResolver::class);
    $services->set(MewsPosAccountMapper::class);
    $services->set(MewsPosResponseNormalizer::class);

    $services->set(MewsPosGatewayAdapter::class)
        ->autowire()
        ->args([
            '$symfonyHttpClient' => service('http_client')->nullOnInvalid(),
            '$psr18Client' => null,
            '$logger' => service(LoggerInterface::class)->nullOnInvalid(),
        ])
        ->tag(PosGatewayAdapterPass::TAG, ['priority' => 100]);

    $services->set(PosGatewayRegistry::class)
        ->args(['$adapters' => []]);

    // Çekirdek İş Servisleri
    $services->set(SmartPosRouter::class)
        ->autowire()
        ->arg('$profilerRecorder', null);

    $services->set(InstallmentCalculator::class)
        ->args([
            '$globalInstallmentsEnabled' => true,
            '$globalCommercialInstallmentsEnabled' => true,
        ]);

    $services->set(PosAuditLogger::class)
        ->autowire()
        ->args([
            '$clock' => service(ClockInterface::class)->nullOnInvalid(),
            '$profilerRecorder' => null,
        ]);

    $services->set(PaymentOrchestrator::class)
        ->autowire()
        ->args([
            '$lockFactory' => service('lock.default.factory')->nullOnInvalid(),
            '$ephemeralCardVault' => service(EphemeralCardVault::class),
            '$clock' => service(ClockInterface::class)->nullOnInvalid(),
            '$attemptTtlSeconds' => 900,
            '$orderPayableChecker' => service(OrderPayableCheckerInterface::class)->nullOnInvalid(),
        ]);

    $services->set(PosTransactionManager::class)
        ->autowire()
        ->args([
            '$lockFactory' => service('lock.default.factory')->nullOnInvalid(),
            '$clock' => service(ClockInterface::class)->nullOnInvalid(),
        ]);

    $services->set(PosConnectionTester::class)->autowire();

    // Form Sınıfları
    $services->set(PosHesapType::class)->autoconfigure();
    $services->set(PosTaksitOranType::class)->autoconfigure();
    $services->set(BinKayitType::class)->autoconfigure();

    // Denetleyiciler (Public Ödeme & Callback)
    $services->set(BinLookupController::class)
        ->autowire()
        ->arg('$rateLimiter', null)
        ->tag('controller.service_arguments');

    $services->set(PaymentInitiateController::class)
        ->autowire()
        ->args([
            '$csrfTokenManager' => service(CsrfTokenManagerInterface::class)->nullOnInvalid(),
            '$rateLimiter' => null,
            '$orderContextProvider' => null,
        ])
        ->tag('controller.service_arguments');

    $services->set(ThreeDsCallbackController::class)
        ->autowire()
        ->tag('controller.service_arguments');

    $services->set(PayTrWebhookController::class)
        ->autowire()
        ->tag('controller.service_arguments');

    // Opsiyonel Admin Paneli Denetleyicileri
    $services->set(PosHesapAdminController::class)
        ->autowire()
        ->args([
            '$authorizationChecker' => service(AuthorizationCheckerInterface::class)->nullOnInvalid(),
            '$adminRole' => 'ROLE_ADMIN',
        ])
        ->tag('controller.service_arguments');

    $services->set(PosTaksitAdminController::class)
        ->autowire()
        ->args([
            '$authorizationChecker' => service(AuthorizationCheckerInterface::class)->nullOnInvalid(),
            '$adminRole' => 'ROLE_ADMIN',
        ])
        ->tag('controller.service_arguments');

    $services->set(PosIslemAdminController::class)
        ->autowire()
        ->args([
            '$authorizationChecker' => service(AuthorizationCheckerInterface::class)->nullOnInvalid(),
            '$adminRole' => 'ROLE_ADMIN',
        ])
        ->tag('controller.service_arguments');

    // Twig Eklentisi ve Shadcn Checkout TwigComponent
    $services->set(PosExtension::class)->tag('twig.extension');

    $services->set(CheckoutForm::class)
        ->autowire()
        ->autoconfigure()
        ->args([
            '$csrfTokenManager' => service(CsrfTokenManagerInterface::class)->nullOnInvalid(),
            '$defaultSkin' => 'shadcn',
            '$defaultTheme' => 'auto',
            '$mobileBreakpointPx' => 640,
            '$iframeTimeoutMs' => 15000,
        ]);
};
