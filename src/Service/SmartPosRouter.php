<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Contract\PosAccountProviderInterface;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Exception\PosRoutingException;
use LiveUX\PosBundle\Model\BinInfo;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosRoutingDecision;
use LiveUX\PosBundle\Profiler\PosProfilerRecorder;

/**
 * Akıllı BIN yönlendirme motoru:
 * 1) Açık POS seçimi varsa onu kullanır.
 * 2) Kart ailesine (Bonus, World, Maximum, Axess, Paraf, CardFinans, Sağlam Kart vb.)
 *    tanımlı aktif banka POS'una yönlendirir (%0 aracı komisyonlu doğrudan bankalara öncelik verir).
 * 3) Kart ailesi eşleşmezse banka kodu (TCMB EFT kodu) eşleşmesine bakar.
 * 4) Eşleşme yoksa tanımlı varsayılan yedek (fallback) POS hesabına yönlendirir.
 */
final readonly class SmartPosRouter
{
    public function __construct(
        private PosAccountProviderInterface $accountProvider,
        private ?PosProfilerRecorder $profilerRecorder = null,
    ) {
    }

    public function route(BinInfo $binInfo, ?string $preferredPosCode = null): PosRoutingDecision
    {
        $activeAccounts = array_values(array_filter(
            $this->accountProvider->getActiveAccounts(),
            static fn (PosAccountConfig $a): bool => $a->active,
        ));

        if ($activeAccounts === []) {
            throw new PosRoutingException('Ödeme yönlendirmesi için aktif bir Sanal POS hesabı bulunamadı.');
        }

        // 1. Açık POS tercihi
        if ($preferredPosCode !== null && trim($preferredPosCode) !== '') {
            $normalized = strtolower(trim($preferredPosCode));
            foreach ($activeAccounts as $account) {
                if (strtolower($account->code) === $normalized) {
                    return $this->finalize($account, $binInfo, PosRoutingDecision::REASON_EXPLICIT, false);
                }
            }

            throw new PosRoutingException(sprintf('İstenen "%s" kodlu POS hesabı aktif değil veya bulunamadı.', $preferredPosCode));
        }

        // 2. Kart ailesi eşleşmesi (doğrudan banka öncelikli, ardından priority DESC)
        if ($binInfo->cardFamily !== CardFamily::OTHER) {
            $familyMatches = array_values(array_filter(
                $activeAccounts,
                static fn (PosAccountConfig $a): bool => $a->cardFamily === $binInfo->cardFamily,
            ));

            if ($familyMatches !== []) {
                $selected = $this->pickHighestPriority($familyMatches);

                return $this->finalize($selected, $binInfo, PosRoutingDecision::REASON_CARD_FAMILY, false);
            }
        }

        // 3. Banka kodu (TCMB) eşleşmesi
        if ($binInfo->bankCode !== null && $binInfo->bankCode !== '') {
            $bankMatches = array_values(array_filter(
                $activeAccounts,
                static fn (PosAccountConfig $a): bool => $a->bankCode === $binInfo->bankCode,
            ));

            if ($bankMatches !== []) {
                $selected = $this->pickHighestPriority($bankMatches);

                return $this->finalize($selected, $binInfo, PosRoutingDecision::REASON_BANK_CODE, false);
            }
        }

        // 4. Varsayılan yedek (fallback) POS hesabı
        $fallbacks = array_values(array_filter(
            $activeAccounts,
            static fn (PosAccountConfig $a): bool => $a->defaultFallback,
        ));

        if ($fallbacks !== []) {
            $selected = $this->pickHighestPriority($fallbacks);

            return $this->finalize($selected, $binInfo, PosRoutingDecision::REASON_DEFAULT_FALLBACK, true);
        }

        throw new PosRoutingException(sprintf('"%s" kart ailesi için tanımlı banka POS\'u bulunamadı ve varsayılan yedek (fallback) POS hesabı ayarlanmamış.', $binInfo->cardFamily->label()));
    }

    /**
     * @param non-empty-list<PosAccountConfig> $candidates
     */
    private function pickHighestPriority(array $candidates): PosAccountConfig
    {
        usort($candidates, static function (PosAccountConfig $a, PosAccountConfig $b): int {
            if ($a->priority !== $b->priority) {
                return $b->priority <=> $a->priority;
            }

            // Aynı öncelikte %0 komisyonlu doğrudan banka POS'unu aracı POS'a tercih et
            $aDirect = $a->provider->isDirectBank() ? 1 : 0;
            $bDirect = $b->provider->isDirectBank() ? 1 : 0;
            if ($aDirect !== $bDirect) {
                return $bDirect <=> $aDirect;
            }

            return strcmp($a->code, $b->code);
        });

        return $candidates[0];
    }

    private function finalize(
        PosAccountConfig $account,
        BinInfo $binInfo,
        string $reason,
        bool $usedFallback,
    ): PosRoutingDecision {
        $decision = new PosRoutingDecision(
            account: $account,
            binInfo: $binInfo,
            reason: $reason,
            usedFallback: $usedFallback,
        );

        $this->profilerRecorder?->record(
            'yonlendirme',
            sprintf('%s (%s) -> %s', $account->name, $account->provider->label(), $reason),
            true,
            0,
            [
                'posKodu' => $account->code,
                'saglayici' => $account->provider->value,
                'dogrudanBanka' => $account->provider->isDirectBank(),
                'yedekKullanildi' => $usedFallback,
                'neden' => $reason,
            ],
        );

        return $decision;
    }
}
