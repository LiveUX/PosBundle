<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * POS çalışma ortamı.
 */
enum PosEnvironment: string
{
    case TEST = 'test';
    case LIVE = 'live';

    public function label(): string
    {
        return match ($this) {
            self::TEST => 'Test (Sandbox)',
            self::LIVE => 'Canlı (Üretim)',
        };
    }

    public function isTest(): bool
    {
        return $this === self::TEST;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
