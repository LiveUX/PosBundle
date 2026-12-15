<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Contract;

use LiveUX\PosBundle\Model\BinInfo;

/**
 * 6 veya 8 haneli BIN numarasından banka, kart ailesi, tip ve ticari kart çözümleme sözleşmesi.
 */
interface BinProviderInterface
{
    /**
     * @param string $bin Sadece rakamlardan oluşan 6-8 haneli BIN öneki
     */
    public function lookup(string $bin): ?BinInfo;
}
