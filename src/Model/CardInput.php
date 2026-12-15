<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

use LiveUX\PosBundle\Enum\CardBrand;
use LiveUX\PosBundle\Security\CardMasker;

/**
 * Yalnızca bellek içi geçici kart verisi.
 * Asla veritabanına, oturuma veya loglara düz metin olarak yazılmamalıdır.
 */
final readonly class CardInput
{
    public string $number;
    public string $expireMonth;
    public string $expireYear;
    public string $cvv;
    public string $holderName;
    public CardBrand $brand;

    public function __construct(
        #[\SensitiveParameter]
        string $number,
        string $expireMonth,
        string $expireYear,
        #[\SensitiveParameter]
        string $cvv,
        string $holderName,
        ?CardBrand $brand = null,
    ) {
        $digits = CardMasker::onlyDigits($number);
        if (!CardMasker::isValidLength($digits) || !CardMasker::isValidLuhn($digits)) {
            throw new \InvalidArgumentException('Kart numarası geçersiz.');
        }

        $cleanMonth = str_pad(CardMasker::onlyDigits($expireMonth), 2, '0', \STR_PAD_LEFT);
        $monthInt = (int) $cleanMonth;
        if ($monthInt < 1 || $monthInt > 12) {
            throw new \InvalidArgumentException('Son kullanma ayı 01 ile 12 arasında olmalıdır.');
        }

        $cleanYear = CardMasker::onlyDigits($expireYear);
        if (strlen($cleanYear) === 2) {
            $cleanYear = '20' . $cleanYear;
        }
        if (strlen($cleanYear) !== 4) {
            throw new \InvalidArgumentException('Son kullanma yılı 2 veya 4 haneli olmalıdır.');
        }

        $cleanCvv = CardMasker::onlyDigits($cvv);
        if (strlen($cleanCvv) < 3 || strlen($cleanCvv) > 4) {
            throw new \InvalidArgumentException('Güvenlik kodu (CVV) 3 veya 4 haneli olmalıdır.');
        }

        $cleanHolder = trim(preg_replace('/\s+/', ' ', $holderName) ?? '');
        if ($cleanHolder === '') {
            throw new \InvalidArgumentException('Kart üzerindeki ad soyad alanı boş bırakılamaz.');
        }

        $this->number = $digits;
        $this->expireMonth = $cleanMonth;
        $this->expireYear = $cleanYear;
        $this->cvv = $cleanCvv;
        $this->holderName = $cleanHolder;
        $this->brand = $brand ?? CardBrand::detectFromBin($digits);
    }

    public function getBin(int $length = 8): string
    {
        return substr($this->number, 0, max(6, min(8, $length)));
    }

    public function getMaskedNumber(): string
    {
        return CardMasker::mask($this->number);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'number' => $this->getMaskedNumber(),
            'expireMonth' => $this->expireMonth,
            'expireYear' => $this->expireYear,
            'cvv' => '***',
            'holderName' => $this->holderName,
            'brand' => $this->brand->value,
        ];
    }
}
