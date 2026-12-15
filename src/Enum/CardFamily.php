<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * Türkiye kart program aileleri.
 */
enum CardFamily: string
{
    case BONUS = 'bonus';
    case WORLD = 'world';
    case MAXIMUM = 'maximum';
    case AXESS = 'axess';
    case PARAF = 'paraf';
    case CARDFINANS = 'cardfinans';
    case SAGLAM_KART = 'saglam_kart';
    case BANKKART_COMBO = 'bankkart_combo';
    case ADVANTAGE = 'advantage';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BONUS => 'Bonus',
            self::WORLD => 'World',
            self::MAXIMUM => 'Maximum',
            self::AXESS => 'Axess',
            self::PARAF => 'Paraf',
            self::CARDFINANS => 'CardFinans',
            self::SAGLAM_KART => 'Sağlam Kart',
            self::BANKKART_COMBO => 'Bankkart Combo',
            self::ADVANTAGE => 'Advantage',
            self::OTHER => 'Diğer',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
