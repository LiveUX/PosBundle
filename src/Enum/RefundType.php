<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * İptal ve iade işlem türleri.
 */
enum RefundType: string
{
    case VOID = 'void';
    case FULL_REFUND = 'full_refund';
    case PARTIAL_REFUND = 'partial_refund';

    public function label(): string
    {
        return match ($this) {
            self::VOID => 'Aynı Gün İptal (Void)',
            self::FULL_REFUND => 'Tam İade',
            self::PARTIAL_REFUND => 'Kısmi İade',
        };
    }

    public function toLogOperation(): PosLogOperation
    {
        return match ($this) {
            self::VOID => PosLogOperation::VOID,
            self::FULL_REFUND => PosLogOperation::REFUND,
            self::PARTIAL_REFUND => PosLogOperation::PARTIAL_REFUND,
        };
    }
}
