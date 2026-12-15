<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Gateway;

use LiveUX\PosBundle\Contract\PosGatewayAdapterInterface;
use LiveUX\PosBundle\Entity\OdemeDeneme;
use LiveUX\PosBundle\Enum\PosProvider;
use LiveUX\PosBundle\Enum\ThreeDsMode;
use LiveUX\PosBundle\Model\CardInput;
use LiveUX\PosBundle\Model\OrderContext;
use LiveUX\PosBundle\Model\PosAccountConfig;
use LiveUX\PosBundle\Model\PosGatewayResult;
use LiveUX\PosBundle\Model\ThreeDsFormData;

/**
 * Gerçek banka kimlik bilgisine ihtiyaç duymadan 3DS, Void, Tam İade ve Kısmi İade
 * akışlarını doğrulamak için deterministik yerel test adaptörü.
 */
final class MockPosGatewayAdapter implements PosGatewayAdapterInterface
{
    public function supports(PosProvider $provider): bool
    {
        return $provider === PosProvider::MOCK;
    }

    public function prepare3DPayment(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        OrderContext $orderContext,
        CardInput $card,
        string $callbackUrl,
    ): ThreeDsFormData {
        $simulateStatus = str_ends_with($card->number, '0002') ? 'declined' : 'approved';

        return new ThreeDsFormData(
            attemptToken: $attempt->getId(),
            resolvedMode: $attempt->getUcDsModu(),
            gatewayUrl: $callbackUrl,
            method: 'POST',
            inputs: [
                'mock_status' => $simulateStatus,
                'mock_order_id' => $attempt->getBankaSiparisNo(),
                'mdStatus' => $simulateStatus === 'approved' ? '1' : '0',
            ],
        );
    }

    public function complete3DPayment(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        array $callbackPayload,
        ?CardInput $card = null,
    ): PosGatewayResult {
        $status = is_scalar($callbackPayload['mock_status'] ?? null)
            ? strtolower(trim((string) $callbackPayload['mock_status']))
            : 'approved';

        if ($status !== 'approved') {
            return new PosGatewayResult(
                success: false,
                responseCode: '05',
                errorCode: 'MOCK_DECLINED',
                message: 'Simülatör tarafından ödeme reddedildi (test red kartı).',
                bankOrderId: $attempt->getBankaSiparisNo(),
                paymentModel: '3d',
                mdStatus: '0',
                rawResponse: ['mock_status' => $status],
            );
        }

        $suffix = strtoupper(substr(hash('sha256', $attempt->getId()), 0, 8));

        return new PosGatewayResult(
            success: true,
            responseCode: '00',
            message: 'Simülatör 3D Secure provizyonu onaylandı.',
            bankOrderId: $attempt->getBankaSiparisNo(),
            remoteOrderId: 'MOCK-RO-' . $suffix,
            transactionId: 'MOCK-TX-' . $suffix,
            refRetNum: 'MOCK-RRN-' . $suffix,
            authCode: 'M' . substr($suffix, 0, 5),
            paymentModel: '3d',
            mdStatus: '1',
            rawResponse: ['mock_status' => 'approved'],
        );
    }

    public function cancel(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        string $clientIp = '127.0.0.1',
    ): PosGatewayResult {
        return new PosGatewayResult(
            success: true,
            responseCode: '00',
            message: 'Simülatör aynı gün iptal (Void) işlemi onaylandı.',
            bankOrderId: $attempt->getBankaSiparisNo(),
            transactionId: 'MOCK-VOID-' . substr($attempt->getId(), 0, 8),
            refRetNum: $attempt->getBankaReferansNo(),
            rawResponse: ['operation' => 'void', 'status' => 'approved'],
        );
    }

    public function refund(
        PosAccountConfig $account,
        OdemeDeneme $attempt,
        int $refundAmountMinor,
        string $clientIp = '127.0.0.1',
    ): PosGatewayResult {
        return new PosGatewayResult(
            success: true,
            responseCode: '00',
            message: sprintf('Simülatör iade işlemi onaylandı (%s %s).', number_format($refundAmountMinor / 100, 2, ',', '.'), $attempt->getParaBirimi()->value),
            bankOrderId: $attempt->getBankaSiparisNo(),
            transactionId: 'MOCK-REF-' . substr($attempt->getId(), 0, 8),
            refRetNum: $attempt->getBankaReferansNo(),
            rawResponse: ['operation' => 'refund', 'amount_minor' => $refundAmountMinor, 'status' => 'approved'],
        );
    }

    public function queryStatus(PosAccountConfig $account, OdemeDeneme $attempt): PosGatewayResult
    {
        return new PosGatewayResult(
            success: true,
            responseCode: '00',
            message: 'Simülatör işlem durumu alındı.',
            bankOrderId: $attempt->getBankaSiparisNo(),
            transactionId: $attempt->getBankaIslemNo(),
            refRetNum: $attempt->getBankaReferansNo(),
            authCode: $attempt->getBankaOnayKodu(),
            rawResponse: ['durum' => $attempt->getDurum()->value],
        );
    }

    public function supportsIframe3ds(PosAccountConfig $account): bool
    {
        return $account->threeDsMode !== ThreeDsMode::FULL_PAGE;
    }
}
