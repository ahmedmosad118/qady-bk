<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Governorate;
use App\Support\Decimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class GovernorateService
{
    /**
     * Paginated list of governorates for ERP management.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listPaginated(array $filters = []): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);

        return Governorate::query()
            ->when(isset($filters['search']), fn ($q) => $q->search((string) $filters['search']))
            ->when(array_key_exists('is_active', $filters) && $filters['is_active'] !== null && $filters['is_active'] !== '', fn ($q) => $q->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * List all active governorates with shipping fees for storefront consumers.
     */
    public function listActiveForStore(): Collection
    {
        return Governorate::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'name_en', 'shipping_fee']);
    }

    /**
     * Create a new governorate.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Governorate
    {
        return DB::transaction(function () use ($data): Governorate {
            $data['shipping_fee'] = Decimal::fromNumeric($data['shipping_fee'] ?? 0, Decimal::MONEY_SCALE);

            return Governorate::create($data);
        });
    }

    /**
     * Update an existing governorate.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Governorate $governorate, array $data): Governorate
    {
        return DB::transaction(function () use ($governorate, $data): Governorate {
            if (array_key_exists('shipping_fee', $data)) {
                $data['shipping_fee'] = Decimal::fromNumeric($data['shipping_fee'], Decimal::MONEY_SCALE);
            }

            $governorate->update($data);

            return $governorate->fresh();
        });
    }

    /**
     * Soft-delete a governorate.
     */
    public function delete(Governorate $governorate): bool
    {
        return DB::transaction(function () use ($governorate): bool {
            return (bool) $governorate->delete();
        });
    }
}
