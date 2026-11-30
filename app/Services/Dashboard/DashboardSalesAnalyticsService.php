<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\PosReturn;
use App\Models\PosReturnItem;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Models\Product;
use App\Support\Decimal;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class DashboardSalesAnalyticsService
{
    private const TOP_LIMIT = 8;

    /**
     * Build sales KPIs, trend series, and product/category performance.
     *
     * @param  array{from: Carbon, to: Carbon, prev_from: Carbon, prev_to: Carbon, days: int}  $range
     * @return array<string, mixed>
     */
    public function getAnalytics(array $range): array
    {
        $currentSummary = $this->summarizePeriod($range['from'], $range['to']);
        $previousSummary = $this->summarizePeriod($range['prev_from'], $range['prev_to']);

        $salesGrowthPct = $this->calculateGrowthPercentage(
            $currentSummary['net_sales'],
            $previousSummary['net_sales'],
        );

        $marginDeltaPts = ($currentSummary['gross_margin_pct'] !== null && $previousSummary['gross_margin_pct'] !== null)
            ? Decimal::sub($currentSummary['gross_margin_pct'], $previousSummary['gross_margin_pct'], 2)
            : null;

        $productBreakdown = $this->getProductPerformance($range['from'], $range['to']);

        return [
            'kpis' => [
                'gross_sales' => $currentSummary['gross_sales'],
                'total_returns' => $currentSummary['total_returns'],
                'net_sales' => $currentSummary['net_sales'],
                'prev_net_sales' => $previousSummary['net_sales'],
                'sales_growth_pct' => $salesGrowthPct,
                'sales_count' => $currentSummary['sales_count'],
                'prev_sales_count' => $previousSummary['sales_count'],
                'returns_count' => $currentSummary['returns_count'],
                'average_invoice_value' => $currentSummary['average_invoice_value'],
                'prev_average_invoice_value' => $previousSummary['average_invoice_value'],
                'estimated_cogs' => $currentSummary['estimated_cogs'],
                'estimated_gross_profit' => $currentSummary['estimated_gross_profit'],
                'prev_estimated_gross_profit' => $previousSummary['estimated_gross_profit'],
                'gross_margin_pct' => $currentSummary['gross_margin_pct'],
                'prev_gross_margin_pct' => $previousSummary['gross_margin_pct'],
                'gross_margin_delta_pts' => $marginDeltaPts,
                'gross_profit_is_estimated' => true,
            ],
            'trend' => $this->buildDailyTrend($range['from'], $range['to'], $range['prev_from'], $range['prev_to']),
            'top_selling_products' => $productBreakdown['top_selling'],
            'highest_revenue_products' => $productBreakdown['highest_revenue'],
            'low_margin_high_revenue_products' => $productBreakdown['low_margin_high_revenue'],
            'top_categories' => $this->getCategoryPerformance($productBreakdown['all_products']),
        ];
    }

    /**
     * Summarize sales, returns, and estimated COGS for a single period.
     *
     * @return array<string, mixed>
     */
    private function summarizePeriod(Carbon $from, Carbon $to): array
    {
        $salesRow = PosSale::query()
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw('COUNT(id) as sales_count, COALESCE(SUM(grand_total), 0) as gross_sales')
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

        $salesCount = (int) ($salesRow->sales_count ?? 0);
        $returnsCount = (int) ($returnsRow->returns_count ?? 0);
        $grossSales = Decimal::fromNumeric($salesRow->gross_sales ?? 0, Decimal::MONEY_SCALE);
        $totalReturns = Decimal::fromNumeric($returnsRow->total_returns ?? 0, Decimal::MONEY_SCALE);
        $netSales = Decimal::sub($grossSales, $totalReturns, Decimal::MONEY_SCALE);

        $avgInvoice = $salesCount > 0
            ? Decimal::div($grossSales, (string) $salesCount, Decimal::MONEY_SCALE)
            : '0.00';

        $soldCost = Decimal::fromNumeric($soldCostRaw ?? 0, Decimal::MONEY_SCALE);
        $returnedCost = Decimal::fromNumeric($returnedCostRaw ?? 0, Decimal::MONEY_SCALE);
        $estimatedCogs = Decimal::max(Decimal::sub($soldCost, $returnedCost, Decimal::MONEY_SCALE), '0.00', Decimal::MONEY_SCALE);

        $estimatedGrossProfit = Decimal::sub($netSales, $estimatedCogs, Decimal::MONEY_SCALE);
        $grossMarginPct = Decimal::comp($netSales, '0', Decimal::MONEY_SCALE) > 0
            ? Decimal::mul(Decimal::div($estimatedGrossProfit, $netSales, Decimal::CALCULATION_SCALE), '100', Decimal::MONEY_SCALE)
            : null;

        return [
            'sales_count' => $salesCount,
            'returns_count' => $returnsCount,
            'gross_sales' => $grossSales,
            'total_returns' => $totalReturns,
            'net_sales' => $netSales,
            'average_invoice_value' => $avgInvoice,
            'estimated_cogs' => $estimatedCogs,
            'estimated_gross_profit' => $estimatedGrossProfit,
            'gross_margin_pct' => $grossMarginPct,
        ];
    }

    /**
     * Build aligned daily trend buckets for current and previous periods.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildDailyTrend(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $currentDailySales = PosSale::query()
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw('DATE(sold_at) as day_date, COUNT(id) as tx_count, COALESCE(SUM(grand_total), 0) as total')
            ->groupBy(DB::raw('DATE(sold_at)'))
            ->get()
            ->keyBy('day_date');

        $currentDailyReturns = PosReturn::query()
            ->whereBetween('returned_at', [$from, $to])
            ->selectRaw('DATE(returned_at) as day_date, COALESCE(SUM(total_returned), 0) as total')
            ->groupBy(DB::raw('DATE(returned_at)'))
            ->pluck('total', 'day_date');

        $prevDailySales = PosSale::query()
            ->whereBetween('sold_at', [$prevFrom, $prevTo])
            ->selectRaw('DATE(sold_at) as day_date, COALESCE(SUM(grand_total), 0) as total')
            ->groupBy(DB::raw('DATE(sold_at)'))
            ->pluck('total', 'day_date');

        $prevDailyReturns = PosReturn::query()
            ->whereBetween('returned_at', [$prevFrom, $prevTo])
            ->selectRaw('DATE(returned_at) as day_date, COALESCE(SUM(total_returned), 0) as total')
            ->groupBy(DB::raw('DATE(returned_at)'))
            ->pluck('total', 'day_date');

        $currentDays = [];
        foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $day) {
            $currentDays[] = $day->toDateString();
        }

        $prevDays = [];
        foreach (CarbonPeriod::create($prevFrom->copy()->startOfDay(), $prevTo->copy()->startOfDay()) as $day) {
            $prevDays[] = $day->toDateString();
        }

        $series = [];
        foreach ($currentDays as $index => $dateStr) {
            $saleRow = $currentDailySales->get($dateStr);
            $gross = Decimal::fromNumeric($saleRow->total ?? 0, Decimal::MONEY_SCALE);
            $ret = Decimal::fromNumeric($currentDailyReturns->get($dateStr, 0), Decimal::MONEY_SCALE);
            $net = Decimal::sub($gross, $ret, Decimal::MONEY_SCALE);

            $prevDateStr = $prevDays[$index] ?? null;
            $prevNet = '0.00';
            if ($prevDateStr !== null) {
                $prevGross = Decimal::fromNumeric($prevDailySales->get($prevDateStr, 0), Decimal::MONEY_SCALE);
                $prevRet = Decimal::fromNumeric($prevDailyReturns->get($prevDateStr, 0), Decimal::MONEY_SCALE);
                $prevNet = Decimal::sub($prevGross, $prevRet, Decimal::MONEY_SCALE);
            }

            $series[] = [
                'date' => $dateStr,
                'prev_date' => $prevDateStr,
                'net_sales' => $net,
                'prev_net_sales' => $prevNet,
                'sales_count' => (int) ($saleRow->tx_count ?? 0),
            ];
        }

        return $series;
    }

    /**
     * Aggregate net sales quantity, revenue, and estimated profit per product.
     *
     * @return array{
     *     all_products: array<int, array<string, mixed>>,
     *     top_selling: array<int, array<string, mixed>>,
     *     highest_revenue: array<int, array<string, mixed>>,
     *     low_margin_high_revenue: array<int, array<string, mixed>>
     * }
     */
    private function getProductPerformance(Carbon $from, Carbon $to): array
    {
        $soldRows = PosSaleItem::query()
            ->join('pos_sales', 'pos_sales.id', '=', 'pos_sale_items.sale_id')
            ->whereBetween('pos_sales.sold_at', [$from, $to])
            ->groupBy('pos_sale_items.product_id')
            ->selectRaw(
                'pos_sale_items.product_id, '.
                'COALESCE(SUM(pos_sale_items.quantity), 0) as sold_qty, '.
                'COALESCE(SUM(pos_sale_items.total - pos_sale_items.allocated_invoice_discount), 0) as sold_revenue'
            )
            ->get()
            ->keyBy('product_id');

        if ($soldRows->isEmpty()) {
            return [
                'all_products' => [],
                'top_selling' => [],
                'highest_revenue' => [],
                'low_margin_high_revenue' => [],
            ];
        }

        $returnRows = PosReturnItem::query()
            ->join('pos_returns', 'pos_returns.id', '=', 'pos_return_items.pos_return_id')
            ->whereBetween('pos_returns.returned_at', [$from, $to])
            ->whereIn('pos_return_items.product_id', $soldRows->keys()->all())
            ->groupBy('pos_return_items.product_id')
            ->selectRaw(
                'pos_return_items.product_id, '.
                'COALESCE(SUM(pos_return_items.quantity), 0) as returned_qty, '.
                'COALESCE(SUM(pos_return_items.refund_amount), 0) as returned_revenue'
            )
            ->get()
            ->keyBy('product_id');

        $products = Product::query()
            ->withTrashed()
            ->with('category:id,name')
            ->whereIn('id', $soldRows->keys()->all())
            ->get(['id', 'name', 'author', 'barcode', 'category_id', 'purchase_price', 'selling_price'])
            ->keyBy('id');

        $all = [];
        foreach ($soldRows as $productId => $soldRow) {
            $product = $products->get($productId);
            if (! $product) {
                continue;
            }

            $retRow = $returnRows->get($productId);
            $netQty = Decimal::max(
                Decimal::sub(
                    Decimal::fromNumeric($soldRow->sold_qty ?? 0, Decimal::QUANTITY_SCALE),
                    Decimal::fromNumeric($retRow->returned_qty ?? 0, Decimal::QUANTITY_SCALE),
                    Decimal::QUANTITY_SCALE
                ),
                '0.000',
                Decimal::QUANTITY_SCALE
            );

            $netRevenue = Decimal::sub(
                Decimal::fromNumeric($soldRow->sold_revenue ?? 0, Decimal::MONEY_SCALE),
                Decimal::fromNumeric($retRow->returned_revenue ?? 0, Decimal::MONEY_SCALE),
                Decimal::MONEY_SCALE
            );

            $unitCost = Decimal::fromNumeric($product->purchase_price ?? 0, Decimal::MONEY_SCALE);
            $estCost = Decimal::mul($netQty, $unitCost, Decimal::MONEY_SCALE);
            $estProfit = Decimal::sub($netRevenue, $estCost, Decimal::MONEY_SCALE);
            $estMargin = Decimal::comp($netRevenue, '0', Decimal::MONEY_SCALE) > 0
                ? Decimal::mul(Decimal::div($estProfit, $netRevenue, Decimal::CALCULATION_SCALE), '100', Decimal::MONEY_SCALE)
                : null;

            $all[] = [
                'product_id' => (int) $productId,
                'name' => $product->name,
                'author' => $product->author,
                'barcode' => $product->barcode,
                'category_id' => $product->category_id,
                'category_name' => $product->category?->name,
                'quantity_sold' => $netQty,
                'net_revenue' => $netRevenue,
                'estimated_profit' => $estProfit,
                'estimated_margin_pct' => $estMargin,
            ];
        }

        $topSelling = $all;
        usort($topSelling, static fn (array $a, array $b): int => Decimal::comp($b['quantity_sold'], $a['quantity_sold'], Decimal::QUANTITY_SCALE));

        $highestRevenue = $all;
        usort($highestRevenue, static fn (array $a, array $b): int => Decimal::comp($b['net_revenue'], $a['net_revenue'], Decimal::MONEY_SCALE));

        $lowMarginHighRevenue = array_values(array_filter(
            array_slice($highestRevenue, 0, 10),
            static fn (array $item): bool => $item['estimated_margin_pct'] !== null
                && Decimal::comp($item['net_revenue'], '0', Decimal::MONEY_SCALE) > 0
                && Decimal::comp($item['estimated_margin_pct'], '15.00', Decimal::MONEY_SCALE) < 0
        ));

        return [
            'all_products' => $all,
            'top_selling' => array_slice($topSelling, 0, self::TOP_LIMIT),
            'highest_revenue' => array_slice($highestRevenue, 0, self::TOP_LIMIT),
            'low_margin_high_revenue' => array_slice($lowMarginHighRevenue, 0, 5),
        ];
    }

    /**
     * Aggregate category performance from already-computed product metrics (zero extra DB queries).
     *
     * @param  array<int, array<string, mixed>>  $allProducts
     * @return array<int, array<string, mixed>>
     */
    private function getCategoryPerformance(array $allProducts): array
    {
        if ($allProducts === []) {
            return [];
        }

        $grouped = [];
        foreach ($allProducts as $item) {
            $catId = $item['category_id'] ?? 0;
            if (! isset($grouped[$catId])) {
                $grouped[$catId] = [
                    'category_id' => $item['category_id'],
                    'category_name' => $item['category_name'],
                    'quantity_sold' => '0.000',
                    'net_revenue' => '0.00',
                    'estimated_profit' => '0.00',
                    'estimated_margin_pct' => null,
                ];
            }

            $grouped[$catId]['quantity_sold'] = Decimal::add($grouped[$catId]['quantity_sold'], $item['quantity_sold'], Decimal::QUANTITY_SCALE);
            $grouped[$catId]['net_revenue'] = Decimal::add($grouped[$catId]['net_revenue'], $item['net_revenue'], Decimal::MONEY_SCALE);
            $grouped[$catId]['estimated_profit'] = Decimal::add($grouped[$catId]['estimated_profit'], $item['estimated_profit'], Decimal::MONEY_SCALE);
        }

        $categories = array_values($grouped);
        foreach ($categories as &$cat) {
            if (Decimal::comp($cat['net_revenue'], '0', Decimal::MONEY_SCALE) > 0) {
                $cat['estimated_margin_pct'] = Decimal::mul(
                    Decimal::div($cat['estimated_profit'], $cat['net_revenue'], Decimal::CALCULATION_SCALE),
                    '100',
                    Decimal::MONEY_SCALE
                );
            }
        }
        unset($cat);

        usort($categories, static fn (array $a, array $b): int => Decimal::comp($b['net_revenue'], $a['net_revenue'], Decimal::MONEY_SCALE));

        return array_slice($categories, 0, self::TOP_LIMIT);
    }

    private function calculateGrowthPercentage(string $current, string $previous): ?string
    {
        $prevComp = Decimal::comp($previous, '0', Decimal::MONEY_SCALE);
        if ($prevComp === 0) {
            return Decimal::comp($current, '0', Decimal::MONEY_SCALE) === 0 ? '0.00' : null;
        }

        $diff = Decimal::sub($current, $previous, Decimal::MONEY_SCALE);

        return Decimal::mul(Decimal::div($diff, $previous, Decimal::CALCULATION_SCALE), '100', Decimal::MONEY_SCALE);
    }
}
