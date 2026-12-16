<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Store\StoreBookSort;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class StoreCatalogQueryService
{
    public function __construct(
        private readonly StoreBookPresenter $bookPresenter,
    ) {}

    /**
     * List visible-in-shop parent categories with visible children and book counts.
     *
     * @return Collection<int, array<string, mixed>>|LengthAwarePaginator
     */
    public function listCategories(Request $request): Collection|LengthAwarePaginator
    {
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);

        $query = $this->baseParentCategoryQuery();

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhereHas('children', fn (Builder $cq) => $cq->visibleInShop()->where('name', 'like', $like));
            });
        }

        if ($request->has('page') || $request->has('per_page')) {
            return $query->paginate($this->resolvePerPage($request));
        }

        return $query->get()->map(fn (ProductCategory $parent): array => $this->mapCategory($parent))->values();
    }

    /**
     * Find a single visible-in-shop parent category (or resolve parent if given a visible subcategory ID).
     *
     * @return array<string, mixed>|null
     */
    public function findVisibleCategory(int $categoryId): ?array
    {
        if ($categoryId <= 0) {
            return null;
        }

        $category = ProductCategory::query()
            ->visibleInShop()
            ->where(function (Builder $q): void {
                $q->whereNull('parent_id')
                    ->orWhereHas('parent', fn (Builder $pq) => $pq->visibleInShop());
            })
            ->find($categoryId);

        if ($category === null) {
            return null;
        }

        $parentId = $category->parent_id ?? $category->id;
        $parent = $this->baseParentCategoryQuery()->find($parentId);

        return $parent !== null ? $this->mapCategory($parent) : null;
    }

    /**
     * Query shop-visible books with filtering, logical sorting, and optional pagination.
     *
     * @return Collection<int, array<string, mixed>>|LengthAwarePaginator
     */
    public function listBooks(Request $request): Collection|LengthAwarePaginator
    {
        $categoryId = $request->integer('category_id');
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $year = $request->integer('year');
        $publisher = mb_substr(trim((string) $request->query('publisher', '')), 0, 120);
        $author = mb_substr(trim((string) $request->query('author', '')), 0, 120);
        $sort = StoreBookSort::fromQuery((string) $request->query('sort', ''));

        $query = Product::query()
            ->select('products.*')
            ->visibleInShop()
            ->with(['category.parent', 'media'])
            ->withStoreAvailableQuantity();

        if ($request->has('ids')) {
            $rawIds = $request->query('ids');
            $idList = is_array($rawIds) ? $rawIds : explode(',', (string) $rawIds);
            $ids = array_values(array_unique(array_slice(array_filter(
                array_map(static fn ($v): int => (int) trim((string) $v), $idList),
                static fn (int $id): bool => $id > 0
            ), 0, 100)));

            if ($ids === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('products.id', $ids);
            }
        }

        if ($categoryId > 0) {
            $category = ProductCategory::query()
                ->visibleInShop()
                ->where(function (Builder $q): void {
                    $q->whereNull('parent_id')
                        ->orWhereHas('parent', fn (Builder $pq) => $pq->visibleInShop());
                })
                ->find($categoryId);

            if ($category === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function (Builder $q) use ($category): void {
                    $q->where('products.category_id', $category->id)
                        ->orWhereIn(
                            'products.category_id',
                            ProductCategory::query()
                                ->select('id')
                                ->visibleInShop()
                                ->where('parent_id', $category->id)
                        );
                });
            }
        }

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('products.name', 'like', $like)
                    ->orWhere('products.author', 'like', $like)
                    ->orWhere('products.publisher', 'like', $like)
                    ->orWhere('products.barcode', 'like', $like);
            });
        }

        if ($year > 0) {
            $query->where('products.publication_year', $year);
        }

        if ($publisher !== '' && $publisher !== 'all') {
            $query->whereRaw('TRIM(products.publisher) = ?', [$publisher]);
        }

        if ($author !== '' && $author !== 'all') {
            $query->whereRaw('TRIM(products.author) = ?', [$author]);
        }

        $this->applySorting($query, $sort);

        if ($request->has('page') || $request->has('per_page')) {
            return $query->paginate($this->resolvePerPage($request));
        }

        return $query->limit(200)->get()
            ->map(fn (Product $product): array => $this->bookPresenter->present($product))
            ->values();
    }

    /**
     * Fetch a single shop-visible book with its author's total visible book count.
     *
     * @return array<string, mixed>|null
     */
    public function showBook(Product $product): ?array
    {
        if (! $product->is_active || ! $product->show_in_shop) {
            return null;
        }

        $loaded = Product::query()
            ->select('products.*')
            ->visibleInShop()
            ->whereKey($product->id)
            ->with(['category.parent', 'media'])
            ->withStoreAvailableQuantity()
            ->first();

        if ($loaded === null) {
            return null;
        }

        $author = trim((string) ($loaded->author ?? ''));
        $authorBooksCount = $author !== ''
            ? Product::query()->visibleInShop()->whereRaw('TRIM(author) = ?', [$author])->count()
            : 0;

        return array_merge(
            $this->bookPresenter->present($loaded),
            ['author_books_count' => $authorBooksCount]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function mapCategory(ProductCategory $parent): array
    {
        $children = $parent->children->map(static fn (ProductCategory $child): array => [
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
    }

    public function resolvePerPage(Request $request): int
    {
        return max(1, min(100, $request->integer('per_page', 12)));
    }

    private function baseParentCategoryQuery(): Builder
    {
        return ProductCategory::query()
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
    }

    private function applySorting(Builder $query, StoreBookSort $sort): void
    {
        match ($sort) {
            StoreBookSort::MostDemanded => $this->applyInStockPriority($query)->orderByDemand(),
            StoreBookSort::Latest => $this->applyInStockPriority($query)
                ->orderByDesc('products.created_at')
                ->orderByDesc('products.id'),
            StoreBookSort::Newest => $this->applyInStockPriority($query)
                ->orderByRaw('CASE WHEN products.publication_year IS NULL THEN 1 ELSE 0 END asc')
                ->orderByDesc('products.publication_year')
                ->orderByDesc('products.id'),
            StoreBookSort::Discounted => $query
                ->orderByRaw('CASE WHEN products.discount_price IS NOT NULL AND products.discount_price < products.selling_price THEN 0 ELSE 1 END asc')
                ->orderByRaw('CASE WHEN products.discount_price IS NOT NULL AND products.selling_price > 0 AND products.discount_price < products.selling_price THEN ((products.selling_price - products.discount_price) * 1.0) / products.selling_price ELSE 0 END desc')
                ->orderByDesc('products.id'),
            StoreBookSort::PriceAsc => $query
                ->orderByRaw('COALESCE(products.discount_price, products.selling_price) asc')
                ->orderByDesc('products.id'),
            StoreBookSort::PriceDesc => $query
                ->orderByRaw('COALESCE(products.discount_price, products.selling_price) desc')
                ->orderByDesc('products.id'),
        };
    }

    private function applyInStockPriority(Builder $query): Builder
    {
        return $query->orderByRaw(
            'CASE WHEN EXISTS (
                SELECT 1
                FROM warehouse_stocks ws
                INNER JOIN warehouses w ON w.id = ws.warehouse_id
                WHERE ws.product_id = products.id
                  AND w.is_active = 1
                  AND w.deleted_at IS NULL
                  AND ws.quantity > 0
            ) THEN 0 ELSE 1 END asc'
        );
    }
}
