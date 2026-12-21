<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Contract\OrderPayableCheckerInterface;
use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\PaymentAttemptStatus;
use LiveUX\PosBundle\Enum\PosLogOperation;
use LiveUX\PosBundle\Enum\ThreeDsMode;
use LiveUX\PosBundle\Event\PosOdemeBasariliEvent;
use LiveUX\PosBundle\Event\PosOdemeBasarisizEvent;
use LiveUX\PosBundle\Exception\PosConfigurationException;
use LiveUX\PosBundle\Exception\PosGatewayException;
use LiveUX\PosBundle\Exception\PosSecurityException;
use LiveUX\PosBundle\Gateway\PosGatewayRegistry;
use LiveUX\PosBundle\Model\CallbackHandlingResult;
use LiveUX\PosBundle\Model\CardInput;
use LiveUX\PosBundle\Model\InstallmentOption;
use LiveUX\PosBundle\Model\OrderContext;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosGatewayResult;
use LiveUX\PosBundle\Model\ThreeDsFormData;
use LiveUX\PosBundle\Repository\OdemeDenemeRepository;
use LiveUX\PosBundle\Security\CallbackSignatureService;
use LiveUX\PosBundle\Security\EphemeralCardVault;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Çoklu banka 3D Secure ödeme başlatma ve session/cookie bağımsız güvenli callback yöneticisi.
 */
