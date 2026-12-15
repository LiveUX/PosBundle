<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

/**
 * Tek bir taksit kuralının çalışma zamanı modeli.
 */
final readonly class InstallmentRuleConfig
{
    public function __construct(
        public int $installmentCount,
        public string $commissionRate,
        public ?int $minAmountMinor = null,
        public ?int $maxAmountMinor = null,
        public bool $allowIndividual = true,
        public bool $allowCommercial = true,
        public bool $commercialOnly = false,
        public ?bool $passCommissionToCustomerOverride = null,
        public bool $active = true,
    ) {
    }
}
