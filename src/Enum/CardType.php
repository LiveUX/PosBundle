<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * Kart tipi sınıflandırması (taksit kuralı ve yönlendirme için).
 */
enum CardType: string
{
    case CREDIT = 'CREDIT';
    case DEBIT = 'DEBIT';
    case PREPAID = 'PREPAID';
    case UNKNOWN = 'UNKNOWN';

    public function label(): string
    {
        return match ($this) {
            self::CREDIT => 'Kredi Kartı',
            self::DEBIT => 'Banka Kartı (Debit)',
            self::PREPAID => 'Ön Ödemeli Kart',
            self::UNKNOWN => 'Bilinmiyor',
        };
    }

    public function supportsInstallment(): bool
    {
        return $this === self::CREDIT;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
