<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Store\ShippingCollectionStatus;
use App\Enums\Store\ShippingRemittanceStatus;
use App\Models\ShippingCompany;
use App\Models\ShippingRemittance;
use App\Models\ShippingRemittanceDeduction;
use App\Models\StoreOrder;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StoreShippingReportService
{
    /**
     * Build comprehensive shipping collections, balances, deductions, and reconciliation report.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function summary(array $filters = []): array
    {
        $companyId = ! empty($filters['shipping_company_id']) ? (int) $filters['shipping_company_id'] : null;
        $collectionStatus = trim((string) ($filters['collection_status'] ?? ''));
        $dateFrom = ! empty($filters['date_from']) ? Carbon::parse((string) $filters['date_from'])->toDateString() : null;
        $dateTo = ! empty($filters['date_to']) ? Carbon::parse((string) $filters['date_to'])->toDateString() : null;

        $orderAggregates = StoreOrder::query()
            ->select([
                'shipping_company_id',
                DB::raw('COUNT(*) as cod_orders_count'),
                DB::raw('COALESCE(SUM(cod_due_amount), 0) as total_cod_due'),
                DB::raw('COALESCE(SUM(remitted_amount), 0) as total_remitted'),
                DB::raw('COALESCE(SUM(deducted_amount), 0) as total_deducted'),
                DB::raw('SUM(CASE WHEN collection_status = ? THEN 1 ELSE 0 END) as pending_count'),
                DB::raw('SUM(CASE WHEN collection_status = ? THEN 1 ELSE 0 END) as partial_count'),
                DB::raw('SUM(CASE WHEN collection_status = ? THEN 1 ELSE 0 END) as reconciliation_count'),
            ])
            ->addBinding([
                ShippingCollectionStatus::PendingCollection->value,
                ShippingCollectionStatus::PartiallyRemitted->value,
                ShippingCollectionStatus::ReconciliationRequired->value,
            ], 'select')
            ->whereNotNull('shipping_company_id')
            ->where('payment_method', 'cash')
            ->when($dateFrom !== null, fn ($q) => $q->whereDate('delivered_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($q) => $q->whereDate('delivered_at', '<=', $dateTo))
            ->groupBy('shipping_company_id');

        $companyBalances = ShippingCompany::query()
            ->leftJoinSub($orderAggregates, 'ord_agg', function ($join): void {
                $join->on('shipping_companies.id', '=', 'ord_agg.shipping_company_id');
            })
            ->when($companyId !== null, fn ($q) => $q->where('shipping_companies.id', $companyId))
            ->select([
                'shipping_companies.id',
                'shipping_companies.name',
                'shipping_companies.code',
                'shipping_companies.is_active',
                DB::raw('COALESCE(ord_agg.cod_orders_count, 0) as cod_orders_count'),
                DB::raw('COALESCE(ord_agg.total_cod_due, 0) as total_cod_due'),
                DB::raw('COALESCE(ord_agg.total_remitted, 0) as total_remitted'),
                DB::raw('COALESCE(ord_agg.total_deducted, 0) as total_deducted'),
                DB::raw('COALESCE(ord_agg.pending_count, 0) as pending_count'),
                DB::raw('COALESCE(ord_agg.partial_count, 0) as partial_count'),
                DB::raw('COALESCE(ord_agg.reconciliation_count, 0) as reconciliation_count'),
            ])
            ->orderBy('shipping_companies.name')
            ->get()
            ->map(function (ShippingCompany $row): array {
                $due = Decimal::fromNumeric($row->getAttribute('total_cod_due') ?? 0, Decimal::MONEY_SCALE);
                $remitted = Decimal::fromNumeric($row->getAttribute('total_remitted') ?? 0, Decimal::MONEY_SCALE);
                $deducted = Decimal::fromNumeric($row->getAttribute('total_deducted') ?? 0, Decimal::MONEY_SCALE);
                $remaining = Decimal::sub($due, Decimal::add($remitted, $deducted, Decimal::MONEY_SCALE), Decimal::MONEY_SCALE);

                return [
                    'id' => $row->id,
                    'name' => $row->name,
                    'code' => $row->code,
                    'is_active' => (bool) $row->is_active,
                    'cod_orders_count' => (int) ($row->getAttribute('cod_orders_count') ?? 0),
                    'total_cod_due' => (float) $due,
                    'total_remitted' => (float) $remitted,
                    'total_deducted' => (float) $deducted,
                    'remaining_balance' => (float) $remaining,
                    'pending_count' => (int) ($row->getAttribute('pending_count') ?? 0),
                    'partial_count' => (int) ($row->getAttribute('partial_count') ?? 0),
                    'reconciliation_count' => (int) ($row->getAttribute('reconciliation_count') ?? 0),
                ];
            })
            ->values();

        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $grandDue = $zero;
        $grandRemitted = $zero;
        $grandDeducted = $zero;

        foreach ($companyBalances as $cb) {
            $grandDue = Decimal::add($grandDue, Decimal::fromNumeric($cb['total_cod_due'], Decimal::MONEY_SCALE), Decimal::MONEY_SCALE);
            $grandRemitted = Decimal::add($grandRemitted, Decimal::fromNumeric($cb['total_remitted'], Decimal::MONEY_SCALE), Decimal::MONEY_SCALE);
            $grandDeducted = Decimal::add($grandDeducted, Decimal::fromNumeric($cb['total_deducted'], Decimal::MONEY_SCALE), Decimal::MONEY_SCALE);
        }
        $grandRemaining = Decimal::sub($grandDue, Decimal::add($grandRemitted, $grandDeducted, Decimal::MONEY_SCALE), Decimal::MONEY_SCALE);

        $openStatuses = [
            ShippingCollectionStatus::PendingCollection->value,
            ShippingCollectionStatus::PartiallyRemitted->value,
            ShippingCollectionStatus::ReconciliationRequired->value,
        ];

        $openOrders = StoreOrder::query()
            ->with('shippingCompany:id,name,code')
            ->where('payment_method', 'cash')
            ->when($companyId !== null, fn ($q) => $q->where('shipping_company_id', $companyId))
            ->when(
                $collectionStatus !== '' && in_array($collectionStatus, ShippingCollectionStatus::values(), true),
                fn ($q) => $q->where('collection_status', $collectionStatus),
                fn ($q) => $q->whereIn('collection_status', $openStatuses)
            )
            ->when($dateFrom !== null, fn ($q) => $q->whereDate('delivered_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($q) => $q->whereDate('delivered_at', '<=', $dateTo))
            ->orderByDesc('delivered_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (StoreOrder $order): array {
                $due = Decimal::fromNumeric($order->cod_due_amount, Decimal::MONEY_SCALE);
                $settled = Decimal::add(
                    Decimal::fromNumeric($order->remitted_amount, Decimal::MONEY_SCALE),
                    Decimal::fromNumeric($order->deducted_amount, Decimal::MONEY_SCALE),
                    Decimal::MONEY_SCALE
                );
                $remaining = Decimal::sub($due, $settled, Decimal::MONEY_SCALE);

                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'customer_name' => $order->customer_name,
                    'shipping_company_id' => $order->shipping_company_id,
                    'shipping_company_name' => $order->shippingCompany?->name,
                    'tracking_number' => $order->tracking_number,
                    'status' => $order->status,
                    'collection_status' => $order->collection_status instanceof ShippingCollectionStatus
                        ? $order->collection_status->value
                        : $order->collection_status,
                    'cod_due_amount' => (float) $due,
                    'remitted_amount' => (float) $order->remitted_amount,
                    'deducted_amount' => (float) $order->deducted_amount,
                    'remaining_balance' => (float) $remaining,
                    'delivered_at' => $order->delivered_at?->toIso8601String(),
                ];
            })
            ->values();

        $deductionsByReason = ShippingRemittanceDeduction::query()
            ->join('shipping_remittances', 'shipping_remittances.id', '=', 'shipping_remittance_deductions.shipping_remittance_id')
            ->where('shipping_remittances.status', ShippingRemittanceStatus::Posted->value)
            ->when($companyId !== null, fn ($q) => $q->where('shipping_remittances.shipping_company_id', $companyId))
            ->when($dateFrom !== null, fn ($q) => $q->whereDate('shipping_remittances.remittance_date', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($q) => $q->whereDate('shipping_remittances.remittance_date', '<=', $dateTo))
            ->select([
                'shipping_remittance_deductions.reason',
                DB::raw('COUNT(*) as entries_count'),
                DB::raw('COALESCE(SUM(shipping_remittance_deductions.amount), 0) as total_amount'),
            ])
            ->groupBy('shipping_remittance_deductions.reason')
            ->get()
            ->map(static fn ($row): array => [
                'reason' => is_object($row->reason) ? $row->reason->value : (string) $row->reason,
                'entries_count' => (int) $row->entries_count,
                'total_amount' => (float) $row->total_amount,
            ])
            ->values();

        $recentRemittances = ShippingRemittance::query()
            ->with(['shippingCompany:id,name,code', 'paymentMethod:id,name,type'])
            ->where('status', ShippingRemittanceStatus::Posted->value)
            ->when($companyId !== null, fn ($q) => $q->where('shipping_company_id', $companyId))
            ->when($dateFrom !== null, fn ($q) => $q->whereDate('remittance_date', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($q) => $q->whereDate('remittance_date', '<=', $dateTo))
            ->latest('remittance_date')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(static fn (ShippingRemittance $r): array => [
                'id' => $r->id,
                'remittance_number' => $r->remittance_number,
                'remittance_date' => $r->remittance_date->toDateString(),
                'shipping_company_name' => $r->shippingCompany?->name,
                'payment_method_name' => $r->paymentMethod?->name,
                'reference_number' => $r->reference_number,
                'gross_settled_amount' => (float) $r->gross_settled_amount,
                'net_received_amount' => (float) $r->net_received_amount,
                'total_deductions_amount' => (float) $r->total_deductions_amount,
            ])
            ->values();

        return [
            'kpis' => [
                'total_cod_due' => (float) $grandDue,
                'total_remitted' => (float) $grandRemitted,
                'total_deducted' => (float) $grandDeducted,
                'remaining_balance' => (float) $grandRemaining,
            ],
            'company_balances' => $companyBalances,
            'open_orders' => $openOrders,
            'deductions_by_reason' => $deductionsByReason,
            'recent_remittances' => $recentRemittances,
        ];
    }
}
