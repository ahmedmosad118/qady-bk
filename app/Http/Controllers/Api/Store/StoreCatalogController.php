<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreCatalogController extends Controller
{
    /**
     * Public storefront parent categories with active subcategories and visible book counts.
     */
    public function categories(): JsonResponse
    {
        $parents = ProductCategory::query()
            ->active()
            ->whereNull('parent_id')
            ->with([
                'children' => fn ($q) => $q
                    ->active()
                    ->withCount(['products as books_count' => fn ($pq) => $pq->visibleInShop()])
                    ->orderBy('name'),
            ])
            ->withCount(['products as direct_books_count' => fn ($pq) => $pq->visibleInShop()])
            ->orderBy('name')
            ->get();

        $data = $parents->map(function (ProductCategory $parent): array {
            $children = $parent->children->map(fn (ProductCategory $child): array => [
                'id' => $child->id,
                'name' => $child->name,
                'parent_id' => $child->parent_id,
                'books_count' => (int) $child->books_count,
            ])->values();

            $totalCount = (int) $parent->direct_books_count + $children->sum('books_count');

            return [
                'id' => $parent->id,
                'name' => $parent->name,
                'parent_id' => null,
                'books_count' => $totalCount,
                'children' => $children,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Public storefront books (only active + show_in_shop = true) with active warehouse stock totals.
     */
    public function books(Request $request): JsonResponse
    {
        $categoryId = $request->integer('category_id');
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $year = $request->integer('year');
        $publisher = mb_substr(trim((string) $request->query('publisher', '')), 0, 120);
        $sort = (string) $request->query('sort', 'featured');

        $query = Product::query()
            ->visibleInShop()
            ->with(['category.parent'])
            ->withSum(
                ['warehouseStocks as available_qty' => fn ($q) => $q->whereHas('warehouse', fn ($wq) => $wq->active())],
                'quantity'
            );

        if ($categoryId > 0) {
            $childIds = ProductCategory::query()
                ->active()
                ->where('parent_id', $categoryId)
                ->pluck('id')
                ->all();

            $categoryIds = array_merge([$categoryId], $childIds);
            $query->whereIn('category_id', $categoryIds);
        }

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('author', 'like', $like)
                    ->orWhere('publisher', 'like', $like)
                    ->orWhere('barcode', 'like', $like);
            });
        }

        if ($year > 0) {
            $query->where('publication_year', $year);
        }

        if ($publisher !== '' && $publisher !== 'all') {
            $query->where('publisher', $publisher);
        }

        match ($sort) {
            'newest' => $query->orderByDesc('publication_year')->orderByDesc('id'),
            'price-asc' => $query->orderBy('selling_price'),
            'price-desc' => $query->orderByDesc('selling_price'),
            default => $query->orderByDesc('id'),
        };

        $books = $query->limit(200)->get()->map(function (Product $product): array {
            $qty = max(0, (int) floor((float) ($product->available_qty ?? 0)));
            $cat = $product->category;
            $parent = $cat?->parent;

            return [
                'id' => $product->id,
                'title' => $product->name,
                'author' => $product->author ?: 'مكتبة دار القاضي',
                'publisher' => $product->publisher ?: 'مكتبة دار القاضي للنشر القانوني',
                'year' => $product->publication_year ?: (int) date('Y'),
                'volumes' => $product->edition ?: 'طبعة أصلية',
                'isbn' => $product->barcode ?: '',
                'price' => (float) $product->selling_price,
                'oldPrice' => null,
                'cover_image' => $product->cover_image,
                'category_id' => $product->category_id,
                'category' => $cat?->name ?? 'إصدارات عامة',
                'parent_category_id' => $parent?->id ?? $cat?->id,
                'parent_category_name' => $parent?->name ?? $cat?->name ?? 'إصدارات عامة',
                'available_qty' => $qty,
                'in_stock' => $qty > 0,
                'coverTheme' => 'crimson',
                'icon' => 'book',
                'description' => $product->edition
                    ? "{$product->name} — {$product->edition}"
                    : $product->name,
                'toc' => [],
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $books,
        ]);
    }
}
