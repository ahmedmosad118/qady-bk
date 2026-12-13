<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Coupon;
use App\Support\Decimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CouponService
{
    /**
     * Paginated list of coupons for ERP management.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listPaginated(array $filters = []): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);

        return Coupon::query()
            ->withCount('usages')
            ->when(isset($filters['search']), fn ($q) => $q->search((string) $filters['search']))
            ->when(array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '', fn ($q) => $q->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->when(! empty($filters['discount_type']), fn ($q) => $q->where('discount_type', $filters['discount_type']))
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * Create a new coupon.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Coupon
    {
        return DB::transaction(function () use ($data): Coupon {
            $data = $this->normalizeCouponAmounts($data);

            return Coupon::create($data);
        });
    }

    /**
     * Update an existing coupon.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Coupon $coupon, array $data): Coupon
    {
        return DB::transaction(function () use ($coupon, $data): Coupon {
            $data = $this->normalizeCouponAmounts($data);
            $coupon->update($data);

            return $coupon->fresh()->loadCount('usages');
        });
    }

    /**
     * Soft-delete a coupon.
     */
    public function delete(Coupon $coupon): bool
    {
        return DB::transaction(function () use ($coupon): bool {
            return (bool) $coupon->delete();
        });
    }

    /**
     * Fetch active, in-window coupons not yet exhausted by the given contact.
     */
    public function getAvailableForContact(int $contactId): Collection
    {
        return Coupon::query()
            ->availableForContact($contactId)
            ->withCount([
                'usages',
                'usages as customer_used_count' => fn ($q) => $q->where('contact_id', $contactId),
            ])
            ->orderBy('ends_at')
            ->orderBy('id')
            ->get([
                'id',
                'code',
                'name',
                'description',
                'discount_type',
                'discount_value',
                'min_order_amount',
                'max_discount_amount',
                'usage_limit',
                'usage_limit_per_customer',
                'starts_at',
                'ends_at',
            ])
            ->each(function (Coupon $coupon): void {
                $usedByCustomer = (int) ($coupon->customer_used_count ?? 0);
                $remaining = $coupon->usage_limit_per_customer !== null
                    ? max(0, $coupon->usage_limit_per_customer - $usedByCustomer)
                    : null;

                if ($coupon->usage_limit !== null) {
                    $globalRemaining = max(0, $coupon->usage_limit - (int) ($coupon->usages_count ?? 0));
                    $remaining = $remaining !== null ? min($remaining, $globalRemaining) : $globalRemaining;
                }

                $coupon->setAttribute('used_count', $usedByCustomer);
                $coupon->setAttribute('remaining_uses', $remaining);
            });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeCouponAmounts(array $data): array
    {
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code']));
        }

        if (array_key_exists('discount_value', $data)) {
            $data['discount_value'] = Decimal::fromNumeric($data['discount_value'], Decimal::MONEY_SCALE);
        }

        if (array_key_exists('min_order_amount', $data) && $data['min_order_amount'] !== null) {
            $data['min_order_amount'] = Decimal::fromNumeric($data['min_order_amount'], Decimal::MONEY_SCALE);
        }

        if (array_key_exists('max_discount_amount', $data) && $data['max_discount_amount'] !== null) {
            $data['max_discount_amount'] = Decimal::fromNumeric($data['max_discount_amount'], Decimal::MONEY_SCALE);
        }

        return $data;
    }
}
