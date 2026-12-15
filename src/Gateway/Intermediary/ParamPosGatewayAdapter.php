<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Gateway\Intermediary;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosGatewayAdapter;
use LiveUX\PosBundle\Model\OrderContext;

/**
 * Opsiyonel ParamPOS aracı POS sürücüsü (fallback POS olarak etkinleştirilebilir).
 */
final class ParamPosGatewayAdapter extends MewsPosGatewayAdapter
{
    public function supports(PosProvider $provider): bool
    {
        return $provider === PosProvider::PARAMPOS;
    }

    protected function buildPaymentOrder(
        OdemeDeneme $attempt,
        OrderContext $orderContext,
        string $callbackUrl,
    ): array {
        $order = parent::buildPaymentOrder($attempt, $orderContext, $callbackUrl);
        $order['phone'] = $orderContext->customerPhone ?? '5000000000';

        return $order;
    }
}
