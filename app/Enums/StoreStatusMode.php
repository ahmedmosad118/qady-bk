<?php

declare(strict_types=1);

namespace App\Enums;

enum StoreStatusMode: string
{
    case Live = 'live';
    case ComingSoon = 'coming_soon';
    case Maintenance = 'maintenance';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
