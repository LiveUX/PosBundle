<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

use LiveUX\PosBundle\Enum\Currency;

/**
 * Tek bir taksit seçeneğinin kuruş (minor unit) hassasiyetli hesap sonucu.
 */
final readonly class InstallmentOption
{
    public function __construct(
        public int $installmentCount,
        public Currency $currency,
        public int $baseAmountMinor,
        public string $commissionRate,
        public int $commissionAmountMinor,
        public int $customerFeeMinor,
        public int $merchantFeeMinor,
        public int $totalAmountMinor,
        public int $monthlyAmountMinor,
        public bool $feePassedToCustomer,
        public bool $commercialRuleApplied = false,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'installmentCount' => $this->installmentCount,
            'currency' => $this->currency->value,
            'currencySymbol' => $this->currency->symbol(),
            'baseAmountMinor' => $this->baseAmountMinor,
            'commissionRate' => $this->commissionRate,
            'commissionAmountMinor' => $this->commissionAmountMinor,
            'customerFeeMinor' => $this->customerFeeMinor,
            'merchantFeeMinor' => $this->merchantFeeMinor,
            'totalAmountMinor' => $this->totalAmountMinor,
            'monthlyAmountMinor' => $this->monthlyAmountMinor,
            'feePassedToCustomer' => $this->feePassedToCustomer,
            'commercialRuleApplied' => $this->commercialRuleApplied,
        ];
    }
}
