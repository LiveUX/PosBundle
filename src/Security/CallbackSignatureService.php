<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Security;

use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Exception\PosSecurityException;

/**
 * Session/cookie bağımsız 3D Secure callback URL imzalama ve doğrulama servisi.
 * Chrome SameSite=Lax çerez düşmelerine karşı token + sipariş + tutar bağlamını HMAC-SHA256 ile korur.
 */
final readonly class CallbackSignatureService
{
    private string $signingKey;

    public function __construct(
        #[\SensitiveParameter]
        string $secret,
        string $context = 'liveux-pos-3ds-callback-hmac-v1',
    ) {
        $trimmed = trim($secret);
        if (strlen($trimmed) < 16) {
            throw new PosSecurityException('Callback imzalama gizli anahtarı en az 16 karakter olmalıdır.');
        }

        $this->signingKey = hash_hkdf('sha256', $trimmed, 32, $context);
    }

    public function sign(
        string $attemptId,
        string $orderReference,
        int $totalAmountMinor,
        Currency $currency,
    ): string {
        $payload = sprintf('%s|%s|%d|%s', $attemptId, $orderReference, $totalAmountMinor, $currency->value);

        return hash_hmac('sha256', $payload, $this->signingKey);
    }

    public function verify(
        string $signature,
        string $attemptId,
        string $orderReference,
        int $totalAmountMinor,
        Currency $currency,
    ): bool {
        if ($signature === '') {
            return false;
        }

        $expected = $this->sign($attemptId, $orderReference, $totalAmountMinor, $currency);

        return hash_equals($expected, $signature);
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['signingKey' => '[GİZLİ]'];
    }
}
