<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Model;

/**
 * Akıllı BIN yönlendirme karar çıktısı.
 */
final readonly class PosRoutingDecision
{
    public const string REASON_EXPLICIT = 'acik_pos_secimi';
    public const string REASON_CARD_FAMILY = 'kart_ailesi_eslesmesi';
    public const string REASON_BANK_CODE = 'banka_kodu_eslesmesi';
    public const string REASON_DEFAULT_FALLBACK = 'varsayilan_yedek_pos';

    public function __construct(
        public PosAccountConfig $account,
        public BinInfo $binInfo,
        public string $reason,
        public bool $usedFallback,
    ) {
    }
}
