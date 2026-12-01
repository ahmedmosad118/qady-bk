<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'pos_sale_id',
    'payment_method_id',
    'amount',
    'tendered_amount',
    'change_amount',
    'reference',
])]
class PaymentSalesPayment extends Model
{
    use HasFactory;

    protected $table = 'payment_sales_payment';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pos_sale_id' => 'integer',
            'payment_method_id' => 'integer',
            'amount' => 'decimal:6',
            'tendered_amount' => 'decimal:6',
            'change_amount' => 'decimal:6',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'pos_sale_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('POS sale payment records are immutable and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('POS sale payment records cannot be deleted.');
        });
    }
}
