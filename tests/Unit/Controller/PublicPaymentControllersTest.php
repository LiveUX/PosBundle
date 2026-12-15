<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\Unit\Controller;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LiveUX\PosBundle\Contract\OrderContextProviderInterface;
use LiveUX\PosBundle\Controller\BinLookupController;
use LiveUX\PosBundle\Controller\PaymentInitiateController;
use LiveUX\PosBundle\Controller\ThreeDsCallbackController;
use LiveUX\PosBundle\Entity\BinKayit;
use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Entity\PosIslemLog;
use LiveUX\PosBundle\Entity\PosTaksitOran;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Enum\ThreeDsMode;
use LiveUX\PosBundle\Gateway\MockPosGatewayAdapter;
use LiveUX\PosBundle\Gateway\PosGatewayRegistry;
use LiveUX\PosBundle\Model\OrderContext;
use LiveUX\PosBundle\Model\PosCredentials;
use LiveUX\PosBundle\Repository\BinKayitRepository;
use LiveUX\PosBundle\Repository\OdemeDenemeRepository;
use LiveUX\PosBundle\Repository\PosHesapRepository;
use LiveUX\PosBundle\Repository\PosIslemLogRepository;
use LiveUX\PosBundle\Repository\PosTaksitOranRepository;
use LiveUX\PosBundle\Security\Aes256GcmEncryptor;
use LiveUX\PosBundle\Security\CallbackSignatureService;
use LiveUX\PosBundle\Security\PosCredentialManager;
use LiveUX\PosBundle\Service\BinResolver;
use LiveUX\PosBundle\Service\DefaultTurkishBinCatalog;
use LiveUX\PosBundle\Service\DefaultTurkishBinSeeder;
use LiveUX\PosBundle\Service\DoctrineBinProvider;
use LiveUX\PosBundle\Service\DoctrinePosAccountProvider;
use LiveUX\PosBundle\Service\InstallmentCalculator;
use LiveUX\PosBundle\Service\PaymentOrchestrator;
use LiveUX\PosBundle\Service\PosAuditLogger;
use LiveUX\PosBundle\Service\SmartPosRouter;
use LiveUX\PosBundle\Twig\PosExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class PublicPaymentControllersTest extends TestCase
{
    public function testBinLookupInitiateAndStatelessCallbackFlow(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite eklentisi yüklü değil.');
        }

        $config = ORMSetup::createAttributeMetadataConfiguration(
            paths: [\dirname(__DIR__, 3) . '/src/Entity'],
            isDevMode: true,
        );
        $config->enableNativeLazyObjects(true);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $em = new EntityManager($connection, $config);

        (new SchemaTool($em))->createSchema([
            $em->getClassMetadata(PosHesap::class),
            $em->getClassMetadata(PosTaksitOran::class),
            $em->getClassMetadata(BinKayit::class),
            $em->getClassMetadata(OdemeDeneme::class),
            $em->getClassMetadata(PosIslemLog::class),
        ]);

        $binRepo = new BinKayitRepository($em);
        $seeder = new DefaultTurkishBinSeeder($binRepo, $em);
        $seedRes = $seeder->seedBuiltinCatalog();
        self::assertGreaterThan(20, $seedRes['eklenen']);
        self::assertSame($seedRes['eklenen'], $binRepo->countAll());

        $encryptor = new Aes256GcmEncryptor('controller-test-aes-key-2026');
        $credManager = new PosCredentialManager($encryptor);

        $hesap = new PosHesap('mock-bonus', 'Bonus Test POS', PosProvider::MOCK, PosEnvironment::TEST);
        $hesap->setKartAilesi(CardFamily::BONUS)
            ->setVarsayilanYedek(true)
            ->setUcDsModu(ThreeDsMode::AUTO)
            ->setTaksitAktif(true)
            ->setVadeFarkiMusteriyeYansit(true)
            ->setMinTaksitTutariKurus(10000)
            ->setKimlikBilgileriSifreli($credManager->encryptForAccount($hesap, new PosCredentials(merchantId: 'TEST')));
        $hesap->addTaksitOran(new PosTaksitOran($hesap, 3, '2.0000'));
        $em->persist($hesap);
        $em->flush();

        $accountProvider = new DoctrinePosAccountProvider(
            new PosHesapRepository($em),
            new PosTaksitOranRepository($em),
            $credManager,
        );
        $binResolver = new BinResolver([new DoctrineBinProvider($binRepo), new DefaultTurkishBinCatalog()]);
        $router = new SmartPosRouter($accountProvider);
        $calculator = new InstallmentCalculator();
        $denemeRepo = new OdemeDenemeRepository($em);
        $auditLogger = new PosAuditLogger(new PosIslemLogRepository($em));
        $signer = new CallbackSignatureService('controller-callback-secret-2026');

        $orchestrator = new PaymentOrchestrator(
            binResolver: $binResolver,
            router: $router,
            installmentCalculator: $calculator,
            accountProvider: $accountProvider,
            gatewayRegistry: new PosGatewayRegistry([new MockPosGatewayAdapter()]),
            denemeRepository: $denemeRepo,
            auditLogger: $auditLogger,
            signatureService: $signer,
            eventDispatcher: new EventDispatcher(),
            lockFactory: new LockFactory(new InMemoryStore()),
        );

        // 1. BIN sorgulama uç noktası
        $binController = new BinLookupController($binResolver, $router, $calculator, $accountProvider);
        $binReq = Request::create('/_pos/bin-sorgula', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'bin' => '428220',
            'tutar_kurus' => 10000,
            'para_birimi' => 'TRY',
        ], \JSON_THROW_ON_ERROR));

        $binResp = $binController($binReq);
        self::assertSame(Response::HTTP_OK, $binResp->getStatusCode());
        $binJson = json_decode((string) $binResp->getContent(), true, 16, \JSON_THROW_ON_ERROR);
        self::assertIsArray($binJson);
        self::assertTrue($binJson['basarili']);
        self::assertIsArray($binJson['yonlendirme']);
        self::assertSame('mock-bonus', $binJson['yonlendirme']['posKodu']);

        // 2. Ödeme başlatma uç noktası
        $urlGenerator = new class implements UrlGeneratorInterface {
            private RequestContext $ctx;

            public function __construct()
            {
                $this->ctx = new RequestContext();
            }

            public function setContext(RequestContext $context): void
            {
                $this->ctx = $context;
            }

            public function getContext(): RequestContext
            {
                return $this->ctx;
            }

            /** @param array<string, mixed> $parameters */
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                $token = is_scalar($parameters['token'] ?? null) ? (string) $parameters['token'] : '';
                $imza = is_scalar($parameters['imza'] ?? null) ? (string) $parameters['imza'] : '';

                return sprintf('https://magaza.local/_pos/callback/%s/%s', $token, $imza);
            }
        };

        $orderProvider = new class implements OrderContextProviderInterface {
            public function resolveOrderContext(string $orderReference): ?OrderContext
            {
                if ($orderReference !== 'SIP-CTRL-1') {
                    return null;
                }

                return new OrderContext(
                    orderReference: 'SIP-CTRL-1',
                    amountMinor: 10000,
                    currency: Currency::TRY,
                    successReturnUrl: '/odeme/ok',
                    failReturnUrl: '/odeme/hata',
                );
            }
        };

        $initController = new PaymentInitiateController($orchestrator, $urlGenerator, null, null, $orderProvider);
        $initReq = Request::create('/_pos/baslat', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'siparis_referansi' => 'SIP-CTRL-1',
            'kart_no' => '4282200000000007',
            'kart_sahibi' => 'Test Kullanıcı',
            'son_kullanma_ay' => '12',
            'son_kullanma_yil' => '2030',
            'cvv' => '123',
            'taksit' => 3,
            'ekran_genisligi' => 1280,
        ], \JSON_THROW_ON_ERROR));

        $initResp = $initController($initReq);
        self::assertSame(Response::HTTP_OK, $initResp->getStatusCode());
        $initJson = json_decode((string) $initResp->getContent(), true, 16, \JSON_THROW_ON_ERROR);
        self::assertIsArray($initJson);
        self::assertTrue($initJson['basarili']);
        self::assertIsArray($initJson['ucDs']);
        $token = is_string($initJson['ucDs']['attemptToken'] ?? null) ? $initJson['ucDs']['attemptToken'] : '';
        self::assertNotSame('', $token);

        $attempt = $denemeRepo->findById($token);
        self::assertInstanceOf(OdemeDeneme::class, $attempt);

        // 3. Session/cookie bağımsız 3DS Callback (Modal Iframe -> postMessage köprü HTML'i)
        $loader = new FilesystemLoader(\dirname(__DIR__, 3) . '/templates');
        $loader->addPath(\dirname(__DIR__, 3) . '/templates', 'LiveUXPos');
        $twig = new Environment($loader);
        $twig->addExtension(new PosExtension());

        $callbackController = new ThreeDsCallbackController($orchestrator, $twig);

        // Hatalı imza 403 dönmeli
        $badReq = Request::create('https://magaza.local/_pos/callback/' . $token . '/' . str_repeat('f', 64), 'POST');
        $badResp = $callbackController($badReq, $token, str_repeat('f', 64));
        self::assertSame(Response::HTTP_FORBIDDEN, $badResp->getStatusCode());

        // Geçerli imza 200 ve postMessage köprüsü dönmeli (hiçbir cookie/session olmadan)
        $okReq = Request::create(
            'https://magaza.local/_pos/callback/' . $token . '/' . $attempt->getCallbackImza(),
            'POST',
            ['mock_status' => 'approved'],
        );
        $okResp = $callbackController($okReq, $token, $attempt->getCallbackImza());
        self::assertSame(Response::HTTP_OK, $okResp->getStatusCode());
        $html = (string) $okResp->getContent();
        self::assertStringContainsString('liveux:pos:3ds-result', $html);
        self::assertStringContainsString(json_encode('https://magaza.local', \JSON_THROW_ON_ERROR), $html);
        self::assertStringContainsString($token, $html);

        // Twig PosExtension filtre doğrulaması
        $ext = new PosExtension();
        self::assertSame('1.499,00 ₺', $ext->formatTutar(149900, Currency::TRY));
        self::assertSame('428220******0007', $ext->maskKart('4282200000000007'));
    }
}
