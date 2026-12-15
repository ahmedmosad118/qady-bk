<?php

declare(strict_types=1);

namespace App\Enums\Store;

enum ShippingDeductionReason: string
{
    case CodCommission = 'cod_commission';
    case ShippingFee = 'shipping_fee';
    case ReturnFee = 'return_fee';
    case Other = 'other';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
