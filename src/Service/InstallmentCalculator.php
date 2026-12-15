<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Service;

use LiveUX\PosBundle\Enum\CardType;
use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Model\BinInfo;
use LiveUX\PosBundle\Model\InstallmentOption;
use LiveUX\PosBundle\Model\InstallmentPlan;
use LiveUX\PosBundle\Model\InstallmentRuleConfig;
use LiveUX\PosBundle\Model\PosAccountConfig;

/**
 * Kuruş (int minor unit) hassasiyetli taksit, vade farkı ve B2B ticari kart hesaplama motoru.
 * Float yuvarlama hatalarını önlemek için tam sayı tabanlı yarım yukarı (half-up) yuvarlama uygular.
 */
final readonly class InstallmentCalculator
{
    public function __construct(
        private bool $globalInstallmentsEnabled = true,
        private bool $globalCommercialInstallmentsEnabled = true,
    ) {
    }

    /**
     * @param list<InstallmentRuleConfig> $rules
     */
    public function calculate(
        PosAccountConfig $account,
        BinInfo $binInfo,
        int $baseAmountMinor,
        Currency $currency,
        array $rules,
    ): InstallmentPlan {
        if ($baseAmountMinor <= 0) {
            throw new \InvalidArgumentException('Taksit hesaplaması için tutar sıfırdan büyük olmalıdır.');
        }

        $singlePayment = new InstallmentOption(
            installmentCount: 1,
            currency: $currency,
            baseAmountMinor: $baseAmountMinor,
            commissionRate: '0.0000',
            commissionAmountMinor: 0,
            customerFeeMinor: 0,
            merchantFeeMinor: 0,
            totalAmountMinor: $baseAmountMinor,
            monthlyAmountMinor: $baseAmountMinor,
            feePassedToCustomer: false,
            commercialRuleApplied: false,
        );

        // 1. Genel veya POS bazlı taksit kapalı mı?
        if (!$this->globalInstallmentsEnabled || !$account->installmentsEnabled) {
            return new InstallmentPlan(
                posAccountCode: $account->code,
                posAccountName: $account->name,
                currency: $currency,
                baseAmountMinor: $baseAmountMinor,
                installmentsAvailable: false,
                unavailableReason: 'Bu ödeme kanalı için taksit seçeneği kapalıdır.',
                options: [$singlePayment],
            );
        }

        // 2. Banka kartı (DEBIT) veya ön ödemeli kartlarda taksit kapalıdır
        if ($binInfo->cardType === CardType::DEBIT || $binInfo->cardType === CardType::PREPAID) {
            return new InstallmentPlan(
                posAccountCode: $account->code,
                posAccountName: $account->name,
                currency: $currency,
                baseAmountMinor: $baseAmountMinor,
                installmentsAvailable: false,
                unavailableReason: 'Banka kartı (Debit) ve ön ödemeli kartlarda yalnızca tek çekim yapılabilir.',
                options: [$singlePayment],
            );
        }

        // 3. Minimum taksit tutarı kontrolü
        if ($baseAmountMinor < $account->minInstallmentAmountMinor) {
            $minFormatted = number_format($account->minInstallmentAmountMinor / 100, 2, ',', '.');

            return new InstallmentPlan(
                posAccountCode: $account->code,
                posAccountName: $account->name,
                currency: $currency,
                baseAmountMinor: $baseAmountMinor,
                installmentsAvailable: false,
                unavailableReason: sprintf('Taksitli ödeme için minimum sepet tutarı %s %s olmalıdır.', $minFormatted, $currency->symbol()),
                options: [$singlePayment],
            );
        }

        // 4. Ticari kart (B2B Commercial) taksit kural kontrolü
        if ($binInfo->isCommercial && (!$this->globalCommercialInstallmentsEnabled || !$account->commercialInstallmentEnabled)) {
            return new InstallmentPlan(
                posAccountCode: $account->code,
                posAccountName: $account->name,
                currency: $currency,
                baseAmountMinor: $baseAmountMinor,
                installmentsAvailable: false,
                unavailableReason: 'Ticari kartlar için taksit seçeneği bu POS hesabında etkin değildir.',
                options: [$singlePayment],
            );
        }

        // 5. Geçerli kuralları taksit sayısına göre grupla (ticari kartlarda sadeceTicari kuralı önceliklidir)
        /** @var array<int, InstallmentRuleConfig> $selectedByCount */
        $selectedByCount = [];
        foreach ($rules as $rule) {
            if (!$rule->active || $rule->installmentCount < 2) {
                continue;
            }

            if ($rule->minAmountMinor !== null && $baseAmountMinor < $rule->minAmountMinor) {
                continue;
            }

            if ($rule->maxAmountMinor !== null && $baseAmountMinor > $rule->maxAmountMinor) {
                continue;
            }

            if ($binInfo->isCommercial) {
                if (!$rule->allowCommercial && !$rule->commercialOnly) {
                    continue;
                }
                $existing = $selectedByCount[$rule->installmentCount] ?? null;
                if ($existing === null || ($rule->commercialOnly && !$existing->commercialOnly)) {
                    $selectedByCount[$rule->installmentCount] = $rule;
                }
            } else {
                if ($rule->commercialOnly || !$rule->allowIndividual) {
                    continue;
                }
                if (!isset($selectedByCount[$rule->installmentCount])) {
                    $selectedByCount[$rule->installmentCount] = $rule;
                }
            }
        }

        ksort($selectedByCount);

        $options = [$singlePayment];
        foreach ($selectedByCount as $rule) {
            $commissionMinor = self::calculateCommissionMinor($baseAmountMinor, $rule->commissionRate);
            $passToCustomer = $rule->passCommissionToCustomerOverride ?? $account->passCommissionToCustomer;

            $customerFeeMinor = $passToCustomer ? $commissionMinor : 0;
            $merchantFeeMinor = $passToCustomer ? 0 : $commissionMinor;
            $totalMinor = $baseAmountMinor + $customerFeeMinor;
            $monthlyMinor = (int) intdiv(($totalMinor * 2) + $rule->installmentCount, $rule->installmentCount * 2);

            $options[] = new InstallmentOption(
                installmentCount: $rule->installmentCount,
                currency: $currency,
                baseAmountMinor: $baseAmountMinor,
                commissionRate: self::normalizeRate($rule->commissionRate),
                commissionAmountMinor: $commissionMinor,
                customerFeeMinor: $customerFeeMinor,
                merchantFeeMinor: $merchantFeeMinor,
                totalAmountMinor: $totalMinor,
                monthlyAmountMinor: $monthlyMinor,
                feePassedToCustomer: $passToCustomer,
                commercialRuleApplied: $binInfo->isCommercial && $rule->commercialOnly,
            );
        }

        return new InstallmentPlan(
            posAccountCode: $account->code,
            posAccountName: $account->name,
            currency: $currency,
            baseAmountMinor: $baseAmountMinor,
            installmentsAvailable: count($options) > 1,
            unavailableReason: count($options) > 1 ? null : 'Bu kart ve tutar için tanımlı aktif taksit seçeneği bulunmamaktadır.',
            options: $options,
        );
    }

    /**
     * Yüzde oranını 10.000 ölçekli tam sayıya çevirerek float hatasız komisyon kuruşu hesaplar.
     * Örnek: 10000 kuruş (100 TL) * %2.4500 -> (10000 * 24500 + 500000) / 1000000 = 245 kuruş (2,45 TL).
     */
    public static function calculateCommissionMinor(int $baseAmountMinor, string $ratePercent): int
    {
        $normalized = self::normalizeRate($ratePercent);
        [$intPart, $decPart] = explode('.', $normalized);
        $rateScaled = ((int) $intPart * 10000) + (int) $decPart;

        if ($rateScaled <= 0) {
            return 0;
        }

        return (int) intdiv(($baseAmountMinor * $rateScaled) + 500000, 1000000);
    }

    private static function normalizeRate(string $rate): string
    {
        $clean = str_replace(',', '.', trim($rate));
        if (!is_numeric($clean)) {
            return '0.0000';
        }

        return number_format(max(0.0, (float) $clean), 4, '.', '');
    }
}
