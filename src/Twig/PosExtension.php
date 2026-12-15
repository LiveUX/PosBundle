<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Twig;

use LiveUX\PosBundle\Enum\Currency;
use LiveUX\PosBundle\Security\CardMasker;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Şablonlar için kuruş biçimlendirme ve kart maskeleme Twig filtreleri.
 */
final class PosExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('pos_tutar', $this->formatTutar(...)),
            new TwigFilter('pos_kart_maske', $this->maskKart(...)),
        ];
    }

    public function formatTutar(int $kurus, Currency|string $paraBirimi = Currency::TRY): string
    {
        $currency = $paraBirimi instanceof Currency
            ? $paraBirimi
            : (Currency::tryFrom(strtoupper(trim($paraBirimi))) ?? Currency::TRY);

        return sprintf('%s %s', number_format($kurus / 100, 2, ',', '.'), $currency->symbol());
    }

    public function maskKart(?string $kartNo): string
    {
        if ($kartNo === null || trim($kartNo) === '') {
            return '-';
        }

        return CardMasker::isAlreadyMasked($kartNo) ? $kartNo : CardMasker::mask($kartNo);
    }
}
