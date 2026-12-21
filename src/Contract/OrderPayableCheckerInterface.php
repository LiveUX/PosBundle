<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Contract;

/**
 * Cookie/oturum bulunmayan banka 3D Secure callback veya asenkron webhook isteklerinde,
 * iki aşamalı (MODEL_3D_SECURE) provizyon çekimi öncesinde siparişin hâlâ ödenebilir durumda
 * (iptal edilmemiş ve bakiyesi kapanmamış) olduğunu doğrulayan oturumsuz sözleşme.
 */
interface OrderPayableCheckerInterface
{
    public function isOrderStillPayable(string $orderReference): bool;
}
