<?php

declare(strict_types=1);

namespace App\Enums\Accounting;

enum PosShiftJournalEntryType: string
{
    case SalesRevenue = 'pos_sales_revenue';
    case SalesCollection = 'pos_sales_collection';
    case CashAdjustment = 'pos_cash_adjustment';
    case ReturnRevenue = 'pos_return_revenue';
    case ReturnRefund = 'pos_return_refund';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
