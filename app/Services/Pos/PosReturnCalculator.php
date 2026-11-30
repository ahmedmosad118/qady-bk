<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Models\PosSaleItem;
use App\Support\Decimal;

/**
 * Pure BCMath calculator for POS return pro-rated refunds and discounts.
 * Zero DB queries, zero side effects.
 */
class PosReturnCalculator
{
    /**
     * Calculate pro-rated net refund and allocated discount for a returned line item.
     * Reconciles the final remaining quantity against previously refunded/discounted totals
     * so cumulative partial returns never exceed or fall short of the original line net total.
     *
     * @return array{refund_amount: string, allocated_discount: string}
     */
    public function calculateLine(
        PosSaleItem $saleItem,
        string $reqQtyStr,
        string $origQtyStr,
        ?string $remainingQtyStr = null,
        string $alreadyRefundedStr = '0.00',
        string $alreadyAllocatedDiscountStr = '0.00'
    ): array {
        $netLineTotal = Decimal::round(
            Decimal::sub(
                (string) $saleItem->total,
                (string) $saleItem->allocated_invoice_discount,
                Decimal::CALCULATION_SCALE
            ),
            Decimal::MONEY_SCALE
        );

        $totalLineDiscount = Decimal::round(
            Decimal::add(
                (string) $saleItem->discount_amount,
                (string) $saleItem->allocated_invoice_discount,
                Decimal::CALCULATION_SCALE
            ),
            Decimal::MONEY_SCALE
        );

        $remainingRefundable = Decimal::max(
            '0.00',
            Decimal::sub($netLineTotal, $alreadyRefundedStr, Decimal::MONEY_SCALE),
            Decimal::MONEY_SCALE
        );

        $remainingDiscount = Decimal::max(
            '0.00',
            Decimal::sub($totalLineDiscount, $alreadyAllocatedDiscountStr, Decimal::MONEY_SCALE),
            Decimal::MONEY_SCALE
        );

        if ($remainingQtyStr !== null && Decimal::comp($reqQtyStr, $remainingQtyStr, Decimal::QUANTITY_SCALE) === 0) {
            return [
                'refund_amount' => $remainingRefundable,
                'allocated_discount' => $remainingDiscount,
            ];
        }

        $proRatedRefund = Decimal::round(
            Decimal::div(
                Decimal::mul($netLineTotal, $reqQtyStr, Decimal::CALCULATION_SCALE),
                $origQtyStr,
                Decimal::CALCULATION_SCALE
            ),
            Decimal::MONEY_SCALE
        );

        $proRatedDiscount = Decimal::round(
            Decimal::div(
                Decimal::mul($totalLineDiscount, $reqQtyStr, Decimal::CALCULATION_SCALE),
                $origQtyStr,
                Decimal::CALCULATION_SCALE
            ),
            Decimal::MONEY_SCALE
        );

        return [
            'refund_amount' => Decimal::min($proRatedRefund, $remainingRefundable, Decimal::MONEY_SCALE),
            'allocated_discount' => Decimal::min($proRatedDiscount, $remainingDiscount, Decimal::MONEY_SCALE),
        ];
    }
}
