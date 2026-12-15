<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Security;

/**
 * Loglara veya veritabanına yazılacak istek/yanıt dizilerinden kart numarası, CVV, parola ve
 * gizli anahtar alanlarını derinlemesine temizler.
 */
final class SensitiveDataSanitizer
{
    /** @var list<string> */
    private const array SENSITIVE_KEY_TOKENS = [
        'pan',
        'cardnumber',
        'card_number',
        'kartno',
        'kart_no',
        'ccno',
        'cardno',
        'number',
        'cvv',
        'cv2',
        'cvc',
        'cvc2',
        'securitycode',
        'security_code',
        'password',
        'passwd',
        'sifre',
        'parola',
        'storekey',
        'store_key',
        'secret',
        'enckey',
        'merchantpass',
        'merchant_salt',
        'merchant_key',
        'guid',
        'apikey',
        'api_key',
        'authorization',
        'token',
        'provisionpassword',
        'userpassword',
        'userpass',
    ];

    /**
     * @param array<mixed, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public static function sanitizeArray(array $payload, int $depth = 0): array
    {
        if ($depth > 10) {
            return ['_kesildi' => true];
        }

        $clean = [];
        foreach ($payload as $key => $value) {
            $keyStr = (string) $key;
            if (self::isSensitiveKey($keyStr)) {
                $clean[$keyStr] = self::maskSensitiveValue($keyStr, $value);
                continue;
            }

            $clean[$keyStr] = self::sanitizeValue($value, $depth + 1);
        }

        return $clean;
    }

    public static function sanitizeString(string $text): string
    {
        // XML etiketleri içindeki kart numarası / CVV / parola değerlerini maskele
        $text = preg_replace(
            '/(<(?:Pan|Number|CardNumber|Cvv|Cvv2|Cv2|Cvc|Password|MerchantPassword|StoreKey|ProvisionPassword|UserPassword|EncKey)[^>]*>)(.*?)(<\/(?:Pan|Number|CardNumber|Cvv|Cvv2|Cv2|Cvc|Password|MerchantPassword|StoreKey|ProvisionPassword|UserPassword|EncKey)>)/is',
            '$1[GİZLİ]$3',
            $text,
        ) ?? $text;

        // Düz metinde geçebilecek 13-19 haneli Luhn geçerli kart numaralarını maskele
        return preg_replace_callback(
            '/(?<!\d)(\d{4}[-\s]?\d{4}[-\s]?\d{4}[-\s]?\d{1,7})(?!\d)/',
            static function (array $matches): string {
                $digits = CardMasker::onlyDigits($matches[1]);
                if (CardMasker::isValidLength($digits) && CardMasker::isValidLuhn($digits)) {
                    return CardMasker::mask($digits);
                }

                return $matches[0];
            },
            $text,
        ) ?? $text;
    }

    private static function sanitizeValue(mixed $value, int $depth): mixed
    {
        if (is_array($value)) {
            return self::sanitizeArray($value, $depth);
        }

        if (is_string($value)) {
            return self::sanitizeString($value);
        }

        if (is_scalar($value) || $value === null) {
            return $value;
        }

        if ($value instanceof \Stringable) {
            return self::sanitizeString((string) $value);
        }

        return sprintf('[%s]', get_debug_type($value));
    }

    private static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9_]/i', '', $key) ?? $key);
        foreach (self::SENSITIVE_KEY_TOKENS as $token) {
            if ($normalized === $token || str_contains($normalized, $token)) {
                return true;
            }
        }

        return false;
    }

    private static function maskSensitiveValue(string $key, mixed $value): string
    {
        $normalized = strtolower($key);
        $isCardNumberKey = str_contains($normalized, 'pan')
            || str_contains($normalized, 'card')
            || str_contains($normalized, 'kart')
            || $normalized === 'number'
            || $normalized === 'ccno';

        if ($isCardNumberKey && is_scalar($value)) {
            $digits = CardMasker::onlyDigits((string) $value);
            if (CardMasker::isValidLength($digits)) {
                return CardMasker::mask($digits);
            }
        }

        return '[GİZLİ]';
    }
}
