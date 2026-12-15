<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * Kart şeması (markası).
 */
enum CardBrand: string
{
    case VISA = 'VISA';
    case MASTERCARD = 'MASTERCARD';
    case TROY = 'TROY';
    case AMEX = 'AMEX';
    case OTHER = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::VISA => 'Visa',
            self::MASTERCARD => 'Mastercard',
            self::TROY => 'TROY',
            self::AMEX => 'American Express',
            self::OTHER => 'Diğer',
        };
    }

    public static function detectFromBin(string $digits): self
    {
        if ($digits === '') {
            return self::OTHER;
        }

        if (str_starts_with($digits, '9792') || str_starts_with($digits, '6500') || str_starts_with($digits, '6501') || str_starts_with($digits, '6504') || str_starts_with($digits, '6509')) {
            return self::TROY;
        }

        if (str_starts_with($digits, '4')) {
            return self::VISA;
        }

        if (str_starts_with($digits, '34') || str_starts_with($digits, '37')) {
            return self::AMEX;
        }

        $prefix2 = (int) substr($digits, 0, 2);
        $prefix4 = strlen($digits) >= 4 ? (int) substr($digits, 0, 4) : 0;
        if (($prefix2 >= 51 && $prefix2 <= 55) || ($prefix4 >= 2221 && $prefix4 <= 2720)) {
            return self::MASTERCARD;
        }

        return self::OTHER;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
