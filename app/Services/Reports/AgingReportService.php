<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Payment\PaymentStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Models\PaymentAllocation;
use App\Models\PurchaseInvoice;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AgingReportService
{
    /**
     * Build Supplier Payables Aging Report from posted purchase invoices and posted payment allocations.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getReport(array $filters): array
    {
        $asOf = ! empty($filters['date_to'])
            ? Carbon::createFromFormat('Y-m-d', (string) $filters['date_to'])->endOfDay()
            : Carbon::now()->endOfDay();
        $search = trim((string) ($filters['search'] ?? ''));

        $allocationsSub = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.allocatable_type', PurchaseInvoice::class)
            ->where('payments.status', PaymentStatus::POSTED->value)
            ->groupBy('payment_allocations.allocatable_id')
            ->selectRaw('payment_allocations.allocatable_id as invoice_id, COALESCE(SUM(payment_allocations.allocated_amount), 0) as paid_amount');

        $invoices = PurchaseInvoice::query()
            ->join('contacts', 'contacts.id', '=', 'purchase_invoices.supplier_id')
            ->leftJoinSub($allocationsSub, 'alloc', 'alloc.invoice_id', '=', 'purchase_invoices.id')
            ->where('purchase_invoices.status', PurchaseInvoiceStatus::POSTED->value)
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($inner) use ($search): void {
                    $inner->where('contacts.name', 'like', "%{$search}%")
                        ->orWhere('contacts.phone', 'like', "%{$search}%")
                        ->orWhere('purchase_invoices.invoice_number', 'like', "%{$search}%");
                });
            })
            ->select([
                'purchase_invoices.id',
                'purchase_invoices.supplier_id',
                'contacts.name as supplier_name',
                'contacts.phone as supplier_phone',
                'purchase_invoices.invoice_date',
                'purchase_invoices.due_date',
                'purchase_invoices.total',
                DB::raw('COALESCE(alloc.paid_amount, 0) as paid_amount'),
            ])
            ->toBase()
            ->get();

        $grouped = [];
        $summary = [
            'suppliers_count' => 0,
            'invoices_count' => 0,
            'current' => '0.00',
            'days_1_30' => '0.00',
            'days_31_60' => '0.00',
            'days_61_90' => '0.00',
            'days_90_plus' => '0.00',
            'total_outstanding' => '0.00',
        ];

        $asOfDate = $asOf->copy()->startOfDay();

        foreach ($invoices as $inv) {
            $total = Decimal::fromNumeric($inv->total ?? 0, Decimal::MONEY_SCALE);
            $paid = Decimal::fromNumeric($inv->paid_amount ?? 0, Decimal::MONEY_SCALE);
            $remaining = Decimal::sub($total, $paid, Decimal::MONEY_SCALE);

            if (Decimal::comp($remaining, '0', Decimal::MONEY_SCALE) <= 0) {
                continue;
            }

            $dueRaw = $inv->due_date ?: $inv->invoice_date;
            $dueDate = Carbon::parse((string) $dueRaw)->startOfDay();
            $overdueDays = $dueDate->lt($asOfDate) ? (int) $dueDate->diffInDays($asOfDate) : 0;

            $bucket = match (true) {
                $overdueDays === 0 => 'current',
                $overdueDays <= 30 => 'days_1_30',
                $overdueDays <= 60 => 'days_31_60',
                $overdueDays <= 90 => 'days_61_90',
                default => 'days_90_plus',
            };

            $sid = (int) $inv->supplier_id;
            if (! isset($grouped[$sid])) {
                $grouped[$sid] = [
                    'supplier_id' => $sid,
                    'supplier_name' => (string) $inv->supplier_name,
                    'supplier_phone' => (string) ($inv->supplier_phone ?? ''),
                    'invoices_count' => 0,
                    'current' => '0.00',
                    'days_1_30' => '0.00',
                    'days_31_60' => '0.00',
                    'days_61_90' => '0.00',
                    'days_90_plus' => '0.00',
                    'total_outstanding' => '0.00',
                ];
            }

            $grouped[$sid]['invoices_count']++;
            $grouped[$sid][$bucket] = Decimal::add($grouped[$sid][$bucket], $remaining, Decimal::MONEY_SCALE);
            $grouped[$sid]['total_outstanding'] = Decimal::add($grouped[$sid]['total_outstanding'], $remaining, Decimal::MONEY_SCALE);

            $summary['invoices_count']++;
            $summary[$bucket] = Decimal::add($summary[$bucket], $remaining, Decimal::MONEY_SCALE);
            $summary['total_outstanding'] = Decimal::add($summary['total_outstanding'], $remaining, Decimal::MONEY_SCALE);
        }

        $items = array_values($grouped);
        usort($items, fn (array $a, array $b): int => Decimal::comp($b['total_outstanding'], $a['total_outstanding'], Decimal::MONEY_SCALE));
        $summary['suppliers_count'] = count($items);

        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);
        $totalCount = count($items);
        $lastPage = max((int) ceil($totalCount / $perPage), 1);
        $currentPage = min($page, $lastPage);
        $pagedItems = array_slice($items, ($currentPage - 1) * $perPage, $perPage);

        return [
            'as_of' => $asOfDate->toDateString(),
            'summary' => $summary,
            'items' => $pagedItems,
            'all_items' => $items,
            'meta' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $totalCount,
            ],
        ];
    }
}
