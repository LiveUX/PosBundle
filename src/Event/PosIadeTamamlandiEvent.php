<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Event;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Entity\PosIslemLog;
use LiveUX\PosBundle\Enum\RefundType;
use LiveUX\PosBundle\Model\PosGatewayResult;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Aynı gün iptal (Void), tam iade veya kısmi iade tamamlandığında fırlatılan Symfony olayı.
 */
final class PosIadeTamamlandiEvent extends Event
{
    public function __construct(
        public readonly OdemeDeneme $odemeDeneme,
        public readonly RefundType $iadeTipi,
        public readonly int $iadeTutariKurus,
        public readonly int $kalanIadeEdilebilirKurus,
        public readonly PosGatewayResult $sonuc,
        public readonly PosIslemLog $islemLog,
    ) {
    }
}
