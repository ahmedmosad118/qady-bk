<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountType;
use App\Models\Concerns\LogsModelActivity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;

#[Fillable([
    'code',
    'name',
    'description',
    'discount_type',
    'discount_value',
    'min_order_amount',
    'max_discount_amount',
    'starts_at',
    'ends_at',
    'usage_limit',
    'usage_limit_per_customer',
    'is_active',
])]
class Coupon extends Model
{
    use HasFactory, LogsModelActivity, SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('coupon');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'usage_limit' => 'integer',
            'usage_limit_per_customer' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }

    /**
     * Scope to coupons currently active and within their validity window.
     */
    public function scopeCurrentlyValid(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $now ??= now();

        return $query->where('is_active', true)
            ->where(function (Builder $q) use ($now): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function (Builder $q) use ($now): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            });
    }

    /**
     * Scope to active, in-window coupons that the given contact has not exhausted
     * and that have not reached their global usage limit.
     */
    public function scopeAvailableForContact(Builder $query, int $contactId, ?CarbonInterface $now = null): Builder
    {
        return $query->currentlyValid($now)
            ->where(function (Builder $q): void {
                $q->whereNull('usage_limit')
                    ->orWhereRaw('(SELECT COUNT(*) FROM coupon_usages WHERE coupon_usages.coupon_id = coupons.id) < coupons.usage_limit');
            })
            ->where(function (Builder $q) use ($contactId): void {
                $q->whereNull('usage_limit_per_customer')
                    ->orWhereRaw(
                        '(SELECT COUNT(*) FROM coupon_usages WHERE coupon_usages.coupon_id = coupons.id AND coupon_usages.contact_id = ?) < coupons.usage_limit_per_customer',
                        [$contactId]
                    );
            });
    }

    /**
     * Scope search by code or name.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term): void {
            $q->where('code', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%");
        });
    }
}
