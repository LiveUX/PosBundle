<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * Ödeme denemesi yaşam döngüsü durumları.
 */
enum PaymentAttemptStatus: string
{
    case INITIATED = 'initiated';
    case PENDING_3DS = 'pending_3ds';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
    case PARTIALLY_REFUNDED = 'partially_refunded';
    case REFUNDED = 'refunded';
    case EXPIRED = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::INITIATED => 'Başlatıldı',
            self::PENDING_3DS => '3D Doğrulama Bekleniyor',
            self::COMPLETED => 'Tamamlandı',
            self::FAILED => 'Başarısız',
            self::CANCELLED => 'İptal Edildi (Void)',
            self::PARTIALLY_REFUNDED => 'Kısmi İade Edildi',
            self::REFUNDED => 'Tam İade Edildi',
            self::EXPIRED => 'Süresi Doldu',
        };
    }

    public function isFinalForCallback(): bool
    {
        return match ($this) {
            self::COMPLETED, self::FAILED, self::CANCELLED, self::PARTIALLY_REFUNDED, self::REFUNDED, self::EXPIRED => true,
            self::INITIATED, self::PENDING_3DS => false,
        };
    }

    public function isRefundable(): bool
    {
        return $this === self::COMPLETED || $this === self::PARTIALLY_REFUNDED;
    }

    public function isVoidable(): bool
    {
        return $this === self::COMPLETED;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
