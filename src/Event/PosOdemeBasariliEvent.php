<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Event;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Entity\PosIslemLog;
use LiveUX\PosBundle\Model\PosGatewayResult;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Sanal POS ödemesi başarıyla tamamlandığında fırlatılan Symfony olayı.
 */
final class PosOdemeBasariliEvent extends Event
{
    public function __construct(
        public readonly OdemeDeneme $odemeDeneme,
        public readonly PosGatewayResult $sonuc,
        public readonly PosIslemLog $islemLog,
    ) {
    }
}
