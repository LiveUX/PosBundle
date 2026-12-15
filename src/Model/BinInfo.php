<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Enum\CardFamily;
use LiveUX\PosBundle\Enum\CardType;

/**
 * BIN çözümleme sonucu (6 veya 8 haneli kart öneki bilgisi).
 */
final readonly class BinInfo
{
    public function __construct(
        public string $bin,
        public ?string $bankCode,
        public ?string $bankName,
        public CardFamily $cardFamily,
        public CardType $cardType,
        public CardBrand $cardBrand,
        public bool $isCommercial,
        public string $countryCode = 'TR',
        public string $source = 'yerel',
        public bool $matched = true,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'bin' => $this->bin,
            'bankCode' => $this->bankCode,
            'bankName' => $this->bankName,
            'cardFamily' => $this->cardFamily->value,
            'cardFamilyLabel' => $this->cardFamily->label(),
            'cardType' => $this->cardType->value,
            'cardTypeLabel' => $this->cardType->label(),
            'cardBrand' => $this->cardBrand->value,
            'cardBrandLabel' => $this->cardBrand->label(),
            'isCommercial' => $this->isCommercial,
            'countryCode' => $this->countryCode,
            'source' => $this->source,
            'matched' => $this->matched,
        ];
    }
}
