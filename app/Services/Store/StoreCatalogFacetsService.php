<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class StoreCatalogFacetsService
{
    private const string VERSION_CACHE_KEY = 'store:catalog_facets:version';

    private const int CACHE_TTL_MINUTES = 30;

    /**
     * Retrieve distinct storefront filter facets (years, publishers, authors) and global counts.
     *
     * @return array{
     *     years: list<int>,
     *     publishers: list<string>,
     *     authors: list<string>,
     *     total_books: int,
     *     total_categories: int
     * }
     */
    public function getFacets(?int $categoryId = null): array
    {
        $scopeKey = ($categoryId !== null && $categoryId > 0) ? "cat:{$categoryId}" : 'all';
        $version = (int) Cache::get(self::VERSION_CACHE_KEY, 1);
        $cacheKey = "store:catalog_facets:v{$version}:{$scopeKey}";

        return Cache::remember($cacheKey, now()->addMinutes(self::CACHE_TTL_MINUTES), function () use ($categoryId): array {
            $totalBooks = Product::query()->visibleInShop()->count();
            $totalCategories = ProductCategory::query()->visibleInShop()->whereNull('parent_id')->count();

            $baseQuery = Product::query()->visibleInShop();

            if ($categoryId !== null && $categoryId > 0) {
                $category = ProductCategory::query()
                    ->visibleInShop()
                    ->where(function (Builder $q): void {
                        $q->whereNull('parent_id')
                            ->orWhereHas('parent', fn (Builder $pq) => $pq->visibleInShop());
                    })
                    ->find($categoryId);

                if ($category === null) {
                    return [
                        'years' => [],
                        'publishers' => [],
                        'authors' => [],
                        'total_books' => $totalBooks,
                        'total_categories' => $totalCategories,
                    ];
                }

                $baseQuery->where(function (Builder $q) use ($category): void {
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

            $years = (clone $baseQuery)
                ->whereNotNull('publication_year')
                ->where('publication_year', '>', 0)
                ->distinct()
                ->orderByDesc('publication_year')
                ->pluck('publication_year')
                ->map(static fn ($year): int => (int) $year)
                ->values()
                ->all();

            $publishers = (clone $baseQuery)
                ->whereNotNull('publisher')
                ->whereRaw("TRIM(publisher) != ''")
                ->selectRaw('DISTINCT TRIM(publisher) as facet_value')
                ->pluck('facet_value')
                ->map(static fn ($val): string => trim((string) $val))
                ->filter(static fn (string $val): bool => $val !== '')
                ->unique()
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();

            $authors = (clone $baseQuery)
                ->whereNotNull('author')
                ->whereRaw("TRIM(author) != ''")
                ->selectRaw('DISTINCT TRIM(author) as facet_value')
                ->pluck('facet_value')
                ->map(static fn ($val): string => trim((string) $val))
                ->filter(static fn (string $val): bool => $val !== '')
                ->unique()
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();

            return [
                'years' => $years,
                'publishers' => $publishers,
                'authors' => $authors,
                'total_books' => $totalBooks,
                'total_categories' => $totalCategories,
            ];
        });
    }

    /**
     * Invalidate all cached storefront facet payloads via version bump.
     */
    public function clearCache(): void
    {
        $current = (int) Cache::get(self::VERSION_CACHE_KEY, 1);
        Cache::forever(self::VERSION_CACHE_KEY, $current + 1);
    }
}
