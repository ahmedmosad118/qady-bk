<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\Store\StoreBookPresenter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreCatalogController extends Controller
{
    public function __construct(
        private readonly StoreBookPresenter $bookPresenter,
    ) {}

    /**
     * Public storefront parent categories (active + show_in_shop = true) with shop-visible subcategories and visible book counts.
     * Supports optional pagination via ?page= and ?per_page= while preserving the full list when omitted.
     */
    public function categories(Request $request): JsonResponse
    {
        $query = ProductCategory::query()
            ->visibleInShop()
            ->whereNull('parent_id')
            ->with([
                'media',
                'children' => fn ($q) => $q
                    ->visibleInShop()
                    ->with('media')
                    ->withCount(['products as books_count' => fn ($pq) => $pq->visibleInShop()])
                    ->orderBy('name'),
            ])
            ->withCount(['products as direct_books_count' => fn ($pq) => $pq->visibleInShop()])
            ->orderBy('name');

        $mapCategory = function (ProductCategory $parent): array {
            $children = $parent->children->map(fn (ProductCategory $child): array => [
                'id' => $child->id,
                'name' => $child->name,
                'parent_id' => $child->parent_id,
                'image_url' => $child->image_url,
                'books_count' => (int) $child->books_count,
            ])->values();

            $totalCount = (int) $parent->direct_books_count + $children->sum('books_count');

            return [
                'id' => $parent->id,
                'name' => $parent->name,
                'parent_id' => null,
                'image_url' => $parent->image_url,
                'books_count' => $totalCount,
                'children' => $children,
            ];
        };

        if ($request->has('page') || $request->has('per_page')) {
            return $this->mappedPaginatedResponse($query->paginate($this->resolvePerPage($request)), $mapCategory);
        }

        return response()->json([
            'success' => true,
            'data' => $query->get()->map($mapCategory)->values(),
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
            ->select('products.*')
            ->visibleInShop()
            ->with(['category.parent', 'media'])
            ->withStoreAvailableQuantity();

        if ($categoryId > 0) {
            $category = ProductCategory::query()
                ->visibleInShop()
                ->where(function ($q): void {
                    $q->whereNull('parent_id')
                        ->orWhereHas('parent', fn ($pq) => $pq->visibleInShop());
                })
                ->find($categoryId);

            if ($category === null) {
                $query->whereRaw('1 = 0');
            } else {
                $childIds = ProductCategory::query()
                    ->visibleInShop()
                    ->where('parent_id', $category->id)
                    ->pluck('id')
                    ->all();

                $categoryIds = array_merge([$category->id], $childIds);
                $query->whereIn('category_id', $categoryIds);
            }
        }

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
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
            'newest' => $query->orderByDesc('publication_year')->orderByDesc('products.id'),
            'price-asc' => $query->orderByRaw('COALESCE(discount_price, selling_price) asc')->orderByDesc('products.id'),
            'price-desc' => $query->orderByRaw('COALESCE(discount_price, selling_price) desc')->orderByDesc('products.id'),
            default => $query->orderByDemand(),
        };

        if ($request->has('page') || $request->has('per_page')) {
            return $this->mappedPaginatedResponse(
                $query->paginate($this->resolvePerPage($request)),
                fn (Product $product): array => $this->bookPresenter->present($product),
            );
        }

        $books = $query->limit(200)->get()
            ->map(fn (Product $product): array => $this->bookPresenter->present($product))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $books,
        ]);
    }

    private function resolvePerPage(Request $request): int
    {
        return max(1, min(100, $request->integer('per_page', 12)));
    }

    private function mappedPaginatedResponse(LengthAwarePaginator $paginator, callable $mapper): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $paginator->getCollection()->map($mapper)->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    /**
     * "You may also like" books manually chosen for a shop-visible book, in their chosen order.
     */
    public function relatedBooks(Product $product): JsonResponse
    {
        if (! $product->is_active || ! $product->show_in_shop) {
            abort(404);
        }

        $books = $product->relatedProducts()
            ->visibleInShop()
            ->with(['category.parent', 'media'])
            ->withStoreAvailableQuantity()
            ->get()
            ->map(fn (Product $related): array => $this->bookPresenter->present($related))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $books,
        ]);
    }
}
