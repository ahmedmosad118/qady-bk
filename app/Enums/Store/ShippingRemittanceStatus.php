<?php

declare(strict_types=1);

namespace App\Enums\Store;

enum ShippingRemittanceStatus: string
{
    case Posted = 'posted';
    case Reversed = 'reversed';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
