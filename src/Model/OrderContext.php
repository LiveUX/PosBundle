<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

use LiveUX\PosBundle\Enum\Currency;

/**
 * Host uygulamanın sunucu tarafında doğruladığı sipariş bağlamı.
 */
final readonly class OrderContext
{
    /**
     * @param list<array{name: string, unitPriceMinor: int, quantity: int, category?: string}> $basketItems
     * @param array<string, mixed>                                                             $metadata
     */
    public function __construct(
        public string $orderReference,
        public int $amountMinor,
        public Currency $currency = Currency::TRY,
        public ?string $customerEmail = null,
        public ?string $customerName = null,
        public ?string $customerPhone = null,
        public ?string $customerIp = null,
        public ?string $customerAddress = null,
        public ?string $successReturnUrl = null,
        public ?string $failReturnUrl = null,
        public array $basketItems = [],
        public array $metadata = [],
        public ?string $customerCity = null,
        public ?string $customerState = null,
        public ?string $customerZipCode = null,
        public string $customerCountryNumeric = '792',
        public ?string $customerIdentityNumber = null,
    ) {
        if (trim($orderReference) === '') {
            throw new \InvalidArgumentException('Sipariş referansı boş olamaz.');
        }

        if ($amountMinor <= 0) {
            throw new \InvalidArgumentException('Sipariş tutarı sıfırdan büyük olmalıdır.');
        }
    }
}
