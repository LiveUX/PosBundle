<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Contract;

use LiveUX\PosBundle\Model\OrderContext;

/**
 * Host uygulamanın sipariş referansına karşılık gelen yetkili tutar ve para birimini
 * sunucu tarafında doğrulaması için uygulaması gereken sözleşme.
 * İstemciden gelen tutar verisine güvenilmez.
 */
interface OrderContextProviderInterface
{
    public function resolveOrderContext(string $orderReference): ?OrderContext;
}
