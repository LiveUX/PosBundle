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
        [$gsmCc, $gsmNumber] = $this->normalizeTurkishPhone($orderContext->customerPhone);

        $city = $orderContext->customerCity !== null && trim($orderContext->customerCity) !== '' ? trim($orderContext->customerCity) : 'İstanbul';
        $address = $orderContext->customerAddress !== null && trim($orderContext->customerAddress) !== '' ? trim($orderContext->customerAddress) : 'Türkiye';
        $zipCode = $orderContext->customerZipCode !== null && trim($orderContext->customerZipCode) !== '' ? trim($orderContext->customerZipCode) : '34000';

        $items = [];
        $index = 1;
        foreach ($orderContext->basketItems as $item) {
            $lineTotalMinor = $item['unitPriceMinor'] * max(1, $item['quantity']);
            $items[] = [
                'id' => 'KALEM-' . $index++,
                'name' => $item['name'],
                'category1' => $item['category'] ?? 'Genel',
                'item_type' => 'PHYSICAL',
                'price' => self::minorToFloat($lineTotalMinor),
            ];
        }

        if ($items === []) {
            $items[] = [
                'id' => 'SIPARIS-1',
                'name' => 'Sipariş #' . $orderContext->orderReference,
                'category1' => 'Genel',
                'item_type' => 'PHYSICAL',
                'price' => self::minorToFloat($attempt->getToplamTutarKurus()),
            ];
        }

        $addressBlock = [
            'contact_name' => $fullName,
            'city' => $city,
            'country' => 'Turkey',
            'address' => $address,
            'zip_code' => $zipCode,
        ];

        $order['buyer'] = [
            'id' => 'BY-' . substr(hash('sha256', $orderContext->customerEmail ?? $orderContext->orderReference), 0, 12),
            'name' => $name,
            'surname' => $surname,
            'identity_number' => $orderContext->customerIdentityNumber ?? '11111111111',
            'email' => $orderContext->customerEmail ?? 'musteri@ornek.local',
            'gsm_number' => '+' . $gsmCc . $gsmNumber,
            'registration_address' => $address,
            'city' => $city,
            'country' => 'Turkey',
            'zip_code' => $zipCode,
            'ip' => $this->normalizeIpv4($orderContext->customerIp ?? $attempt->getMusteriIp()),
        ];
        $order['billing_address'] = $addressBlock;
        $order['shipping_address'] = $addressBlock;
        $order['basket_items'] = $items;

        return $order;
    }
}
