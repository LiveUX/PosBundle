<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Gateway\MewsPos;

use LiveUX\PosBundle\Model\PosGatewayResult;
use LiveUX\PosBundle\Security\SensitiveDataSanitizer;

/**
 * mews/pos 2.0 banka yanıt dizilerini tek tip PosGatewayResult nesnesine dönüştürür.
 */
final readonly class MewsPosResponseNormalizer
{
    /**
     * @param array<string, mixed> $response
     */
    public function normalize(array $response, bool $isSuccess, ?string $fallbackPaymentModel = null): PosGatewayResult
    {
        $cleanRaw = SensitiveDataSanitizer::sanitizeArray($response);

        $errorCode = self::firstNonEmptyString($response, ['error_code', 'proc_return_code', 'md_status']);
        $responseCode = self::firstNonEmptyString($response, ['proc_return_code', 'status_detail', 'status']);

        $message = $isSuccess
            ? (self::firstNonEmptyString($response, ['status_detail', 'md_error_message']) ?? 'İşlem banka tarafından onaylandı.')
            : (self::firstNonEmptyString($response, ['error_message', 'md_error_message', 'status_detail']) ?? 'Ödeme işlemi banka tarafından reddedildi.');

        return new PosGatewayResult(
            success: $isSuccess,
            responseCode: $responseCode,
            errorCode: $isSuccess ? null : $errorCode,
            message: SensitiveDataSanitizer::sanitizeString($message),
            bankOrderId: self::firstNonEmptyString($response, ['order_id']),
            remoteOrderId: self::firstNonEmptyString($response, ['remote_order_id']),
            transactionId: self::firstNonEmptyString($response, ['transaction_id']),
            refRetNum: self::firstNonEmptyString($response, ['ref_ret_num']),
            authCode: self::firstNonEmptyString($response, ['auth_code']),
            paymentModel: self::firstNonEmptyString($response, ['payment_model']) ?? $fallbackPaymentModel,
            mdStatus: self::firstNonEmptyString($response, ['md_status']),
            rawResponse: $cleanRaw,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $keys
     */
    private static function firstNonEmptyString(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (is_scalar($value)) {
                $trimmed = trim((string) $value);
                if ($trimmed !== '') {
                    return $trimmed;
                }
            }
        }

        return null;
    }
}
