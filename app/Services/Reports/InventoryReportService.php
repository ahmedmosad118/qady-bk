<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\WarehouseStock;
use App\Support\Decimal;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class InventoryReportService
{
    public const LOW_STOCK_THRESHOLD = 5;

    /**
     * Build paginated inventory valuation and stock alert report.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getReport(array $filters): array
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 20), 1), 100);
        $page = max((int) ($filters['page'] ?? 1), 1);

        $baseQuery = $this->buildStockQuery($filters);

        $summaryRow = DB::query()
            ->fromSub(clone $baseQuery, 'stock_rows')
            ->selectRaw(
                'COUNT(*) as products_count, '.
                'COALESCE(SUM(quantity), 0) as total_quantity, '.
                'COALESCE(SUM(cost_value), 0) as total_cost_value, '.
                'COALESCE(SUM(retail_value), 0) as total_retail_value, '.
                'SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock_count, '.
                'SUM(CASE WHEN quantity > 0 AND quantity <= ? THEN 1 ELSE 0 END) as low_stock_count',
                [self::LOW_STOCK_THRESHOLD]
            )
            ->first();

        $total = (int) ($summaryRow->products_count ?? 0);
        $lastPage = max((int) ceil($total / $perPage), 1);
        $currentPage = min($page, $lastPage);

        $rows = (clone $baseQuery)
            ->orderBy('quantity')
            ->orderBy('product_name')
            ->forPage($currentPage, $perPage)
            ->get();

        $totalCost = Decimal::fromNumeric($summaryRow->total_cost_value ?? 0, Decimal::MONEY_SCALE);
        $totalRetail = Decimal::fromNumeric($summaryRow->total_retail_value ?? 0, Decimal::MONEY_SCALE);
        $potentialProfit = Decimal::sub($totalRetail, $totalCost, Decimal::MONEY_SCALE);

        return [
            'summary' => [
                'products_count' => $total,
                'total_quantity' => Decimal::fromNumeric($summaryRow->total_quantity ?? 0, Decimal::QUANTITY_SCALE),
                'total_cost_value' => $totalCost,
                'total_retail_value' => $totalRetail,
                'potential_profit' => $potentialProfit,
                'out_of_stock_count' => (int) ($summaryRow->out_of_stock_count ?? 0),
                'low_stock_count' => (int) ($summaryRow->low_stock_count ?? 0),
                'low_stock_threshold' => self::LOW_STOCK_THRESHOLD,
            ],
            'items' => $rows->map(fn (object $row): array => $this->formatRow($row))->all(),
            'meta' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function getExportRows(array $filters): array
    {
        return $this->buildStockQuery($filters)
            ->orderBy('quantity')
            ->orderBy('product_name')
            ->limit(5000)
            ->get()
            ->map(fn (object $row): array => $this->formatRow($row))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function buildStockQuery(array $filters): QueryBuilder
    {
        $warehouseId = ! empty($filters['warehouse_id']) ? (int) $filters['warehouse_id'] : null;

        $stockSub = WarehouseStock::query()
            ->selectRaw('product_id, COALESCE(SUM(quantity), 0) as qty')
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->groupBy('product_id');

        $query = Product::query()
            ->where('products.is_active', true)
            ->leftJoinSub($stockSub, 'ws', 'ws.product_id', '=', 'products.id')
            ->leftJoin('product_categories', 'product_categories.id', '=', 'products.category_id')
            ->selectRaw(
                'products.id as product_id, '.
                'products.name as product_name, '.
                'products.barcode, '.
                'products.author, '.
                'products.publisher, '.
                "COALESCE(product_categories.name, '-') as category_name, ".
                'products.purchase_price, '.
                'products.selling_price, '.
                'COALESCE(ws.qty, 0) as quantity, '.
                '(COALESCE(ws.qty, 0) * products.purchase_price) as cost_value, '.
                '(COALESCE(ws.qty, 0) * products.selling_price) as retail_value'
            )
            ->toBase();

        if (! empty($filters['category_id'])) {
            $categoryId = (int) $filters['category_id'];
            $query->where(function (QueryBuilder $q) use ($categoryId): void {
                $q->where('products.category_id', $categoryId)
                    ->orWhereIn(
                        'products.category_id',
                        ProductCategory::query()->select('id')->where('parent_id', $categoryId)->toBase()
                    );
            });
        }

        $stockStatus = (string) ($filters['stock_status'] ?? 'all');
        if ($stockStatus === 'out_of_stock') {
            $query->whereRaw('COALESCE(ws.qty, 0) <= 0');
        } elseif ($stockStatus === 'low_stock') {
            $query->whereRaw('COALESCE(ws.qty, 0) > 0 AND COALESCE(ws.qty, 0) <= ?', [self::LOW_STOCK_THRESHOLD]);
        } elseif ($stockStatus === 'in_stock') {
            $query->whereRaw('COALESCE(ws.qty, 0) > 0');
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function (QueryBuilder $q) use ($search): void {
                $q->where('products.name', 'like', "%{$search}%")
                    ->orWhere('products.barcode', 'like', "%{$search}%")
                    ->orWhere('products.author', 'like', "%{$search}%")
                    ->orWhere('products.publisher', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRow(object $row): array
    {
        $qty = Decimal::fromNumeric($row->quantity ?? 0, Decimal::QUANTITY_SCALE);
        $costValue = Decimal::fromNumeric($row->cost_value ?? 0, Decimal::MONEY_SCALE);
        $retailValue = Decimal::fromNumeric($row->retail_value ?? 0, Decimal::MONEY_SCALE);
        $potentialProfit = Decimal::sub($retailValue, $costValue, Decimal::MONEY_SCALE);

        $status = 'in_stock';
        if (Decimal::comp($qty, '0', Decimal::QUANTITY_SCALE) <= 0) {
            $status = 'out_of_stock';
        } elseif (Decimal::comp($qty, (string) self::LOW_STOCK_THRESHOLD, Decimal::QUANTITY_SCALE) <= 0) {
            $status = 'low_stock';
        }

        return [
            'product_id' => (int) $row->product_id,
            'name' => (string) $row->product_name,
            'barcode' => (string) ($row->barcode ?? ''),
            'author' => (string) ($row->author ?? ''),
            'publisher' => (string) ($row->publisher ?? ''),
            'category_name' => (string) ($row->category_name ?? '-'),
            'purchase_price' => Decimal::fromNumeric($row->purchase_price ?? 0, Decimal::MONEY_SCALE),
            'selling_price' => Decimal::fromNumeric($row->selling_price ?? 0, Decimal::MONEY_SCALE),
            'quantity' => $qty,
            'cost_value' => $costValue,
            'retail_value' => $retailValue,
            'potential_profit' => $potentialProfit,
            'stock_status' => $status,
        ];
    }
}
