<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Enum\RefundType;
use LiveUX\PosBundle\Event\PosIadeTamamlandiEvent;
use LiveUX\PosBundle\Exception\PosConfigurationException;
use LiveUX\PosBundle\Exception\PosRefundException;
use LiveUX\PosBundle\Exception\PosSecurityException;
use LiveUX\PosBundle\Gateway\PosGatewayRegistry;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\TransactionResult;
use LiveUX\PosBundle\Repository\OdemeDenemeRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Tek tıkla aynı gün iptal (Void), gün sonu sonrası Tam İade ve Kısmi İade yöneticisi.
 */
final readonly class PosTransactionManager
{
    public function __construct(
        private PosAccountProviderInterface $accountProvider,
        private PosGatewayRegistry $gatewayRegistry,
        private OdemeDenemeRepository $denemeRepository,
        private PosAuditLogger $auditLogger,
        private EventDispatcherInterface $eventDispatcher,
        private ?LockFactory $lockFactory = null,
        private ?ClockInterface $clock = null,
        private string $settlementTimezone = 'Europe/Istanbul',
        private string $settlementCutoffTime = '23:55',
    ) {
    }

    /**
     * İşlem aynı gün sonu içinde ve tam tutarlıysa otomatik Void (İptal),
     * gün sonu geçtiyse veya kısmi tutar girildiyse Refund / Partial Refund çalıştırır.
     */
    public function cancelOrRefund(
        OdemeDeneme $attempt,
        ?int $amountMinor = null,
        ?string $reason = null,
        string $clientIp = '127.0.0.1',
    ): TransactionResult {
        $isFullReversal = $amountMinor === null || $amountMinor === $attempt->getToplamTutarKurus();
        // PayTR tekil Refund API kullandığı (Void/Cancel desteklemediği) için aynı gün bile doğrudan refund() çalıştırılır
        if (
            $isFullReversal
            && $attempt->getSaglayici() !== PosProvider::PAYTR
            && $attempt->getIadeEdilenTutarKurus() === 0
            && $this->isSameSettlementDay($attempt)
        ) {
            return $this->void($attempt, $reason, $clientIp);
        }

        return $this->refund($attempt, $amountMinor, $reason, $clientIp);
    }

    /**
     * Aynı gün iptal (Void) işlemi.
     */
    public function void(
        OdemeDeneme $attempt,
        ?string $reason = null,
        string $clientIp = '127.0.0.1',
    ): TransactionResult {
        return $this->withAttemptLock($attempt->getId(), function () use ($attempt, $reason, $clientIp): TransactionResult {
            if (!$attempt->getDurum()->isVoidable() || $attempt->getIadeEdilenTutarKurus() > 0) {
                throw new PosRefundException('Bu işlem aynı gün iptal (Void) için uygun durumda değil.');
            }

            $startedAt = hrtime(true);
            $account = $this->requireAccount($attempt);
            $adapter = $this->gatewayRegistry->getAdapter($account->provider);

            $gatewayResult = $adapter->cancel($account, $attempt, $clientIp);
            $processedMinor = $attempt->getToplamTutarKurus();

            if ($gatewayResult->success) {
                $attempt->iptalOlarakIsaretle($this->now());
                $this->denemeRepository->flush();
            }

            $log = $this->auditLogger->log(
                posHesapKodu: $attempt->getPosHesapKodu(),
                saglayici: $attempt->getSaglayici(),
                islemTuru: RefundType::VOID->toLogOperation(),
                basarili: $gatewayResult->success,
                odemeDenemeId: $attempt->getId(),
                siparisReferansi: $attempt->getSiparisReferansi(),
                tutarKurus: $processedMinor,
                paraBirimi: $attempt->getParaBirimi(),
                yanitKodu: $gatewayResult->responseCode ?? $gatewayResult->errorCode,
                yanitMesaji: $gatewayResult->message,
                maskeliKartNo: $attempt->getMaskeliKartNo(),
                istekVerisi: ['neden' => $reason, 'bankaSiparisNo' => $attempt->getBankaSiparisNo()],
                yanitVerisi: $gatewayResult->rawResponse,
                istemciIp: $clientIp,
                sureMs: self::elapsedMs($startedAt),
            );

            if ($gatewayResult->success) {
                $this->eventDispatcher->dispatch(new PosIadeTamamlandiEvent(
                    odemeDeneme: $attempt,
                    iadeTipi: RefundType::VOID,
                    iadeTutariKurus: $processedMinor,
                    kalanIadeEdilebilirKurus: 0,
                    sonuc: $gatewayResult,
                    islemLog: $log,
                ));
            }

            return new TransactionResult(
                success: $gatewayResult->success,
                refundType: RefundType::VOID,
                processedAmountMinor: $gatewayResult->success ? $processedMinor : 0,
                remainingRefundableMinor: $attempt->kalanIadeEdilebilirTutarKurus(),
                attempt: $attempt,
                log: $log,
                gatewayResult: $gatewayResult,
            );
        });
    }

    /**
     * Tam İade veya Kısmi İade (Partial Refund) işlemi.
     */
    public function refund(
        OdemeDeneme $attempt,
        ?int $amountMinor = null,
        ?string $reason = null,
        string $clientIp = '127.0.0.1',
    ): TransactionResult {
        return $this->withAttemptLock($attempt->getId(), function () use ($attempt, $amountMinor, $reason, $clientIp): TransactionResult {
            if (!$attempt->getDurum()->isRefundable()) {
                throw new PosRefundException('Bu işlem iade için uygun durumda değil.');
            }

            $refundable = $attempt->kalanIadeEdilebilirTutarKurus();
            $targetMinor = $amountMinor ?? $refundable;

            if ($targetMinor <= 0) {
                throw new PosRefundException('İade tutarı sıfırdan büyük olmalıdır.');
            }

            if ($targetMinor > $refundable) {
                throw new PosRefundException(sprintf('İade edilmek istenen tutar (%s %s), kalan iade edilebilir tutarı (%s %s) aşıyor.', number_format($targetMinor / 100, 2, ',', '.'), $attempt->getParaBirimi()->value, number_format($refundable / 100, 2, ',', '.'), $attempt->getParaBirimi()->value));
            }

            $refundType = ($targetMinor < $attempt->getToplamTutarKurus())
                ? RefundType::PARTIAL_REFUND
                : RefundType::FULL_REFUND;

            $startedAt = hrtime(true);
            $account = $this->requireAccount($attempt);
            $adapter = $this->gatewayRegistry->getAdapter($account->provider);

            $gatewayResult = $adapter->refund($account, $attempt, $targetMinor, $clientIp);

            if ($gatewayResult->success) {
                $attempt->iadeKaydet($targetMinor, $this->now());
                $this->denemeRepository->flush();
            }

            $remaining = $attempt->kalanIadeEdilebilirTutarKurus();
            $log = $this->auditLogger->log(
                posHesapKodu: $attempt->getPosHesapKodu(),
                saglayici: $attempt->getSaglayici(),
                islemTuru: $refundType->toLogOperation(),
                basarili: $gatewayResult->success,
                odemeDenemeId: $attempt->getId(),
                siparisReferansi: $attempt->getSiparisReferansi(),
                tutarKurus: $targetMinor,
                paraBirimi: $attempt->getParaBirimi(),
                yanitKodu: $gatewayResult->responseCode ?? $gatewayResult->errorCode,
                yanitMesaji: $gatewayResult->message,
                maskeliKartNo: $attempt->getMaskeliKartNo(),
                istekVerisi: [
                    'neden' => $reason,
                    'iadeTipi' => $refundType->value,
                    'tutarKurus' => $targetMinor,
                    'bankaSiparisNo' => $attempt->getBankaSiparisNo(),
                ],
                yanitVerisi: $gatewayResult->rawResponse,
                istemciIp: $clientIp,
                sureMs: self::elapsedMs($startedAt),
            );

            if ($gatewayResult->success) {
                $this->eventDispatcher->dispatch(new PosIadeTamamlandiEvent(
                    odemeDeneme: $attempt,
                    iadeTipi: $refundType,
                    iadeTutariKurus: $targetMinor,
                    kalanIadeEdilebilirKurus: $remaining,
                    sonuc: $gatewayResult,
                    islemLog: $log,
                ));
            }

            return new TransactionResult(
                success: $gatewayResult->success,
                refundType: $refundType,
                processedAmountMinor: $gatewayResult->success ? $targetMinor : 0,
                remainingRefundableMinor: $remaining,
                attempt: $attempt,
                log: $log,
                gatewayResult: $gatewayResult,
            );
        });
    }

    public function isSameSettlementDay(OdemeDeneme $attempt): bool
    {
        $completedAt = $attempt->getTamamlanmaTarihi();
        if ($completedAt === null) {
            return false;
        }

        $tz = new \DateTimeZone($this->settlementTimezone);
        $nowLocal = $this->now()->setTimezone($tz);
        $completedLocal = $completedAt->setTimezone($tz);

        if ($completedLocal->format('Y-m-d') !== $nowLocal->format('Y-m-d')) {
            return false;
        }

        return $nowLocal->format('H:i') < $this->settlementCutoffTime;
    }

    private function requireAccount(OdemeDeneme $attempt): PosAccountConfig
    {
        $account = $this->accountProvider->getAccountByCode($attempt->getPosHesapKodu());
        if (!$account instanceof PosAccountConfig) {
            throw new PosConfigurationException(sprintf('"%s" kodlu POS hesabı bulunamadı.', $attempt->getPosHesapKodu()));
        }

        return $account;
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private function withAttemptLock(string $attemptId, callable $callback): mixed
    {
        $lock = $this->lockFactory?->createLock('liveux_pos_tx_' . hash('sha256', $attemptId), 30.0);
        if ($lock !== null && !$lock->acquire(true)) {
            throw new PosSecurityException('Aynı işlem üzerinde eşzamanlı bir iptal veya iade isteği sürüyor.');
        }

        try {
            return $callback();
        } finally {
            $lock?->release();
        }
    }

    private function now(): \DateTimeImmutable
    {
        return $this->clock?->now() ?? new \DateTimeImmutable();
    }

    private static function elapsedMs(int $startedAtNs): int
    {
        return (int) round((hrtime(true) - $startedAtNs) / 1_000_000);
    }
}
