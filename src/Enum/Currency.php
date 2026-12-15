<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * Desteklenen para birimleri (ISO-4217).
 */
enum Currency: string
{
    case TRY = 'TRY';
    case USD = 'USD';
    case EUR = 'EUR';
    case GBP = 'GBP';

    public function numericCode(): string
    {
        return match ($this) {
            self::TRY => '949',
            self::USD => '840',
            self::EUR => '978',
            self::GBP => '826',
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::TRY => '₺',
            self::USD => '$',
            self::EUR => '€',
            self::GBP => '£',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::TRY => 'Türk Lirası (TRY)',
            self::USD => 'ABD Doları (USD)',
            self::EUR => 'Euro (EUR)',
            self::GBP => 'İngiliz Sterlini (GBP)',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
