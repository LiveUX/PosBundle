<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Event;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Entity\PosIslemLog;
use LiveUX\PosBundle\Model\PosGatewayResult;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * 3D Secure doğrulaması veya banka provizyonu başarısız olduğunda fırlatılan Symfony olayı.
 */
final class PosOdemeBasarisizEvent extends Event
{
    public function __construct(
        public readonly OdemeDeneme $odemeDeneme,
        public readonly PosGatewayResult $sonuc,
        public readonly PosIslemLog $islemLog,
        public readonly string $hataMesaji,
    ) {
    }
}
