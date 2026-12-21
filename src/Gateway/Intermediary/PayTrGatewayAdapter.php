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
        [, $gsmNumber] = $this->normalizeTurkishPhone($orderContext->customerPhone);

        $basketItems = [];
        foreach ($orderContext->basketItems as $item) {
            $basketItems[] = [
                'name' => $item['name'],
                'price' => self::minorToFloat($item['unitPriceMinor']),
                'item_count' => max(1, $item['quantity']),
            ];
        }

        if ($basketItems === []) {
            $basketItems[] = [
                'name' => 'Sipariş #' . $orderContext->orderReference,
                'price' => self::minorToFloat($attempt->getToplamTutarKurus()),
                'item_count' => 1,
            ];
        }

        $order['buyer'] = [
            'name' => $orderContext->customerName ?? 'Müşteri',
            'email' => $orderContext->customerEmail ?? 'musteri@ornek.local',
            'gsm_number' => '0' . $gsmNumber,
        ];
        $order['billing_address'] = [
            'address' => $orderContext->customerAddress ?? 'Türkiye',
        ];
        $order['basket_items'] = $basketItems;

        return $order;
    }
}