final readonly class PaymentOrchestrator
{
    public function __construct(
        private BinResolver $binResolver,
        private SmartPosRouter $router,
        private InstallmentCalculator $installmentCalculator,
        private PosAccountProviderInterface $accountProvider,
        private PosGatewayRegistry $gatewayRegistry,
        private OdemeDenemeRepository $denemeRepository,
        private PosAuditLogger $auditLogger,
        private CallbackSignatureService $signatureService,
        private EventDispatcherInterface $eventDispatcher,
        private ?LockFactory $lockFactory = null,
        private ?EphemeralCardVault $ephemeralCardVault = null,
        private ?ClockInterface $clock = null,
        private int $attemptTtlSeconds = 900,
        private ?OrderPayableCheckerInterface $orderPayableChecker = null,
    ) {
    }

    /**
     * Kartı veritabanına veya loglara yazmadan bellekte işler, yönlendirme + taksit doğrulaması yapar
     * ve bankanın 3D Secure yönlendirme form verisini döndürür.
     *
     * @param callable(string, string): string $callbackUrlBuilder (string $attemptToken, string $signature) => mutlak callback URL
     */
    public function initiate3DPayment(
        OrderContext $orderContext,
        #[\SensitiveParameter]
        CardInput $card,
        int $requestedInstallment,
        callable $callbackUrlBuilder,
        ?int $viewportWidthPx = null,
        ?string $preferredPosCode = null,
        ?string $clientIp = null,
    ): ThreeDsFormData {
        $startedAt = hrtime(true);
        $now = $this->clock?->now() ?? new \DateTimeImmutable();

        $binInfo = $this->binResolver->resolve($card->getBin(8));
        $routing = $this->router->route($binInfo, $preferredPosCode);
        $account = $routing->account;
        $adapter = $this->gatewayRegistry->getAdapter($account->provider);

        $rules = $this->accountProvider->getInstallmentRules($account->code);
        $plan = $this->installmentCalculator->calculate(
            $account,
            $binInfo,
            $orderContext->amountMinor,
            $orderContext->currency,
            $rules,
        );

        $selectedOption = $plan->findOption(max(1, $requestedInstallment));
        if (!$selectedOption instanceof InstallmentOption) {
            throw new PosSecurityException(sprintf('Seçilen %d taksit seçeneği bu kart veya tutar için geçerli değil.', $requestedInstallment));
        }

        [$resolvedMode, $fallbackReason] = $this->resolveThreeDsMode($account, $adapter->supportsIframe3ds($account), $viewportWidthPx);

        $attemptId = Uuid::v7()->toRfc4122();
        $bankOrderId = $this->generateBankOrderId($orderContext->orderReference, $attemptId);
        $signature = $this->signatureService->sign(
            $attemptId,
            $orderContext->orderReference,
            $selectedOption->totalAmountMinor,
            $orderContext->currency,
        );

        $attempt = new OdemeDeneme(
            siparisReferansi: $orderContext->orderReference,
            posHesapKodu: $account->code,
            saglayici: $account->provider,
            paraBirimi: $orderContext->currency,
            bazTutarKurus: $orderContext->amountMinor,
            toplamTutarKurus: $selectedOption->totalAmountMinor,
            bankaSiparisNo: $bankOrderId,
            callbackImza: $signature,
            sonGecerlilikTarihi: $now->modify(sprintf('+%d seconds', max(120, $this->attemptTtlSeconds))),
            id: $attemptId,
            olusturulmaTarihi: $now,
            ekVeri: $orderContext->metadata,
        );

        $attempt
            ->setKartAilesi($binInfo->cardFamily)
            ->setKartTipi($binInfo->cardType)
            ->setTicariKart($binInfo->isCommercial)
            ->setMaskeliKartNo($card->getMaskedNumber())
            ->setTaksitSayisi($selectedOption->installmentCount)
            ->setKomisyonTutariKurus($selectedOption->commissionAmountMinor)
            ->setMusteriVadeFarkiKurus($selectedOption->customerFeeMinor)
            ->setVadeFarkiMusteriyeYansitildi($selectedOption->feePassedToCustomer)
            ->setUcDsModu($resolvedMode)
            ->setBasariliDonusUrl($orderContext->successReturnUrl)
            ->setBasarisizDonusUrl($orderContext->failReturnUrl)
            ->setMusteriIp($clientIp ?? $orderContext->customerIp);

        $attempt->ucDsBekliyorOlarakIsaretle($now);
        $this->denemeRepository->save($attempt);

        if ($account->provider->requiresCardOn3DsComplete()) {
            if ($this->ephemeralCardVault === null) {
                throw new PosConfigurationException(sprintf('"%s" bankası 3D tamamlama adımında uçucu şifreli kart kasası (EphemeralCardVault) gerektirir.', $account->provider->label()));
            }
            $this->ephemeralCardVault->store($attempt->getId(), $card);
        }

        $callbackUrl = $callbackUrlBuilder($attempt->getId(), $signature);

        try {
            $formData = $adapter->prepare3DPayment($account, $attempt, $orderContext, $card, $callbackUrl);
        } catch (\Throwable $e) {
            $this->ephemeralCardVault?->purge($attempt->getId());
            $attempt->basarisizOlarakIsaretle('INITIATE_ERROR', $e->getMessage(), $this->clock?->now());
            $this->denemeRepository->flush();

            $this->auditLogger->log(
                posHesapKodu: $account->code,
                saglayici: $account->provider,
                islemTuru: PosLogOperation::INITIATE_3DS,
                basarili: false,
                odemeDenemeId: $attempt->getId(),
                siparisReferansi: $attempt->getSiparisReferansi(),
                tutarKurus: $attempt->getToplamTutarKurus(),
                paraBirimi: $attempt->getParaBirimi(),
                yanitKodu: 'INITIATE_ERROR',
                yanitMesaji: $e->getMessage(),
                maskeliKartNo: $attempt->getMaskeliKartNo(),
                istekVerisi: [
                    'bankaSiparisNo' => $attempt->getBankaSiparisNo(),
                    'taksit' => $attempt->getTaksitSayisi(),
                    'ucDsModu' => $resolvedMode->value,
                    'yonlendirmeNedeni' => $routing->reason,
                ],
                istemciIp: $attempt->getMusteriIp(),
                sureMs: self::elapsedMs($startedAt),
            );

            throw $e;
        }

        $this->auditLogger->log(
            posHesapKodu: $account->code,
            saglayici: $account->provider,
            islemTuru: PosLogOperation::INITIATE_3DS,
            basarili: true,
            odemeDenemeId: $attempt->getId(),
            siparisReferansi: $attempt->getSiparisReferansi(),
            tutarKurus: $attempt->getToplamTutarKurus(),
            paraBirimi: $attempt->getParaBirimi(),
            yanitKodu: 'PENDING_3DS',
            yanitMesaji: '3D Secure yönlendirme verisi hazırlandı.',
            maskeliKartNo: $attempt->getMaskeliKartNo(),
            istekVerisi: [
                'bankaSiparisNo' => $attempt->getBankaSiparisNo(),
                'taksit' => $attempt->getTaksitSayisi(),
                'ucDsModu' => $resolvedMode->value,
                'fallbackNedeni' => $fallbackReason,
                'yonlendirmeNedeni' => $routing->reason,
            ],
            istemciIp: $attempt->getMusteriIp(),
            sureMs: self::elapsedMs($startedAt),
        );

        return new ThreeDsFormData(
            attemptToken: $formData->attemptToken,
            resolvedMode: $resolvedMode,
            gatewayUrl: $formData->gatewayUrl,
            method: $formData->method,
            inputs: $formData->inputs,
            rawHtml: $formData->rawHtml,
            fallbackReason: $fallbackReason,
        );
    }

    /**
     * Session/cookie bağımsız 3D Secure dönüşünü işler.
     * UUID token + HMAC-SHA256 imza doğrulama + dağıtık idempotency kilidi ile çift tahsilatı engeller.
     *
     * @param array<string, mixed> $callbackPayload
     */
    public function handle3DsCallback(
        string $attemptId,
        string $signature,
        array $callbackPayload,
        ?string $clientIp = null,
    ): CallbackHandlingResult {
        $lock = $this->lockFactory?->createLock('liveux_pos_callback_' . hash('sha256', $attemptId), 30.0);
        if ($lock !== null && !$lock->acquire(true)) {
            throw new PosSecurityException('Ödeme işlemi eşzamanlı kilit nedeniyle şu anda işlenemedi.');
        }

        try {
            return $this->processLockedCallback($attemptId, $signature, $callbackPayload, $clientIp);
        } finally {
            $lock?->release();
        }
    }

    /**
     * @param array<string, mixed> $callbackPayload
     */
    private function processLockedCallback(
        string $attemptId,
        string $signature,
        array $callbackPayload,
        ?string $clientIp,
    ): CallbackHandlingResult {
        $startedAt = hrtime(true);
        $now = $this->clock?->now() ?? new \DateTimeImmutable();

        $attempt = $this->denemeRepository->findById($attemptId);
        if (!$attempt instanceof OdemeDeneme) {
            throw new PosSecurityException('Ödeme denemesi bulunamadı veya geçersiz işlem anahtarı.');
        }

        $orderRefBase = str_ends_with($attempt->getSiparisReferansi(), ':KAPORA')
            ? substr($attempt->getSiparisReferansi(), 0, -7)
            : $attempt->getSiparisReferansi();
        $orderLock = $this->lockFactory?->createLock('liveux_pos_order_' . hash('sha256', $orderRefBase), 30.0);
        if ($orderLock !== null && !$orderLock->acquire(true)) {
            throw new PosSecurityException('Sipariş üzerinde eşzamanlı ödeme işlemi devam ediyor.');
        }

        try {
            return $this->processOrderLockedCallback($attempt, $signature, $callbackPayload, $clientIp, $startedAt, $now);
        } finally {
            $orderLock?->release();
        }
    }

    /**
     * @param array<string, mixed> $callbackPayload
     */
    private function processOrderLockedCallback(
        OdemeDeneme $attempt,
        string $signature,
        array $callbackPayload,
        ?string $clientIp,
        int $startedAt,
        \DateTimeImmutable $now,
    ): CallbackHandlingResult {
        $signatureValid = $this->signatureService->verify(
            $signature,
            $attempt->getId(),
            $attempt->getSiparisReferansi(),
            $attempt->getToplamTutarKurus(),
            $attempt->getParaBirimi(),
        ) && hash_equals($attempt->getCallbackImza(), $signature);

        if (!$signatureValid) {
            $this->auditLogger->log(
                posHesapKodu: $attempt->getPosHesapKodu(),
                saglayici: $attempt->getSaglayici(),
                islemTuru: PosLogOperation::CALLBACK_3DS,
                basarili: false,
                odemeDenemeId: $attempt->getId(),
                siparisReferansi: $attempt->getSiparisReferansi(),
                tutarKurus: $attempt->getToplamTutarKurus(),
                paraBirimi: $attempt->getParaBirimi(),
                yanitKodu: 'INVALID_SIGNATURE',
                yanitMesaji: '3D Secure callback HMAC imzası doğrulanamadı.',
                maskeliKartNo: $attempt->getMaskeliKartNo(),
                istekVerisi: $callbackPayload,
                istemciIp: $clientIp,
                sureMs: self::elapsedMs($startedAt),
            );

            throw new PosSecurityException('3D Secure callback güvenlik imzası doğrulanamadı.');
        }

        // Idempotency: Daha önce nihai duruma ulaşmış deneme tekrar provizyona gönderilmez ve çift event fırlatılmaz
        if ($attempt->getDurum()->isFinalForCallback()) {
            $succeeded = $attempt->getDurum() === PaymentAttemptStatus::COMPLETED;

            return new CallbackHandlingResult(
                success: $succeeded,
                idempotentReplay: true,
                attempt: $attempt,
                message: $succeeded
                    ? 'Ödeme işlemi daha önce başarıyla tamamlandı.'
                    : ($attempt->getHataMesaji() ?? 'Ödeme işlemi daha önce başarısız olarak sonuçlandı.'),
                redirectUrl: $succeeded ? $attempt->getBasariliDonusUrl() : $attempt->getBasarisizDonusUrl(),
            );
        }

        if ($attempt->suresiDolduMu($now)) {
            $this->ephemeralCardVault?->purge($attempt->getId());
            $attempt->suresiDolduOlarakIsaretle($now);
            $this->denemeRepository->flush();

            $expiredResult = new PosGatewayResult(
                success: false,
                responseCode: 'EXPIRED',
                errorCode: 'EXPIRED',
                message: '3D Secure doğrulama süresi dolduğu için işlem iptal edildi.',
            );

            $log = $this->auditLogger->log(
                posHesapKodu: $attempt->getPosHesapKodu(),
                saglayici: $attempt->getSaglayici(),
                islemTuru: PosLogOperation::CALLBACK_3DS,
                basarili: false,
                odemeDenemeId: $attempt->getId(),
                siparisReferansi: $attempt->getSiparisReferansi(),
                tutarKurus: $attempt->getToplamTutarKurus(),
                paraBirimi: $attempt->getParaBirimi(),
                yanitKodu: 'EXPIRED',
                yanitMesaji: $expiredResult->message,
                maskeliKartNo: $attempt->getMaskeliKartNo(),
                istekVerisi: $callbackPayload,
                istemciIp: $clientIp,
                sureMs: self::elapsedMs($startedAt),
            );

            $this->eventDispatcher->dispatch(new PosOdemeBasarisizEvent(
                odemeDeneme: $attempt,
                sonuc: $expiredResult,
                islemLog: $log,
                hataMesaji: $expiredResult->message ?? '3D Secure süresi doldu.',
            ));

            return new CallbackHandlingResult(
                success: false,
                idempotentReplay: false,
                attempt: $attempt,
                message: $expiredResult->message ?? '3D Secure doğrulama süresi doldu.',
                redirectUrl: $attempt->getBasarisizDonusUrl(),
            );
        }

        // 3DS banka dönüşünü değişmez günlüğe kaydet
        $this->auditLogger->log(
            posHesapKodu: $attempt->getPosHesapKodu(),
            saglayici: $attempt->getSaglayici(),
            islemTuru: PosLogOperation::CALLBACK_3DS,
            basarili: true,
            odemeDenemeId: $attempt->getId(),
            siparisReferansi: $attempt->getSiparisReferansi(),
            tutarKurus: $attempt->getToplamTutarKurus(),
            paraBirimi: $attempt->getParaBirimi(),
            yanitKodu: 'RECEIVED',
            yanitMesaji: '3D Secure banka dönüşü alındı.',
            maskeliKartNo: $attempt->getMaskeliKartNo(),
            istekVerisi: $callbackPayload,
            istemciIp: $clientIp,
            sureMs: self::elapsedMs($startedAt),
        );

        $account = $this->accountProvider->getAccountByCode($attempt->getPosHesapKodu());
        if (!$account instanceof PosAccountConfig) {
            throw new PosConfigurationException(sprintf('"%s" kodlu POS hesabı bulunamadı.', $attempt->getPosHesapKodu()));
        }

        // PayTR asenkron webhook modelinde tarayıcı merchant_ok_url dönüşü boş GET ile gelebilir; gerçek webhook POST'unu bekle
        if ($account->provider === \LiveUX\PosBundle\Enum\PosProvider::PAYTR && $callbackPayload === []) {
            return new CallbackHandlingResult(
                success: false,
                idempotentReplay: true,
                attempt: $attempt,
                message: 'Ödeme bildirimi PayTR tarafından doğrulanıyor, lütfen bekleyiniz.',
                redirectUrl: $attempt->getBasariliDonusUrl(),
            );
        }

        // İki aşamalı MODEL_3D_SECURE ('3d') geçitlerde finansal çekim henüz yapılmamıştır;
        // müşteri banka ekranındayken sipariş iptal edildiyse veya kardeş deneme tamamlandıysa çekim öncesi durdur.
        if (
            $attempt->getBankaOdemeModeli() === '3d'
            && (
                $this->denemeRepository->hasCompletedAttemptForReference($attempt->getSiparisReferansi(), $attempt->getId())
                || ($this->orderPayableChecker !== null && !$this->orderPayableChecker->isOrderStillPayable($attempt->getSiparisReferansi()))
            )
        ) {
            $this->ephemeralCardVault?->purge($attempt->getId());
            $iptalMesaji = 'Sipariş iptal edildiği veya ödemesi daha önce tamamlandığı için kartınızdan tahsilat yapılmadı.';
            $attempt->basarisizOlarakIsaretle('ORDER_NO_LONGER_PAYABLE', $iptalMesaji, $now);
            $this->denemeRepository->flush();

            $abortedResult = new PosGatewayResult(
                success: false,
                responseCode: 'ORDER_NO_LONGER_PAYABLE',
                errorCode: 'ORDER_NO_LONGER_PAYABLE',
                message: $iptalMesaji,
            );
            $log = $this->auditLogger->log(
                posHesapKodu: $attempt->getPosHesapKodu(),
                saglayici: $attempt->getSaglayici(),
                islemTuru: PosLogOperation::COMPLETE_3DS,
                basarili: false,
                odemeDenemeId: $attempt->getId(),
                siparisReferansi: $attempt->getSiparisReferansi(),
                tutarKurus: $attempt->getToplamTutarKurus(),
                paraBirimi: $attempt->getParaBirimi(),
                yanitKodu: 'ORDER_NO_LONGER_PAYABLE',
                yanitMesaji: $iptalMesaji,
                maskeliKartNo: $attempt->getMaskeliKartNo(),
                istemciIp: $clientIp,
                sureMs: self::elapsedMs($startedAt),
            );
            $this->eventDispatcher->dispatch(new PosOdemeBasarisizEvent(
                odemeDeneme: $attempt,
                sonuc: $abortedResult,
                islemLog: $log,
                hataMesaji: $iptalMesaji,
            ));

            return new CallbackHandlingResult(
                success: false,
                idempotentReplay: false,
                attempt: $attempt,
                message: $iptalMesaji,
                redirectUrl: $attempt->getBasarisizDonusUrl(),
            );
        }

        $adapter = $this->gatewayRegistry->getAdapter($account->provider);
        $ephemeralCard = $account->provider->requiresCardOn3DsComplete()
            ? $this->ephemeralCardVault?->consume($attempt->getId())
            : null;

        try {
            $gatewayResult = $adapter->complete3DPayment($account, $attempt, $callbackPayload, $ephemeralCard);
        } catch (PosGatewayException $e) {
            $gatewayResult = new PosGatewayResult(
                success: false,
                responseCode: $e->gatewayCode ?? 'GATEWAY_ERROR',
                errorCode: $e->gatewayCode ?? 'GATEWAY_ERROR',
                message: $e->getMessage(),
            );
        }

        $completedAt = $this->clock?->now() ?? new \DateTimeImmutable();

        if ($gatewayResult->success) {
            $attempt->tamamlandiOlarakIsaretle(
                bankaUzakSiparisNo: $gatewayResult->remoteOrderId,
                bankaIslemNo: $gatewayResult->transactionId,
                bankaReferansNo: $gatewayResult->refRetNum,
                bankaOnayKodu: $gatewayResult->authCode,
                bankaOdemeModeli: $gatewayResult->paymentModel,
                simdi: $completedAt,
            );
            $this->denemeRepository->flush();

            $log = $this->auditLogger->log(
                posHesapKodu: $attempt->getPosHesapKodu(),
                saglayici: $attempt->getSaglayici(),
                islemTuru: PosLogOperation::COMPLETE_3DS,
                basarili: true,
                odemeDenemeId: $attempt->getId(),
                siparisReferansi: $attempt->getSiparisReferansi(),
                tutarKurus: $attempt->getToplamTutarKurus(),
                paraBirimi: $attempt->getParaBirimi(),
                yanitKodu: $gatewayResult->responseCode ?? '00',
                yanitMesaji: $gatewayResult->message ?? 'Ödeme başarıyla tamamlandı.',
                maskeliKartNo: $attempt->getMaskeliKartNo(),
                yanitVerisi: $gatewayResult->rawResponse,
                istemciIp: $clientIp,
                sureMs: self::elapsedMs($startedAt),
            );

            $this->eventDispatcher->dispatch(new PosOdemeBasariliEvent(
                odemeDeneme: $attempt,
                sonuc: $gatewayResult,
                islemLog: $log,
            ));

            return new CallbackHandlingResult(
                success: true,
                idempotentReplay: false,
                attempt: $attempt,
                message: $gatewayResult->message ?? 'Ödeme başarıyla tamamlandı.',
                redirectUrl: $attempt->getBasariliDonusUrl(),
            );
        }

        $errorMessage = $gatewayResult->message ?? 'Ödeme işlemi banka tarafından reddedildi.';
        $attempt->basarisizOlarakIsaretle($gatewayResult->errorCode ?? $gatewayResult->responseCode, $errorMessage, $completedAt);
        $this->denemeRepository->flush();

        $log = $this->auditLogger->log(
            posHesapKodu: $attempt->getPosHesapKodu(),
            saglayici: $attempt->getSaglayici(),
            islemTuru: PosLogOperation::COMPLETE_3DS,
            basarili: false,
            odemeDenemeId: $attempt->getId(),
            siparisReferansi: $attempt->getSiparisReferansi(),
            tutarKurus: $attempt->getToplamTutarKurus(),
            paraBirimi: $attempt->getParaBirimi(),
            yanitKodu: $gatewayResult->errorCode ?? $gatewayResult->responseCode ?? 'FAILED',
            yanitMesaji: $errorMessage,
            maskeliKartNo: $attempt->getMaskeliKartNo(),
            yanitVerisi: $gatewayResult->rawResponse,
            istemciIp: $clientIp,
            sureMs: self::elapsedMs($startedAt),
        );

        $this->eventDispatcher->dispatch(new PosOdemeBasarisizEvent(
            odemeDeneme: $attempt,
            sonuc: $gatewayResult,
            islemLog: $log,
            hataMesaji: $errorMessage,
        ));

        return new CallbackHandlingResult(
            success: false,
            idempotentReplay: false,
            attempt: $attempt,
            message: $errorMessage,
            redirectUrl: $attempt->getBasarisizDonusUrl(),
        );
    }

    /**
     * @return array{0: ThreeDsMode, 1: ?string}
     */
    private function resolveThreeDsMode(
        PosAccountConfig $account,
        bool $adapterSupportsIframe,
        ?int $viewportWidthPx,
    ): array {
        if ($account->threeDsMode === ThreeDsMode::FULL_PAGE) {
            return [ThreeDsMode::FULL_PAGE, 'POS hesabı tam sayfa 3D Secure modunda yapılandırılmıştır.'];
        }

        if (!$adapterSupportsIframe) {
            return [ThreeDsMode::FULL_PAGE, 'Seçilen banka iframe politikası nedeniyle tam sayfa 3D Secure akışına yönlendirilir.'];
        }

        if ($viewportWidthPx !== null && $viewportWidthPx > 0 && $viewportWidthPx < $account->iframeMobileBreakpointPx) {
            return [ThreeDsMode::FULL_PAGE, 'Dar mobil ekran tespit edildiği için otomatik tam sayfa 3D Secure moduna geçildi.'];
        }

        return [ThreeDsMode::MODAL_IFRAME, null];
    }

    private function generateBankOrderId(string $orderReference, string $attemptId): string
    {
        $cleanRef = preg_replace('/[^A-Za-z0-9]/', '', $orderReference) ?? 'ORD';
        $prefix = strtoupper(substr($cleanRef !== '' ? $cleanRef : 'ORD', 0, 12));
        $suffix = strtoupper(substr(str_replace('-', '', $attemptId), -8));

        return sprintf('%s-%s', $prefix, $suffix);
    }

    private static function elapsedMs(int $startedAtNs): int
    {
        return (int) round((hrtime(true) - $startedAtNs) / 1_000_000);
    }

    /**
     * PayTR sunucudan-sunucuya asenkron bildirim (Bildirim URL) işleyicisi.
     *
     * @param array<string, mixed> $webhookPayload
     */
    public function handlePayTrWebhook(array $webhookPayload, string $clientIp = '127.0.0.1'): CallbackHandlingResult
    {
        $merchantOid = isset($webhookPayload['merchant_oid']) && is_scalar($webhookPayload['merchant_oid'])
            ? trim((string) $webhookPayload['merchant_oid'])
            : '';
        if ($merchantOid === '') {
            throw new PosSecurityException('PayTR bildiriminde merchant_oid eksik.');
        }

        $attempt = $this->denemeRepository->findByBankaSiparisNo($merchantOid);
        if (!$attempt instanceof OdemeDeneme || $attempt->getSaglayici() !== \LiveUX\PosBundle\Enum\PosProvider::PAYTR) {
            throw new PosSecurityException('PayTR bildirimine ait geçerli ödeme denemesi bulunamadı.');
        }

        return $this->handle3DsCallback(
            attemptId: $attempt->getId(),
            signature: $attempt->getCallbackImza(),
            callbackPayload: $webhookPayload,
            clientIp: $clientIp,
        );
    }
}
