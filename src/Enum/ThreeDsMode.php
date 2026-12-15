<?php

declare(strict_types=1);

namespace LiveUX\PosBundle\Enum;

/**
 * 3D Secure doğrulama sunum modu.
 */
enum ThreeDsMode: string
{
    case AUTO = 'auto';
    case MODAL_IFRAME = 'modal_iframe';
    case FULL_PAGE = 'full_page';

    public function label(): string
    {
        return match ($this) {
            self::AUTO => 'Otomatik (Masaüstü Modal / Mobil Tam Sayfa)',
            self::MODAL_IFRAME => 'Modal (Iframe)',
            self::FULL_PAGE => 'Tam Sayfa Yönlendirme',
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
