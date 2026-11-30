<?php

declare(strict_types=1);

namespace App\Enums;

enum PosShiftTransactionType: string
{
    case OPENING_BALANCE = 'opening_balance';
    case CLOSING_BALANCE = 'closing_balance';
    case CASH_IN = 'cash_in';
    case CASH_OUT = 'cash_out';
    case CASH_SALE = 'cash_sale';
    case CASH_RETURN = 'cash_return';

    /**
     * Get all string values.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
