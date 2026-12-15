<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

/**
 * Tüm banka ve aracı sürücülerinden dönen normalize edilmiş işlem sonucu.
 */
final readonly class PosGatewayResult
{
    /**
     * @param array<string, mixed> $rawResponse Bankadan dönen temizlenmiş ham yanıt
     */
    public function __construct(
        public bool $success,
        public ?string $responseCode = null,
        public ?string $errorCode = null,
        public ?string $message = null,
        public ?string $bankOrderId = null,
        public ?string $remoteOrderId = null,
        public ?string $transactionId = null,
        public ?string $refRetNum = null,
        public ?string $authCode = null,
        public ?string $paymentModel = null,
        public ?string $mdStatus = null,
        public array $rawResponse = [],
    ) {
    }
}
