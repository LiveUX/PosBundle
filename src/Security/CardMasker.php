<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Security;

/**
 * Kart numarası temizleme, Luhn doğrulama ve ilk 6 + son 4 hane maskeleme yardımcısı.
 */
final class CardMasker
{
    public static function onlyDigits(#[\SensitiveParameter] string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    public static function isValidLength(#[\SensitiveParameter] string $digits): bool
    {
        $len = strlen($digits);

        return $len >= 13 && $len <= 19;
    }

    public static function isValidLuhn(#[\SensitiveParameter] string $digits): bool
    {
        if ($digits === '' || !ctype_digit($digits)) {
            return false;
        }

        $sum = 0;
        $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; --$i) {
            $n = (int) $digits[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = !$alt;
        }

        return ($sum % 10) === 0;
    }

    /**
     * Yalnızca ilk 6 ve son 4 haneyi bırakır; orta kısmı yıldız (*) ile maskeler.
     */
    public static function mask(#[\SensitiveParameter] string $cardNumber): string
    {
        $digits = self::onlyDigits($cardNumber);
        $len = strlen($digits);
        if ($len < 10) {
            return '******';
        }

        $first6 = substr($digits, 0, 6);
        $last4 = substr($digits, -4);
        $stars = str_repeat('*', max(4, $len - 10));

        return $first6 . $stars . $last4;
    }

    /**
     * Verilen metnin maskelenmiş kart formatına (en fazla ilk 6 + yıldızlar + son 4) uyduğunu doğrular.
     */
    public static function isAlreadyMasked(string $value): bool
    {
        return preg_match('/^\d{6}\*{4,9}\d{4}\z/', $value) === 1;
    }
}
