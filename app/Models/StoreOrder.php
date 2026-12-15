<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Store\ShippingCollectionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'order_number',
    'customer_id',
    'customer_name',
    'phone',
    'governorate_id',
    'governorate_name',
    'shipping_company_id',
    'tracking_number',
    'city',
    'address',
    'payment_method',
    'coupon_id',
    'coupon_code',
    'subtotal',
    'shipping_fee',
    'actual_shipping_cost',
    'discount_amount',
    'total',
    'status',
    'collection_status',
    'cod_due_amount',
    'remitted_amount',
    'deducted_amount',
    'notes',
    'delivered_at',
    'returned_at',
])]
class StoreOrder extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shipping_company_id' => 'integer',
            'subtotal' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'actual_shipping_cost' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'collection_status' => ShippingCollectionStatus::class,
            'cod_due_amount' => 'decimal:2',
            'remitted_amount' => 'decimal:2',
            'deducted_amount' => 'decimal:2',
            'delivered_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StoreOrderItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'customer_id');
    }

    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function shippingCompany(): BelongsTo
    {
        return $this->belongsTo(ShippingCompany::class, 'shipping_company_id');
    }

    public function remittanceItems(): HasMany
    {
        return $this->hasMany(ShippingRemittanceItem::class, 'store_order_id');
    }

    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'source');
    }

    /**
     * Inventory documents linked to this storefront order (stock delivery).
     */
    public function inventoryDocuments(): MorphMany
    {
        return $this->morphMany(InventoryDocument::class, 'referenceable');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(function (Builder $q) use ($like): void {
            $q->where('order_number', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('governorate_name', 'like', $like)
                ->orWhere('tracking_number', 'like', $like);
        });
    }
}
