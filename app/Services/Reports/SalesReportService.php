<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\PosReturn;
use App\Models\PosReturnItem;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Services\Dashboard\DashboardDateRangeResolver;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class SalesReportService
{
    public const GROUP_BY_OPTIONS = [
        'book',
        'author',
        'publisher',
        'category',
        'cashier',
        'payment_method',
    ];

    public function __construct(
        protected DashboardDateRangeResolver $dateRangeResolver,
    ) {}

    /**
     * Build paginated sales & book performance report with summary KPIs.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getReport(array $filters): array
    {
        $range = $this->dateRangeResolver->resolve($filters);
        $requestedGroupBy = (string) ($filters['group_by'] ?? 'book');
        $groupBy = in_array($requestedGroupBy, self::GROUP_BY_OPTIONS, true) ? $requestedGroupBy : 'book';
        $search = trim((string) ($filters['search'] ?? ''));
        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        $summary = $this->buildSummary($range['from'], $range['to']);
        $paginated = $this->queryGroupedRows($range['from'], $range['to'], $groupBy, $search, $perPage, $page);

        return [
            'period' => [
                'preset' => $range['preset'],
                'date_from' => $range['from']->toDateString(),
                'date_to' => $range['to']->toDateString(),
            ],
            'group_by' => $groupBy,
            'summary' => $summary,
            'items' => $paginated['items'],
            'meta' => $paginated['meta'],
        ];
    }

    /**
     * Return all rows for Excel export (unpaginated, capped safely).
     *
     * @param  array<string, mixed>  $filters
     * @return array{group_by: string, rows: array<int, array<string, mixed>>}
     */
    public function getExportRows(array $filters): array
    {
        $range = $this->dateRangeResolver->resolve($filters);
        $requestedGroupBy = (string) ($filters['group_by'] ?? 'book');
        $groupBy = in_array($requestedGroupBy, self::GROUP_BY_OPTIONS, true) ? $requestedGroupBy : 'book';
        $search = trim((string) ($filters['search'] ?? ''));

        $result = $this->queryGroupedRows($range['from'], $range['to'], $groupBy, $search, 5000, 1);

        return [
            'group_by' => $groupBy,
            'rows' => $result['items'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSummary(Carbon $from, Carbon $to): array
    {
        $salesRow = PosSale::query()
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw(
                'COUNT(id) as sales_count, '.
                'COALESCE(SUM(subtotal), 0) as subtotal_sum, '.
                'COALESCE(SUM(items_discount_total + invoice_discount_amount), 0) as discount_total, '.
                'COALESCE(SUM(grand_total), 0) as gross_sales'
            )
            ->toBase()
            ->first();

        $returnsRow = PosReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->selectRaw('COUNT(id) as returns_count, COALESCE(SUM(total_returned), 0) as total_returns')
            ->toBase()
            ->first();

        $soldCostRaw = PosSaleItem::query()
            ->join('pos_sales', 'pos_sales.id', '=', 'pos_sale_items.sale_id')
            ->join('products', 'products.id', '=', 'pos_sale_items.product_id')
            ->whereBetween('pos_sales.sold_at', [$from, $to])
            ->selectRaw('COALESCE(SUM(pos_sale_items.quantity * products.purchase_price), 0) as total_cost')
            ->value('total_cost');

        $returnedCostRaw = PosReturnItem::query()
            ->join('pos_returns', 'pos_returns.id', '=', 'pos_return_items.pos_return_id')
            ->join('products', 'products.id', '=', 'pos_return_items.product_id')
            ->whereBetween('pos_returns.returned_at', [$from, $to])
            ->selectRaw('COALESCE(SUM(pos_return_items.quantity * products.purchase_price), 0) as total_cost')
            ->value('total_cost');

        $grossSales = Decimal::fromNumeric($salesRow->gross_sales ?? 0, Decimal::MONEY_SCALE);
        $totalReturns = Decimal::fromNumeric($returnsRow->total_returns ?? 0, Decimal::MONEY_SCALE);
        $netSales = Decimal::sub($grossSales, $totalReturns, Decimal::MONEY_SCALE);
        $discountTotal = Decimal::fromNumeric($salesRow->discount_total ?? 0, Decimal::MONEY_SCALE);

        $soldCost = Decimal::fromNumeric($soldCostRaw ?? 0, Decimal::MONEY_SCALE);
        $returnedCost = Decimal::fromNumeric($returnedCostRaw ?? 0, Decimal::MONEY_SCALE);
        $estimatedCogs = Decimal::max(Decimal::sub($soldCost, $returnedCost, Decimal::MONEY_SCALE), '0.00', Decimal::MONEY_SCALE);
        $estimatedProfit = Decimal::sub($netSales, $estimatedCogs, Decimal::MONEY_SCALE);
        $marginPct = Decimal::comp($netSales, '0', Decimal::MONEY_SCALE) > 0
            ? Decimal::mul(Decimal::div($estimatedProfit, $netSales, Decimal::CALCULATION_SCALE), '100', Decimal::MONEY_SCALE)
            : '0.00';

        return [
            'sales_count' => (int) ($salesRow->sales_count ?? 0),
            'returns_count' => (int) ($returnsRow->returns_count ?? 0),
            'gross_sales' => $grossSales,
            'discount_total' => $discountTotal,
            'total_returns' => $totalReturns,
            'net_sales' => $netSales,
            'estimated_cogs' => $estimatedCogs,
            'estimated_profit' => $estimatedProfit,
            'gross_margin_pct' => $marginPct,
        ];
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    private function queryGroupedRows(
        Carbon $from,
        Carbon $to,
        string $groupBy,
        string $search,
        int $perPage,
        int $page,
    ): array {
        if (in_array($groupBy, ['cashier', 'payment_method'], true)) {
            return $this->queryInvoiceLevelGrouping($from, $to, $groupBy, $search, $perPage, $page);
        }

        return $this->queryItemLevelGrouping($from, $to, $groupBy, $search, $perPage, $page);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    private function queryInvoiceLevelGrouping(
        Carbon $from,
        Carbon $to,
        string $groupBy,
        string $search,
        int $perPage,
        int $page,
    ): array {
        $query = DB::table('pos_sales')
            ->whereBetween('pos_sales.sold_at', [$from, $to]);

        if ($groupBy === 'cashier') {
            $query->leftJoin('users', 'users.id', '=', 'pos_sales.created_by')
                ->selectRaw(
                    'COALESCE(pos_sales.created_by, 0) as group_key, '.
                    "COALESCE(users.name, '-') as group_label, ".
                    "'' as secondary_label, ".
                    'COUNT(pos_sales.id) as invoices_count, '.
                    'COALESCE(SUM(pos_sales.subtotal), 0) as gross_amount, '.
                    'COALESCE(SUM(pos_sales.items_discount_total + pos_sales.invoice_discount_amount), 0) as discount_amount, '.
                    'COALESCE(SUM(pos_sales.grand_total), 0) as net_amount, '.
                    '0 as estimated_cost'
                )
                ->groupBy('pos_sales.created_by', 'users.name');

            if ($search !== '') {
                $query->where('users.name', 'like', "%{$search}%");
            }
        } else {
            $query->leftJoin('payment_methods', 'payment_methods.id', '=', 'pos_sales.payment_method_id')
                ->selectRaw(
                    'COALESCE(pos_sales.payment_method_id, 0) as group_key, '.
                    "COALESCE(payment_methods.name, '-') as group_label, ".
                    "COALESCE(payment_methods.type, '') as secondary_label, ".
                    'COUNT(pos_sales.id) as invoices_count, '.
                    'COALESCE(SUM(pos_sales.subtotal), 0) as gross_amount, '.
                    'COALESCE(SUM(pos_sales.items_discount_total + pos_sales.invoice_discount_amount), 0) as discount_amount, '.
                    'COALESCE(SUM(pos_sales.grand_total), 0) as net_amount, '.
                    '0 as estimated_cost'
                )
                ->groupBy('pos_sales.payment_method_id', 'payment_methods.name', 'payment_methods.type');

            if ($search !== '') {
                $query->where('payment_methods.name', 'like', "%{$search}%");
            }
        }

        $query->orderByDesc('net_amount');

        return $this->paginateBaseQuery($query, $perPage, $page, false);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    private function queryItemLevelGrouping(
        Carbon $from,
        Carbon $to,
        string $groupBy,
        string $search,
        int $perPage,
        int $page,
    ): array {
        $query = DB::table('pos_sale_items')
            ->join('pos_sales', 'pos_sales.id', '=', 'pos_sale_items.sale_id')
            ->join('products', 'products.id', '=', 'pos_sale_items.product_id')
            ->leftJoin('product_categories', 'product_categories.id', '=', 'products.category_id')
            ->whereBetween('pos_sales.sold_at', [$from, $to]);

        if ($search !== '') {
            $query->where(function (QueryBuilder $q) use ($search): void {
                $q->where('products.name', 'like', "%{$search}%")
                    ->orWhere('products.author', 'like', "%{$search}%")
                    ->orWhere('products.publisher', 'like', "%{$search}%")
                    ->orWhere('products.barcode', 'like', "%{$search}%")
                    ->orWhere('product_categories.name', 'like', "%{$search}%");
            });
        }

        match ($groupBy) {
            'author' => $query
                ->selectRaw(
                    "COALESCE(NULLIF(TRIM(products.author), ''), '-') as group_key, ".
                    "COALESCE(NULLIF(TRIM(products.author), ''), '-') as group_label, ".
                    "'' as secondary_label, ".
                    'COUNT(DISTINCT pos_sale_items.sale_id) as invoices_count, '.
                    'COALESCE(SUM(pos_sale_items.quantity), 0) as qty_sold, '.
                    'COALESCE(SUM(pos_sale_items.subtotal), 0) as gross_amount, '.
                    'COALESCE(SUM(pos_sale_items.discount_amount + pos_sale_items.allocated_invoice_discount), 0) as discount_amount, '.
                    'COALESCE(SUM(pos_sale_items.total - pos_sale_items.allocated_invoice_discount), 0) as net_amount, '.
                    'COALESCE(SUM(pos_sale_items.quantity * products.purchase_price), 0) as estimated_cost'
                )
                ->groupBy(DB::raw("COALESCE(NULLIF(TRIM(products.author), ''), '-')")),
            'publisher' => $query
                ->selectRaw(
                    "COALESCE(NULLIF(TRIM(products.publisher), ''), '-') as group_key, ".
                    "COALESCE(NULLIF(TRIM(products.publisher), ''), '-') as group_label, ".
                    "'' as secondary_label, ".
                    'COUNT(DISTINCT pos_sale_items.sale_id) as invoices_count, '.
                    'COALESCE(SUM(pos_sale_items.quantity), 0) as qty_sold, '.
                    'COALESCE(SUM(pos_sale_items.subtotal), 0) as gross_amount, '.
                    'COALESCE(SUM(pos_sale_items.discount_amount + pos_sale_items.allocated_invoice_discount), 0) as discount_amount, '.
                    'COALESCE(SUM(pos_sale_items.total - pos_sale_items.allocated_invoice_discount), 0) as net_amount, '.
                    'COALESCE(SUM(pos_sale_items.quantity * products.purchase_price), 0) as estimated_cost'
                )
                ->groupBy(DB::raw("COALESCE(NULLIF(TRIM(products.publisher), ''), '-')")),
            'category' => $query
                ->selectRaw(
                    'COALESCE(products.category_id, 0) as group_key, '.
                    "COALESCE(product_categories.name, '-') as group_label, ".
                    "'' as secondary_label, ".
                    'COUNT(DISTINCT pos_sale_items.sale_id) as invoices_count, '.
                    'COALESCE(SUM(pos_sale_items.quantity), 0) as qty_sold, '.
                    'COALESCE(SUM(pos_sale_items.subtotal), 0) as gross_amount, '.
                    'COALESCE(SUM(pos_sale_items.discount_amount + pos_sale_items.allocated_invoice_discount), 0) as discount_amount, '.
                    'COALESCE(SUM(pos_sale_items.total - pos_sale_items.allocated_invoice_discount), 0) as net_amount, '.
                    'COALESCE(SUM(pos_sale_items.quantity * products.purchase_price), 0) as estimated_cost'
                )
                ->groupBy('products.category_id', 'product_categories.name'),
            default => $query
                ->selectRaw(
                    'products.id as group_key, '.
                    'products.name as group_label, '.
                    "COALESCE(NULLIF(TRIM(products.author), ''), COALESCE(product_categories.name, '')) as secondary_label, ".
                    'COUNT(DISTINCT pos_sale_items.sale_id) as invoices_count, '.
                    'COALESCE(SUM(pos_sale_items.quantity), 0) as qty_sold, '.
                    'COALESCE(SUM(pos_sale_items.subtotal), 0) as gross_amount, '.
                    'COALESCE(SUM(pos_sale_items.discount_amount + pos_sale_items.allocated_invoice_discount), 0) as discount_amount, '.
                    'COALESCE(SUM(pos_sale_items.total - pos_sale_items.allocated_invoice_discount), 0) as net_amount, '.
                    'COALESCE(SUM(pos_sale_items.quantity * products.purchase_price), 0) as estimated_cost'
                )
                ->groupBy('products.id', 'products.name', 'products.author', 'product_categories.name'),
        };

        $query->orderByDesc('net_amount');

        return $this->paginateBaseQuery($query, $perPage, $page, true);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    private function paginateBaseQuery(QueryBuilder $query, int $perPage, int $page, bool $hasItemCost): array
    {
        $total = DB::query()->fromSub(clone $query, 'grouped_rows')->count();
        $lastPage = max((int) ceil($total / $perPage), 1);
        $currentPage = min($page, $lastPage);

        $rows = $query->forPage($currentPage, $perPage)->get();

        $items = $rows->map(function (object $row) use ($hasItemCost): array {
            $net = Decimal::fromNumeric($row->net_amount ?? 0, Decimal::MONEY_SCALE);
            $cost = $hasItemCost
                ? Decimal::fromNumeric($row->estimated_cost ?? 0, Decimal::MONEY_SCALE)
                : '0.00';
            $profit = $hasItemCost ? Decimal::sub($net, $cost, Decimal::MONEY_SCALE) : null;
            $marginPct = ($hasItemCost && Decimal::comp($net, '0', Decimal::MONEY_SCALE) > 0)
                ? Decimal::mul(Decimal::div($profit, $net, Decimal::CALCULATION_SCALE), '100', Decimal::MONEY_SCALE)
                : null;

            return [
                'group_key' => (string) ($row->group_key ?? ''),
                'label' => (string) ($row->group_label ?? '-'),
                'secondary_label' => (string) ($row->secondary_label ?? ''),
                'invoices_count' => (int) ($row->invoices_count ?? 0),
                'qty_sold' => $hasItemCost ? Decimal::fromNumeric($row->qty_sold ?? 0, Decimal::QUANTITY_SCALE) : null,
                'gross_amount' => Decimal::fromNumeric($row->gross_amount ?? 0, Decimal::MONEY_SCALE),
                'discount_amount' => Decimal::fromNumeric($row->discount_amount ?? 0, Decimal::MONEY_SCALE),
                'net_amount' => $net,
                'estimated_cost' => $hasItemCost ? $cost : null,
                'estimated_profit' => $profit,
                'margin_pct' => $marginPct,
            ];
        })->all();

        return [
            'items' => $items,
            'meta' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }
}
