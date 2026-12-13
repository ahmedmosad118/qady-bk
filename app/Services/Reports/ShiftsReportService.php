<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\PosShift;
use App\Services\Dashboard\DashboardDateRangeResolver;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;

class ShiftsReportService
{
    public function __construct(
        protected DashboardDateRangeResolver $dateRangeResolver,
    ) {}

    /**
     * Build paginated POS shifts and cash variance report.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getReport(array $filters): array
    {
        $range = $this->dateRangeResolver->resolve($filters);
        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        $baseQuery = $this->buildFilteredQuery($filters, $range['from'], $range['to']);

        $summaryRow = (clone $baseQuery)
            ->selectRaw(
                'COUNT(id) as shifts_count, '.
                'SUM(CASE WHEN closed_at IS NULL THEN 1 ELSE 0 END) as open_count, '.
                'SUM(CASE WHEN closed_at IS NOT NULL THEN 1 ELSE 0 END) as closed_count, '.
                'COALESCE(SUM(opening_balance), 0) as total_opening, '.
                'COALESCE(SUM(expected_cash), 0) as total_expected, '.
                'COALESCE(SUM(actual_cash), 0) as total_actual, '.
                'COALESCE(SUM(difference), 0) as total_difference'
            )
            ->toBase()
            ->first();

        $paginator = (clone $baseQuery)
            ->with(['openedBy:id,name', 'closedBy:id,name'])
            ->withCount('sales')
            ->withSum('sales', 'grand_total')
            ->orderByDesc('opened_at')
            ->paginate($perPage, ['*'], 'page', $page);

        $items = $paginator->getCollection()->map(fn (PosShift $shift): array => $this->formatShift($shift))->all();

        return [
            'period' => [
                'preset' => $range['preset'],
                'date_from' => $range['from']->toDateString(),
                'date_to' => $range['to']->toDateString(),
            ],
            'summary' => [
                'shifts_count' => (int) ($summaryRow->shifts_count ?? 0),
                'open_count' => (int) ($summaryRow->open_count ?? 0),
                'closed_count' => (int) ($summaryRow->closed_count ?? 0),
                'total_opening' => Decimal::fromNumeric($summaryRow->total_opening ?? 0, Decimal::MONEY_SCALE),
                'total_expected' => Decimal::fromNumeric($summaryRow->total_expected ?? 0, Decimal::MONEY_SCALE),
                'total_actual' => Decimal::fromNumeric($summaryRow->total_actual ?? 0, Decimal::MONEY_SCALE),
                'total_difference' => Decimal::fromNumeric($summaryRow->total_difference ?? 0, Decimal::MONEY_SCALE),
            ],
            'items' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function getExportRows(array $filters): array
    {
        $range = $this->dateRangeResolver->resolve($filters);

        return $this->buildFilteredQuery($filters, $range['from'], $range['to'])
            ->with(['openedBy:id,name', 'closedBy:id,name'])
            ->withCount('sales')
            ->withSum('sales', 'grand_total')
            ->orderByDesc('opened_at')
            ->limit(5000)
            ->get()
            ->map(fn (PosShift $shift): array => $this->formatShift($shift))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function buildFilteredQuery(array $filters, mixed $from, mixed $to): Builder
    {
        $query = PosShift::query()->whereBetween('opened_at', [$from, $to]);

        if (! empty($filters['cashier_id'])) {
            $query->where('opened_by', (int) $filters['cashier_id']);
        }

        $status = (string) ($filters['status'] ?? '');
        if ($status === 'open') {
            $query->whereNull('closed_at');
        } elseif ($status === 'closed') {
            $query->whereNotNull('closed_at');
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('shift_number', 'like', "%{$search}%")
                    ->orWhereHas('openedBy', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatShift(PosShift $shift): array
    {
        return [
            'id' => $shift->id,
            'shift_number' => $shift->shift_number,
            'status' => $shift->closed_at === null ? 'open' : 'closed',
            'cashier_name' => $shift->openedBy?->name ?? '-',
            'closed_by_name' => $shift->closedBy?->name,
            'opened_at' => $shift->opened_at?->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'sales_count' => (int) ($shift->sales_count ?? 0),
            'sales_total' => Decimal::fromNumeric($shift->sales_sum_grand_total ?? 0, Decimal::MONEY_SCALE),
            'opening_balance' => Decimal::fromNumeric($shift->opening_balance ?? 0, Decimal::MONEY_SCALE),
            'expected_cash' => $shift->expected_cash !== null ? Decimal::fromNumeric($shift->expected_cash, Decimal::MONEY_SCALE) : null,
            'actual_cash' => $shift->actual_cash !== null ? Decimal::fromNumeric($shift->actual_cash, Decimal::MONEY_SCALE) : null,
            'difference' => $shift->difference !== null ? Decimal::fromNumeric($shift->difference, Decimal::MONEY_SCALE) : null,
        ];
    }
}
