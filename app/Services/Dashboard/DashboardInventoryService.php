<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\StockMovementDirection;
use App\Models\PosSaleItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\WarehouseStock;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardInventoryService
{
    public const LOW_STOCK_THRESHOLD = 5;

    private const LIST_LIMIT = 10;

    private const SLOW_MOVING_DAYS = 30;

    /**
     * Build inventory intelligence: current stock valuation, alerts, slow-moving items, and period movements.
     *
     * @param  array{from: Carbon, to: Carbon}  $range
     * @return array<string, mixed>
     */
    public function getInventoryOverview(array $range): array
    {
        $stockTotals = WarehouseStock::query()
            ->join('products', 'products.id', '=', 'warehouse_stocks.product_id')
            ->whereNull('products.deleted_at')
            ->selectRaw(
                'COALESCE(SUM(warehouse_stocks.quantity), 0) as total_quantity, '.
                'COALESCE(SUM(warehouse_stocks.quantity * products.purchase_price), 0) as total_cost_value'
            )
            ->toBase()
            ->first();

        $totalQuantity = Decimal::fromNumeric($stockTotals->total_quantity ?? 0, Decimal::QUANTITY_SCALE);
        $totalCostValue = Decimal::fromNumeric($stockTotals->total_cost_value ?? 0, Decimal::MONEY_SCALE);

        $activeProductsCount = Product::query()->active()->count();

        // Aggregate stock per active product in one query
        $stockPerProductSub = WarehouseStock::query()
            ->selectRaw('product_id, COALESCE(SUM(quantity), 0) as stock_qty')
            ->groupBy('product_id');

        $outOfStockQuery = Product::query()
            ->active()
            ->leftJoinSub($stockPerProductSub, 'ws', 'ws.product_id', '=', 'products.id')
            ->whereRaw('COALESCE(ws.stock_qty, 0) <= 0');

        $outOfStockCount = (clone $outOfStockQuery)->count();
        $outOfStockItems = (clone $outOfStockQuery)
            ->with('category:id,name')
            ->orderBy('products.name')
            ->limit(self::LIST_LIMIT)
            ->get(['products.id', 'products.name', 'products.author', 'products.barcode', 'products.category_id', 'products.purchase_price', 'products.selling_price', DB::raw('COALESCE(ws.stock_qty, 0) as stock_qty')])
            ->map(fn (Product $p): array => $this->formatStockItem($p))
            ->all();

        $lowStockQuery = Product::query()
            ->active()
            ->joinSub($stockPerProductSub, 'ws', 'ws.product_id', '=', 'products.id')
            ->where('ws.stock_qty', '>', 0)
            ->where('ws.stock_qty', '<=', self::LOW_STOCK_THRESHOLD);

        $lowStockCount = (clone $lowStockQuery)->count();
        $lowStockItems = (clone $lowStockQuery)
            ->with('category:id,name')
            ->orderBy('ws.stock_qty')
            ->orderBy('products.name')
            ->limit(self::LIST_LIMIT)
            ->get(['products.id', 'products.name', 'products.author', 'products.barcode', 'products.category_id', 'products.purchase_price', 'products.selling_price', 'ws.stock_qty'])
            ->map(fn (Product $p): array => $this->formatStockItem($p))
            ->all();

        $slowMoving = $this->getSlowMovingProducts($range['to'], $stockPerProductSub);
        $movements = $this->getMovementSummary($range['from'], $range['to']);

        $negativeMarginCount = Product::query()
            ->active()
            ->whereColumn('purchase_price', '>=', 'selling_price')
            ->where('selling_price', '>', 0)
            ->count();

        return [
            'summary' => [
                'active_products_count' => $activeProductsCount,
                'total_quantity' => $totalQuantity,
                'total_cost_value' => $totalCostValue,
                'valuation_method' => 'current_purchase_price',
                'wac_available' => false,
                'low_stock_threshold' => self::LOW_STOCK_THRESHOLD,
                'low_stock_count' => $lowStockCount,
                'out_of_stock_count' => $outOfStockCount,
                'slow_moving_count' => $slowMoving['count'],
                'slow_moving_value' => $slowMoving['total_value'],
                'slow_moving_days' => self::SLOW_MOVING_DAYS,
                'negative_margin_products_count' => $negativeMarginCount,
            ],
            'movements' => $movements,
            'low_stock_items' => $lowStockItems,
            'out_of_stock_items' => $outOfStockItems,
            'slow_moving_items' => $slowMoving['items'],
        ];
    }

    /**
     * Identify active products with stock on hand that had zero POS sales in the last 30 days.
     *
     * @return array{count: int, total_value: string, items: array<int, array<string, mixed>>}
     */
    private function getSlowMovingProducts(Carbon $asOf, $stockPerProductSub): array
    {
        $cutoff = $asOf->copy()->subDays(self::SLOW_MOVING_DAYS)->startOfDay();

        $soldProductIdsSub = PosSaleItem::query()
            ->join('pos_sales', 'pos_sales.id', '=', 'pos_sale_items.sale_id')
            ->where('pos_sales.sold_at', '>=', $cutoff)
            ->where('pos_sales.sold_at', '<=', $asOf)
            ->select('pos_sale_items.product_id')
            ->distinct();

        $baseQuery = Product::query()
            ->active()
            ->joinSub($stockPerProductSub, 'ws', 'ws.product_id', '=', 'products.id')
            ->where('ws.stock_qty', '>', 0)
            ->whereNotIn('products.id', $soldProductIdsSub);

        $totals = (clone $baseQuery)
            ->selectRaw('COUNT(products.id) as cnt, COALESCE(SUM(ws.stock_qty * products.purchase_price), 0) as total_val')
            ->toBase()
            ->first();

        $items = (clone $baseQuery)
            ->with('category:id,name')
            ->orderByRaw('(ws.stock_qty * products.purchase_price) DESC')
            ->limit(self::LIST_LIMIT)
            ->get([
                'products.id',
                'products.name',
                'products.author',
                'products.barcode',
                'products.category_id',
                'products.purchase_price',
                'products.selling_price',
                'ws.stock_qty',
            ])
            ->map(fn (Product $p): array => $this->formatStockItem($p))
            ->all();

        return [
            'count' => (int) ($totals->cnt ?? 0),
            'total_value' => Decimal::fromNumeric($totals->total_val ?? 0, Decimal::MONEY_SCALE),
            'items' => $items,
        ];
    }

    /**
     * Summarize stock movements in the selected period using a single GROUP BY query.
     *
     * @return array<string, mixed>
     */
    private function getMovementSummary(Carbon $from, Carbon $to): array
    {
        $rows = StockMovement::query()
            ->whereDate('movement_date', '>=', $from->toDateString())
            ->whereDate('movement_date', '<=', $to->toDateString())
            ->groupBy('direction')
            ->selectRaw('direction, COUNT(id) as tx_count, COALESCE(SUM(quantity), 0) as total_qty')
            ->get()
            ->keyBy(fn (StockMovement $m): string => $m->direction instanceof StockMovementDirection ? $m->direction->value : (string) $m->direction);

        $inbound = $rows->get(StockMovementDirection::INBOUND->value);
        $outbound = $rows->get(StockMovementDirection::OUTBOUND->value);

        return [
            'inbound_qty' => Decimal::fromNumeric($inbound->total_qty ?? 0, Decimal::QUANTITY_SCALE),
            'inbound_count' => (int) ($inbound->tx_count ?? 0),
            'outbound_qty' => Decimal::fromNumeric($outbound->total_qty ?? 0, Decimal::QUANTITY_SCALE),
            'outbound_count' => (int) ($outbound->tx_count ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatStockItem(Product $product): array
    {
        $qty = Decimal::fromNumeric($product->getAttribute('stock_qty') ?? 0, Decimal::QUANTITY_SCALE);
        $cost = Decimal::fromNumeric($product->purchase_price ?? 0, Decimal::MONEY_SCALE);

        return [
            'product_id' => $product->id,
            'name' => $product->name,
            'author' => $product->author,
            'barcode' => $product->barcode,
            'category_name' => $product->category?->name,
            'quantity' => $qty,
            'purchase_price' => $cost,
            'selling_price' => Decimal::fromNumeric($product->selling_price ?? 0, Decimal::MONEY_SCALE),
            'stock_value' => Decimal::mul($qty, $cost, Decimal::MONEY_SCALE),
        ];
    }
}
