<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Contract;

use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Model\CardInput;
use LiveUX\PosBundle\Model\OrderContext;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosGatewayResult;
use LiveUX\PosBundle\Model\ThreeDsFormData;

/**
 * Doğrudan banka POS'ları (mews/pos) ve opsiyonel ödeme aracıları (PayTR, iyzico, ParamPOS)
 * için tek tip adaptör sözleşmesi.
 */
interface PosGatewayAdapterInterface
{
    public function supports(PosProvider $provider): bool;

    /**
     * 3D Secure yönlendirmesi için banka form verisini (veya HTML çıktısını) üretir.
     */
    public function prepare3DPayment(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        OrderContext $orderContext,
        CardInput $card,
        string $callbackUrl,
    ): ThreeDsFormData;

    /**
     * Bankadan dönen 3D Secure yanıtını doğrular ve nihai provizyonu alır.
     *
     * @param array<string, mixed> $callbackPayload
     */
    public function complete3DPayment(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        array $callbackPayload,
        ?CardInput $card = null,
    ): PosGatewayResult;

    /**
     * Aynı gün içindeki ödemeyi iptal (Void) eder.
     */
    public function cancel(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        string $clientIp = '127.0.0.1',
    ): PosGatewayResult;

    /**
     * Gün sonu geçmiş ödemede tam veya kısmi iade gerçekleştirir.
     */
    public function refund(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        int $refundAmountMinor,
        string $clientIp = '127.0.0.1',
    ): PosGatewayResult;

    /**
     * Banka tarafındaki işlem durumunu sorgular.
     */
    public function queryStatus(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
    ): PosGatewayResult;

    /**
     * POS hesabının bu adaptör ile modal iframe 3DS akışına uygun olup olmadığını bildirir.
     */
    public function supportsIframe3ds(PosAccountConfig $account): bool;
}
