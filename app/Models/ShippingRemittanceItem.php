<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'shipping_remittance_id',
    'store_order_id',
    'received_amount',
    'deducted_amount',
    'settled_amount',
    'flag_reconciliation',
    'notes',
])]
class ShippingRemittanceItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shipping_remittance_id' => 'integer',
            'store_order_id' => 'integer',
            'received_amount' => 'decimal:2',
            'deducted_amount' => 'decimal:2',
            'settled_amount' => 'decimal:2',
            'flag_reconciliation' => 'boolean',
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
}
