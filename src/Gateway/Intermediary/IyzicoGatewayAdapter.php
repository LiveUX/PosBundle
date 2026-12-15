<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Gateway\Intermediary;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Gateway\MewsPos\MewsPosGatewayAdapter;
use LiveUX\PosBundle\Model\OrderContext;

/**
 * Opsiyonel iyzico aracı POS sürücüsü (fallback POS olarak etkinleştirilebilir).
 */
final class IyzicoGatewayAdapter extends MewsPosGatewayAdapter
{
    public function supports(PosProvider $provider): bool
    {
        return $provider === PosProvider::IYZICO;
    }

    protected function buildPaymentOrder(
        OdemeDeneme $attempt,
        OrderContext $orderContext,
        string $callbackUrl,
    ): array {
        $order = parent::buildPaymentOrder($attempt, $orderContext, $callbackUrl);

        $fullName = trim($orderContext->customerName ?? 'Müşteri Kullanıcı');
        $parts = preg_split('/\s+/', $fullName) ?: ['Müşteri', 'Kullanıcı'];
        $surname = count($parts) > 1 ? (string) array_pop($parts) : 'Kullanıcı';
        $name = implode(' ', $parts);

        $items = [];
        $index = 1;
        foreach ($orderContext->basketItems as $item) {
            $lineTotal = ($item['unitPriceMinor'] * max(1, $item['quantity'])) / 100;
            $items[] = [
                'id' => 'KALEM-' . $index++,
                'name' => $item['name'],
                'category1' => $item['category'] ?? 'Genel',
                'itemType' => 'PHYSICAL',
                'price' => number_format($lineTotal, 2, '.', ''),
            ];
        }

        if ($items === []) {
            $items[] = [
                'id' => 'SIPARIS-1',
                'name' => 'Sipariş #' . $orderContext->orderReference,
                'category1' => 'Genel',
                'itemType' => 'PHYSICAL',
                'price' => number_format($attempt->getToplamTutarKurus() / 100, 2, '.', ''),
            ];
        }

        $order['buyer'] = [
            'id' => 'BY-' . substr(hash('sha256', $orderContext->customerEmail ?? $orderContext->orderReference), 0, 12),
            'name' => $name,
            'surname' => $surname,
            'email' => $orderContext->customerEmail ?? 'musteri@ornek.local',
            'identityNumber' => '11111111111',
            'registrationAddress' => $orderContext->customerAddress ?? 'Türkiye',
            'ip' => $this->normalizeIpv4($orderContext->customerIp ?? $attempt->getMusteriIp()),
            'city' => 'İstanbul',
            'country' => 'Turkey',
        ];
        $order['basketItems'] = $items;

        return $order;
    }
}
