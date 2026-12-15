<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Tests\Unit\Service;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LiveUX\PosBundle\Entity\BinKayit;
use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Entity\PosHesap;
use LiveUX\PosBundle\Entity\PosIslemLog;
use LiveUX\PosBundle\Entity\PosTaksitOran;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Enum\PaymentAttemptStatus;
use LiveUX\PosBundle\Enum\PosEnvironment;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Enum\RefundType;
use LiveUX\PosBundle\Enum\ThreeDsMode;
use LiveUX\PosBundle\Event\PosIadeTamamlandiEvent;
use LiveUX\PosBundle\Event\PosOdemeBasariliEvent;
use LiveUX\PosBundle\Event\PosOdemeBasarisizEvent;
use LiveUX\PosBundle\Exception\PosRefundException;
use LiveUX\PosBundle\Exception\PosSecurityException;
use LiveUX\PosBundle\Gateway\MockPosGatewayAdapter;
use LiveUX\PosBundle\Gateway\PosGatewayRegistry;
use LiveUX\PosBundle\Model\CardInput;
use LiveUX\PosBundle\Model\OrderContext;
use LiveUX\PosBundle\Model\PosCredentials;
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
use LiveUX\PosBundle\Service\DoctrineBinProvider;
use LiveUX\PosBundle\Service\DoctrinePosAccountProvider;
use LiveUX\PosBundle\Service\InstallmentCalculator;
use LiveUX\PosBundle\Service\PaymentOrchestrator;
use LiveUX\PosBundle\Service\PosAuditLogger;
use LiveUX\PosBundle\Service\PosTransactionManager;
use LiveUX\PosBundle\Service\SmartPosRouter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class PaymentOrchestratorAndTransactionTest extends TestCase
{
    private EntityManager $em;
    private EventDispatcher $dispatcher;
    private MockClock $clock;
    private PaymentOrchestrator $orchestrator;
    private PosTransactionManager $txManager;
    private OdemeDenemeRepository $denemeRepository;
    private PosIslemLogRepository $logRepository;

    protected function setUp(): void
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
        $this->em = new EntityManager($connection, $config);

        $schemaTool = new SchemaTool($this->em);
        $schemaTool->createSchema([
            $this->em->getClassMetadata(PosHesap::class),
            $this->em->getClassMetadata(PosTaksitOran::class),
            $this->em->getClassMetadata(BinKayit::class),
            $this->em->getClassMetadata(OdemeDeneme::class),
            $this->em->getClassMetadata(PosIslemLog::class),
        ]);

        $encryptor = new Aes256GcmEncryptor('birim-test-aes256-anahtari-2026');
        $credentialManager = new PosCredentialManager($encryptor);

        $hesap = new PosHesap('mock-bonus', 'Test Simülatörü (Bonus)', PosProvider::MOCK, PosEnvironment::TEST);
        $hesap->setKartAilesi(CardFamily::BONUS)
            ->setVarsayilanYedek(true)
            ->setUcDsModu(ThreeDsMode::AUTO)
            ->setTaksitAktif(true)
            ->setVadeFarkiMusteriyeYansit(true)
            ->setMinTaksitTutariKurus(10000)
            ->setKimlikBilgileriSifreli($credentialManager->encryptForAccount($hesap, new PosCredentials(merchantId: 'TEST')));

        $hesap->addTaksitOran(new PosTaksitOran($hesap, 3, '3.0000'));
        $this->em->persist($hesap);
        $this->em->flush();

        $this->clock = new MockClock('2026-12-15 14:00:00', 'Europe/Istanbul');
        $this->dispatcher = new EventDispatcher();
        $this->denemeRepository = new OdemeDenemeRepository($this->em);
        $this->logRepository = new PosIslemLogRepository($this->em);
        $hesapRepo = new PosHesapRepository($this->em);
        $taksitRepo = new PosTaksitOranRepository($this->em);
        $binRepo = new BinKayitRepository($this->em);

        $accountProvider = new DoctrinePosAccountProvider($hesapRepo, $taksitRepo, $credentialManager);
        $binResolver = new BinResolver([new DoctrineBinProvider($binRepo), new DefaultTurkishBinCatalog()]);
        $router = new SmartPosRouter($accountProvider);
        $calculator = new InstallmentCalculator();
        $registry = new PosGatewayRegistry([new MockPosGatewayAdapter()]);
        $auditLogger = new PosAuditLogger($this->logRepository, $this->clock);
        $signatureService = new CallbackSignatureService('callback-hmac-gizli-anahtar-2026');
        $lockFactory = new LockFactory(new InMemoryStore());
        $vault = new EphemeralCardVault(new ArrayAdapter(), $encryptor);

        $this->orchestrator = new PaymentOrchestrator(
            binResolver: $binResolver,
            router: $router,
            installmentCalculator: $calculator,
            accountProvider: $accountProvider,
            gatewayRegistry: $registry,
            denemeRepository: $this->denemeRepository,
            auditLogger: $auditLogger,
            signatureService: $signatureService,
            eventDispatcher: $this->dispatcher,
            lockFactory: $lockFactory,
            ephemeralCardVault: $vault,
            clock: $this->clock,
        );

        $this->txManager = new PosTransactionManager(
            accountProvider: $accountProvider,
            gatewayRegistry: $registry,
            denemeRepository: $this->denemeRepository,
            auditLogger: $auditLogger,
            eventDispatcher: $this->dispatcher,
            lockFactory: $lockFactory,
            clock: $this->clock,
        );
    }

    public function testFull3DsFlowIdempotencyMobileFallbackAndEvents(): void
    {
        $basariliEvents = [];
        $this->dispatcher->addListener(PosOdemeBasariliEvent::class, static function (PosOdemeBasariliEvent $e) use (&$basariliEvents): void {
            $basariliEvents[] = $e;
        });

        $order = new OrderContext(
            orderReference: 'SIP-2026-1001',
            amountMinor: 10000,
            currency: Currency::TRY,
            successReturnUrl: '/odeme/basarili',
            failReturnUrl: '/odeme/basarisiz',
        );
        // Luhn geçerli Garanti Bonus test kartı (428220...0001)
        $card = new CardInput('4282200000000007', '12', '2030', '456', 'Ahmet Yılmaz');

        // 1. Dar mobil ekranda otomatik Tam Sayfa fallback
        $mobileForm = $this->orchestrator->initiate3DPayment(
            $order,
            $card,
            3,
            static fn (string $token, string $sig): string => "https://ornek.local/_pos/callback/{$token}/{$sig}",
            viewportWidthPx: 390,
        );
        self::assertSame(ThreeDsMode::FULL_PAGE, $mobileForm->resolvedMode);
        self::assertNotNull($mobileForm->fallbackReason);

        // 2. Masaüstünde Modal Iframe modu ve 3 taksit (+%3 vade farkı = 10300 kuruş)
        $desktopForm = $this->orchestrator->initiate3DPayment(
            $order,
            $card,
            3,
            static fn (string $token, string $sig): string => "https://ornek.local/_pos/callback/{$token}/{$sig}",
            viewportWidthPx: 1280,
        );
        self::assertSame(ThreeDsMode::MODAL_IFRAME, $desktopForm->resolvedMode);

        $attempt = $this->denemeRepository->findById($desktopForm->attemptToken);
        self::assertInstanceOf(OdemeDeneme::class, $attempt);
        self::assertSame(10300, $attempt->getToplamTutarKurus());
        self::assertSame('428220******0007', $attempt->getMaskeliKartNo());

        // 3. Session/cookie bağımsız callback tamamlama
        $callbackResult = $this->orchestrator->handle3DsCallback(
            $attempt->getId(),
            $attempt->getCallbackImza(),
            $desktopForm->inputs,
            '127.0.0.1',
        );
        self::assertTrue($callbackResult->success);
        self::assertFalse($callbackResult->idempotentReplay);
        self::assertSame(PaymentAttemptStatus::COMPLETED, $attempt->getDurum());
        self::assertCount(1, $basariliEvents);

        // 4. İkinci aynı callback (replay / çift POST): idempotent dönmeli, ikinci event fırlatmamalı!
        $replayResult = $this->orchestrator->handle3DsCallback(
            $attempt->getId(),
            $attempt->getCallbackImza(),
            $desktopForm->inputs,
            '127.0.0.1',
        );
        self::assertTrue($replayResult->success);
        self::assertTrue($replayResult->idempotentReplay);
        self::assertCount(1, $basariliEvents);

        // 5. Değişmez PosIslemLog kayıtları (INITIATE_3DS + CALLBACK_3DS + COMPLETE_3DS = 3 kayıt)
        $logs = $this->logRepository->findByOdemeDenemeId($attempt->getId());
        self::assertCount(3, $logs);
    }

    public function testInvalidSignatureAndDeclinedCard(): void
    {
        $basarisizEvents = [];
        $this->dispatcher->addListener(PosOdemeBasarisizEvent::class, static function (PosOdemeBasarisizEvent $e) use (&$basarisizEvents): void {
            $basarisizEvents[] = $e;
        });

        $order = new OrderContext('SIP-2026-1002', 10000);
        // Sonu 0002 biten Luhn geçerli red simülasyon kartı (4282200000050002)
        $declinedCard = new CardInput('4282200000050002', '12', '2030', '321', 'Mehmet Demir');

        $form = $this->orchestrator->initiate3DPayment(
            $order,
            $declinedCard,
            1,
            static fn (string $token, string $sig): string => "https://ornek.local/_pos/callback/{$token}/{$sig}",
            viewportWidthPx: 1280,
        );

        $attempt = $this->denemeRepository->findById($form->attemptToken);
        self::assertInstanceOf(OdemeDeneme::class, $attempt);

        try {
            $this->orchestrator->handle3DsCallback($attempt->getId(), str_repeat('0', 64), $form->inputs);
            self::fail('Geçersiz imza PosSecurityException fırlatmalıdır.');
        } catch (PosSecurityException) {
            // Beklenen güvenlik reddi
        }

        $result = $this->orchestrator->handle3DsCallback($attempt->getId(), $attempt->getCallbackImza(), $form->inputs);
        self::assertFalse($result->success);
        self::assertSame(PaymentAttemptStatus::FAILED, $attempt->getDurum());
        self::assertCount(1, $basarisizEvents);
    }

    public function testSameDayVoidAndNextDayPartialAndFullRefunds(): void
    {
        $iadeEvents = [];
        $this->dispatcher->addListener(PosIadeTamamlandiEvent::class, static function (PosIadeTamamlandiEvent $e) use (&$iadeEvents): void {
            $iadeEvents[] = $e;
        });

        $card = new CardInput('4282200000000007', '12', '2030', '456', 'Ayşe Kaya');

        // Senaryo A: Aynı gün tam iptal -> otomatik Void
        $formA = $this->orchestrator->initiate3DPayment(
            new OrderContext('SIP-VOID', 20000),
            $card,
            1,
            static fn (string $t, string $s): string => "https://ornek.local/{$t}/{$s}",
        );
        $attemptA = $this->denemeRepository->findById($formA->attemptToken);
        self::assertInstanceOf(OdemeDeneme::class, $attemptA);
        $this->orchestrator->handle3DsCallback($attemptA->getId(), $attemptA->getCallbackImza(), $formA->inputs);

        $voidRes = $this->txManager->cancelOrRefund($attemptA, null, 'Müşteri talebi');
        self::assertTrue($voidRes->success);
        self::assertSame(RefundType::VOID, $voidRes->refundType);
        self::assertSame(PaymentAttemptStatus::CANCELLED, $attemptA->getDurum());
        self::assertSame(0, $attemptA->kalanIadeEdilebilirTutarKurus());

        // Senaryo B: Ertesi gün kısmi iade (4000 krş) + kalan kısmi iade (6000 krş) + fazla iade engeli
        $formB = $this->orchestrator->initiate3DPayment(
            new OrderContext('SIP-REFUND', 10000),
            $card,
            1,
            static fn (string $t, string $s): string => "https://ornek.local/{$t}/{$s}",
        );
        $attemptB = $this->denemeRepository->findById($formB->attemptToken);
        self::assertInstanceOf(OdemeDeneme::class, $attemptB);
        $this->orchestrator->handle3DsCallback($attemptB->getId(), $attemptB->getCallbackImza(), $formB->inputs);

        // Ertesi güne ilerlet
        $this->clock->modify('+1 day');

        $part1 = $this->txManager->cancelOrRefund($attemptB, 4000, '1 ürün iade');
        self::assertTrue($part1->success);
        self::assertSame(RefundType::PARTIAL_REFUND, $part1->refundType);
        self::assertSame(PaymentAttemptStatus::PARTIALLY_REFUNDED, $attemptB->getDurum());
        self::assertSame(6000, $part1->remainingRefundableMinor);

        // Kalan tutardan fazla iade denemesi reddedilmeli
        try {
            $this->txManager->refund($attemptB, 6001);
            self::fail('Kalan tutardan fazla iade PosRefundException fırlatmalıdır.');
        } catch (PosRefundException) {
            // Beklenen koruma
        }

        $part2 = $this->txManager->refund($attemptB, 6000, 'Kalan iade');
        self::assertTrue($part2->success);
        self::assertSame(PaymentAttemptStatus::REFUNDED, $attemptB->getDurum());
        self::assertSame(0, $part2->remainingRefundableMinor);

        self::assertCount(3, $iadeEvents);
    }
}
