<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * Değişmez PosIslemLog hareket türleri.
 */
enum PosLogOperation: string
{
    case INITIATE_3DS = 'initiate_3ds';
    case CALLBACK_3DS = 'callback_3ds';
    case COMPLETE_3DS = 'complete_3ds';
    case VOID = 'void';
    case REFUND = 'refund';
    case PARTIAL_REFUND = 'partial_refund';
    case STATUS_QUERY = 'status_query';
    case CONNECTION_TEST = 'connection_test';

    public function label(): string
    {
        return match ($this) {
            self::INITIATE_3DS => '3DS Başlatma',
            self::CALLBACK_3DS => '3DS Banka Dönüşü',
            self::COMPLETE_3DS => '3DS Provizyon Tamamlama',
            self::VOID => 'Aynı Gün İptal (Void)',
            self::REFUND => 'Tam İade',
            self::PARTIAL_REFUND => 'Kısmi İade',
            self::STATUS_QUERY => 'İşlem Durum Sorgulama',
            self::CONNECTION_TEST => 'Bağlantı Testi',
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
