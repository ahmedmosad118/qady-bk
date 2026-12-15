<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Store\ShippingCollectionStatus;
use App\Enums\Store\ShippingRemittanceStatus;
use App\Models\ShippingCompany;
use App\Models\ShippingRemittance;
use App\Models\StoreOrder;
use App\Support\Decimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ShippingCompanyService
{
    /**
     * Paginate shipping companies with aggregated COD receivables, remittances, and balances.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $isActive = $filters['is_active'] ?? null;

        $orderAggregates = StoreOrder::query()
            ->select([
                'shipping_company_id',
                DB::raw('COALESCE(SUM(cod_due_amount), 0) as total_cod_due'),
                DB::raw('COALESCE(SUM(remitted_amount), 0) as total_remitted'),
                DB::raw('COALESCE(SUM(deducted_amount), 0) as total_deducted'),
                DB::raw("SUM(CASE WHEN collection_status IN ('pending_collection', 'partially_remitted', 'reconciliation_required') THEN 1 ELSE 0 END) as open_orders_count"),
            ])
            ->whereNotNull('shipping_company_id')
            ->groupBy('shipping_company_id');

        $paginator = ShippingCompany::query()
            ->with('receivableAccount:id,code,name')
            ->leftJoinSub($orderAggregates, 'ord_agg', function ($join): void {
                $join->on('shipping_companies.id', '=', 'ord_agg.shipping_company_id');
            })
            ->select([
                'shipping_companies.*',
                DB::raw('COALESCE(ord_agg.total_cod_due, 0) as total_cod_due'),
                DB::raw('COALESCE(ord_agg.total_remitted, 0) as total_remitted'),
                DB::raw('COALESCE(ord_agg.total_deducted, 0) as total_deducted'),
                DB::raw('COALESCE(ord_agg.open_orders_count, 0) as open_orders_count'),
            ])
            ->when($search !== '', fn ($q) => $q->search($search))
            ->when($isActive !== null && $isActive !== '', fn ($q) => $q->where('shipping_companies.is_active', (bool) $isActive))
            ->orderByDesc('shipping_companies.id')
            ->paginate(min(max($perPage, 1), 100));

        $paginator->getCollection()->transform(function (ShippingCompany $company): array {
            return $this->presentCompany($company);
        });

        return $paginator;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ShippingCompany
    {
        return ShippingCompany::query()->create([
            'name' => trim((string) $data['name']),
            'code' => strtoupper(trim((string) $data['code'])),
            'phone' => isset($data['phone']) && $data['phone'] !== '' ? trim((string) $data['phone']) : null,
            'email' => isset($data['email']) && $data['email'] !== '' ? trim((string) $data['email']) : null,
            'contact_person' => isset($data['contact_person']) && $data['contact_person'] !== '' ? trim((string) $data['contact_person']) : null,
            'receivable_account_id' => ! empty($data['receivable_account_id']) ? (int) $data['receivable_account_id'] : null,
            'default_commission_rate' => isset($data['default_commission_rate']) && $data['default_commission_rate'] !== ''
                ? Decimal::fromNumeric($data['default_commission_rate'], Decimal::MONEY_SCALE)
                : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'notes' => isset($data['notes']) && $data['notes'] !== '' ? trim((string) $data['notes']) : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ShippingCompany $company, array $data): ShippingCompany
    {
        $company->update([
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $company->name,
            'code' => array_key_exists('code', $data) ? strtoupper(trim((string) $data['code'])) : $company->code,
            'phone' => array_key_exists('phone', $data) ? ($data['phone'] ? trim((string) $data['phone']) : null) : $company->phone,
            'email' => array_key_exists('email', $data) ? ($data['email'] ? trim((string) $data['email']) : null) : $company->email,
            'contact_person' => array_key_exists('contact_person', $data) ? ($data['contact_person'] ? trim((string) $data['contact_person']) : null) : $company->contact_person,
            'receivable_account_id' => array_key_exists('receivable_account_id', $data)
                ? (! empty($data['receivable_account_id']) ? (int) $data['receivable_account_id'] : null)
                : $company->receivable_account_id,
            'default_commission_rate' => array_key_exists('default_commission_rate', $data)
                ? ($data['default_commission_rate'] !== null && $data['default_commission_rate'] !== ''
                    ? Decimal::fromNumeric($data['default_commission_rate'], Decimal::MONEY_SCALE)
                    : null)
                : $company->default_commission_rate,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $company->is_active,
            'notes' => array_key_exists('notes', $data) ? ($data['notes'] ? trim((string) $data['notes']) : null) : $company->notes,
        ]);

        return $company->fresh('receivableAccount:id,code,name');
    }

    public function toggleActive(ShippingCompany $company): ShippingCompany
    {
        $company->update(['is_active' => ! $company->is_active]);

        return $company->fresh('receivableAccount:id,code,name');
    }

    /**
     * Return full financial summary and recent remittances for a shipping company.
     *
     * @return array<string, mixed>
     */
    public function summary(ShippingCompany $company): array
    {
        $company->loadMissing('receivableAccount:id,code,name');

        $totals = StoreOrder::query()
            ->where('shipping_company_id', $company->id)
            ->selectRaw('COALESCE(SUM(cod_due_amount), 0) as total_cod_due')
            ->selectRaw('COALESCE(SUM(remitted_amount), 0) as total_remitted')
            ->selectRaw('COALESCE(SUM(deducted_amount), 0) as total_deducted')
            ->selectRaw("SUM(CASE WHEN collection_status IN ('pending_collection', 'partially_remitted', 'reconciliation_required') THEN 1 ELSE 0 END) as open_orders_count")
            ->selectRaw('SUM(CASE WHEN collection_status = ? THEN 1 ELSE 0 END) as reconciliation_orders_count', [ShippingCollectionStatus::ReconciliationRequired->value])
            ->first();

        $totalDue = Decimal::fromNumeric($totals->total_cod_due ?? 0, Decimal::MONEY_SCALE);
        $totalRemitted = Decimal::fromNumeric($totals->total_remitted ?? 0, Decimal::MONEY_SCALE);
        $totalDeducted = Decimal::fromNumeric($totals->total_deducted ?? 0, Decimal::MONEY_SCALE);
        $settled = Decimal::add($totalRemitted, $totalDeducted, Decimal::MONEY_SCALE);
        $remaining = Decimal::sub($totalDue, $settled, Decimal::MONEY_SCALE);

        $remittances = ShippingRemittance::query()
            ->where('shipping_company_id', $company->id)
            ->with(['paymentMethod:id,name,type'])
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(static fn (ShippingRemittance $r): array => [
                'id' => $r->id,
                'remittance_number' => $r->remittance_number,
                'remittance_date' => $r->remittance_date->toDateString(),
                'reference_number' => $r->reference_number,
                'payment_method_name' => $r->paymentMethod?->name,
                'gross_settled_amount' => (float) $r->gross_settled_amount,
                'net_received_amount' => (float) $r->net_received_amount,
                'total_deductions_amount' => (float) $r->total_deductions_amount,
                'status' => $r->status instanceof ShippingRemittanceStatus ? $r->status->value : $r->status,
            ])
            ->values();

        return [
            'company' => $this->presentCompany($company, $totalDue, $totalRemitted, $totalDeducted, (int) ($totals->open_orders_count ?? 0)),
            'reconciliation_orders_count' => (int) ($totals->reconciliation_orders_count ?? 0),
            'remaining_balance' => (float) $remaining,
            'remittances' => $remittances,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentCompany(
        ShippingCompany $company,
        ?string $dueOverride = null,
        ?string $remittedOverride = null,
        ?string $deductedOverride = null,
        ?int $openCountOverride = null,
    ): array {
        $totalDue = Decimal::fromNumeric($dueOverride ?? ($company->getAttribute('total_cod_due') ?? 0), Decimal::MONEY_SCALE);
        $totalRemitted = Decimal::fromNumeric($remittedOverride ?? ($company->getAttribute('total_remitted') ?? 0), Decimal::MONEY_SCALE);
        $totalDeducted = Decimal::fromNumeric($deductedOverride ?? ($company->getAttribute('total_deducted') ?? 0), Decimal::MONEY_SCALE);
        $settled = Decimal::add($totalRemitted, $totalDeducted, Decimal::MONEY_SCALE);
        $remaining = Decimal::sub($totalDue, $settled, Decimal::MONEY_SCALE);

        return [
            'id' => $company->id,
            'name' => $company->name,
            'code' => $company->code,
            'phone' => $company->phone,
            'email' => $company->email,
            'contact_person' => $company->contact_person,
            'receivable_account_id' => $company->receivable_account_id,
            'receivable_account' => $company->receivableAccount ? [
                'id' => $company->receivableAccount->id,
                'code' => $company->receivableAccount->code,
                'name' => $company->receivableAccount->name,
            ] : null,
            'default_commission_rate' => $company->default_commission_rate !== null ? (float) $company->default_commission_rate : null,
            'is_active' => (bool) $company->is_active,
            'notes' => $company->notes,
            'total_cod_due' => (float) $totalDue,
            'total_remitted' => (float) $totalRemitted,
            'total_deducted' => (float) $totalDeducted,
            'remaining_balance' => (float) $remaining,
            'open_orders_count' => $openCountOverride ?? (int) ($company->getAttribute('open_orders_count') ?? 0),
            'created_at' => $company->created_at?->toIso8601String(),
        ];
    }
}
