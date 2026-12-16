<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\Store\StoreBookPresenter;
use App\Services\Store\StoreCatalogFacetsService;
use App\Services\Store\StoreCatalogQueryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreCatalogController extends Controller
{
    public function __construct(
        private readonly StoreBookPresenter $bookPresenter,
        private readonly StoreCatalogQueryService $queryService,
        private readonly StoreCatalogFacetsService $facetsService,
    ) {}

    /**
     * Public storefront parent categories (active + show_in_shop = true) with shop-visible subcategories and visible book counts.
     * Supports optional pagination via ?page= and ?per_page= and ?search= while preserving the full list when omitted.
     */
    public function categories(Request $request): JsonResponse
    {
        $result = $this->queryService->listCategories($request);

        if ($result instanceof LengthAwarePaginator) {
            return $this->mappedPaginatedResponse(
                $result,
                fn (ProductCategory $parent): array => $this->queryService->mapCategory($parent),
            );
        }

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Public storefront single category (resolves parent with children even when given a visible subcategory ID).
     */
    public function showCategory(int $category): JsonResponse
    {
        $data = $this->queryService->findVisibleCategory($category);

        if ($data === null) {
            abort(404);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Public storefront filter facets (years, publishers, authors) and global counts.
     */
    public function filters(Request $request): JsonResponse
    {
        $categoryId = $request->integer('category_id');

        return response()->json([
            'success' => true,
            'data' => $this->facetsService->getFacets($categoryId > 0 ? $categoryId : null),
        ]);
    }

    /**
     * Public storefront books (only active + show_in_shop = true) with active warehouse stock totals.
     */
    public function books(Request $request): JsonResponse
    {
        $result = $this->queryService->listBooks($request);

        if ($result instanceof LengthAwarePaginator) {
            return $this->mappedPaginatedResponse(
                $result,
                fn (Product $product): array => $this->bookPresenter->present($product),
            );
        }

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Public storefront single book details (including author_books_count).
     */
    public function showBook(Product $product): JsonResponse
    {
        $data = $this->queryService->showBook($product);

        if ($data === null) {
            abort(404);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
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
}
