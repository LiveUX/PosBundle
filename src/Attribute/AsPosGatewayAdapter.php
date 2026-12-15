<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Attribute;

/**
 * Özel banka veya ödeme aracısı sürücülerini POS geçit kaydına otomatik ekler.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsPosGatewayAdapter
{
    public function __construct(
        public int $priority = 0,
    ) {
    }
}
