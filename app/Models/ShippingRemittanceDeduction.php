<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Store\ShippingDeductionReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'shipping_remittance_id',
    'store_order_id',
    'reason',
    'amount',
    'expense_account_id',
    'description',
    'is_approved',
])]
class ShippingRemittanceDeduction extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shipping_remittance_id' => 'integer',
            'store_order_id' => 'integer',
            'reason' => ShippingDeductionReason::class,
            'amount' => 'decimal:2',
            'expense_account_id' => 'integer',
            'is_approved' => 'boolean',
        ];
    }

    public function remittance(): BelongsTo
    {
        return $this->belongsTo(ShippingRemittance::class, 'shipping_remittance_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(StoreOrder::class, 'store_order_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }
}
