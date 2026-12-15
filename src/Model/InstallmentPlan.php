<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

use LiveUX\PosBundle\Enum\Currency;

/**
 * Kart ve POS eşleşmesi için kullanılabilir tüm taksit seçenekleri listesi.
 */
final readonly class InstallmentPlan
{
    /**
     * @param list<InstallmentOption> $options
     */
    public function __construct(
        public string $posAccountCode,
        public string $posAccountName,
        public Currency $currency,
        public int $baseAmountMinor,
        public bool $installmentsAvailable,
        public ?string $unavailableReason,
        public array $options,
    ) {
    }

    public function findOption(int $installmentCount): ?InstallmentOption
    {
        foreach ($this->options as $option) {
            if ($option->installmentCount === $installmentCount) {
                return $option;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'posAccountCode' => $this->posAccountCode,
            'posAccountName' => $this->posAccountName,
            'currency' => $this->currency->value,
            'baseAmountMinor' => $this->baseAmountMinor,
            'installmentsAvailable' => $this->installmentsAvailable,
            'unavailableReason' => $this->unavailableReason,
            'options' => array_map(static fn (InstallmentOption $o): array => $o->toArray(), $this->options),
        ];
    }
}
