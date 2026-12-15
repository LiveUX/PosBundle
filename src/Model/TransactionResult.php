<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Entity\PosIslemLog;
use LiveUX\PosBundle\Enum\RefundType;

/**
 * İptal (Void), tam iade veya kısmi iade işlem çıktısı.
 */
final readonly class TransactionResult
{
    public function __construct(
        public bool $success,
        public RefundType $refundType,
        public int $processedAmountMinor,
        public int $remainingRefundableMinor,
        public OdemeDeneme $attempt,
        public PosIslemLog $log,
        public PosGatewayResult $gatewayResult,
    ) {
    }
}
