<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Gateway\Intermediary;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosGatewayAdapter;
use LiveUX\PosBundle\Model\OrderContext;

/**
 * Opsiyonel PayTR aracı POS sürücüsü (fallback POS olarak etkinleştirilebilir).
 */
final class PayTrGatewayAdapter extends MewsPosGatewayAdapter
{
    public function supports(PosProvider $provider): bool
    {
        return $provider === PosProvider::PAYTR;
    }

    protected function buildPaymentOrder(
        OdemeDeneme $attempt,
        OrderContext $orderContext,
        string $callbackUrl,
    ): array {
        $order = parent::buildPaymentOrder($attempt, $orderContext, $callbackUrl);

        $basket = [];
        foreach ($orderContext->basketItems as $item) {
            $basket[] = [
                $item['name'],
                number_format($item['unitPriceMinor'] / 100, 2, '.', ''),
                max(1, $item['quantity']),
            ];
        }

        if ($basket === []) {
            $basket[] = [
                'Sipariş #' . $orderContext->orderReference,
                number_format($attempt->getToplamTutarKurus() / 100, 2, '.', ''),
                1,
            ];
        }

        $order['user_name'] = $orderContext->customerName ?? 'Müşteri';
        $order['user_address'] = $orderContext->customerAddress ?? 'Türkiye';
        $order['user_phone'] = $orderContext->customerPhone ?? '05000000000';
        $order['basket'] = $basket;

        return $order;
    }
}
