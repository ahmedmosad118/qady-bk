<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Store\StoreHomeSectionCollectionSource;
use App\Enums\Store\StoreHomeSectionLinkSource;
use App\Enums\Store\StoreHomeSectionType;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreHomeSection;
use Illuminate\Support\Collection;

class StoreHomeSectionPublicService
{
    public function __construct(
        private readonly StoreBookPresenter $bookPresenter,
    ) {}

    /**
     * Retrieve enabled home page sections in display order for the public storefront.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPublicHomeSections(): array
    {
        $sections = StoreHomeSection::query()
            ->enabledSorted()
            ->with([
                'media',
                'linkCategory:id,name,is_active,show_in_shop',
                'categories' => fn ($query) => $query
                    ->visibleInShop()
                    ->with('media')
                    ->orderBy('store_home_section_category.sort_order'),
                'products' => fn ($query) => $query
                    ->select('products.*')
                    ->visibleInShop()
                    ->with(['category.parent', 'media'])
                    ->withStoreAvailableQuantity()
                    ->orderBy('store_home_section_product.sort_order'),
            ])
            ->get();

        if ($sections->isEmpty()) {
            return [];
        }

        return $sections->map(fn (StoreHomeSection $section): array => $this->presentPublicSection($section))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPublicSection(StoreHomeSection $section): array
    {
        if ($section->section_type === StoreHomeSectionType::PromoBanner) {
            return [
                'id' => $section->id,
                'section_type' => StoreHomeSectionType::PromoBanner->value,
                'title' => $section->title,
                'headline' => $section->headline ?: $section->title,
                'cta_label' => $section->cta_label ?: 'تسوق الآن',
                'media_type' => $section->media_type?->value ?? 'image',
                'banner_image_url' => $section->banner_image_url,
                'banner_video_url' => $section->banner_video_url,
                'link_source' => $section->link_source?->value,
                'link_category_id' => $section->link_category_id,
                'link_url' => $section->link_url,
                'resolved_link' => $this->resolveBannerLink($section),
            ];
        }

        if ($section->section_type === StoreHomeSectionType::AboutLibrary) {
            return [
                'id' => $section->id,
                'section_type' => StoreHomeSectionType::AboutLibrary->value,
                'title' => $section->title,
                'headline' => $section->headline,
                'subtitle' => $section->subtitle,
                'body' => $section->body,
                'cta_label' => $section->cta_label,
                'image_url' => $section->banner_image_url,
                'banner_image_url' => $section->banner_image_url,
                'link_source' => $section->link_source?->value,
                'link_category_id' => $section->link_category_id,
                'link_url' => $section->link_url,
                'resolved_link' => $section->link_source ? $this->resolveBannerLink($section) : null,
            ];
        }

        $limit = max(2, min(24, (int) ($section->items_limit ?: 8)));
        $categories = $section->enable_category_filter
            ? $section->categories->map(static fn (ProductCategory $cat): array => [
                'id' => $cat->id,
                'name' => $cat->name,
                'parent_id' => $cat->parent_id,
                'image_url' => $cat->image_url,
            ])->values()->all()
            : [];

        $products = $this->resolveCollectionProducts($section, $limit);

        return [
            'id' => $section->id,
            'section_type' => StoreHomeSectionType::ProductCollection->value,
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'collection_source' => $section->collection_source?->value ?? StoreHomeSectionCollectionSource::Manual->value,
            'enable_category_filter' => (bool) $section->enable_category_filter,
            'items_limit' => $limit,
            'categories' => $categories,
            'products' => $products->map(fn (Product $product): array => $this->bookPresenter->present($product))->values()->all(),
        ];
    }

    /**
     * @return Collection<int, Product>
     */
    private function resolveCollectionProducts(StoreHomeSection $section, int $limit): Collection
    {
        $source = $section->collection_source ?? StoreHomeSectionCollectionSource::Manual;

        if ($source === StoreHomeSectionCollectionSource::Manual && $section->products->isNotEmpty()) {
            return $section->products->take($limit)->values();
        }

        $query = Product::query()
            ->select('products.*')
            ->visibleInShop()
            ->with(['category.parent', 'media'])
            ->withStoreAvailableQuantity();

        $selectedCategoryIds = $section->categories->pluck('id')->map(static fn ($id): int => (int) $id)->values();
        if ($section->enable_category_filter && $selectedCategoryIds->isNotEmpty()) {
            $childIds = ProductCategory::query()
                ->visibleInShop()
                ->whereIn('parent_id', $selectedCategoryIds->all())
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $query->whereIn('products.category_id', array_values(array_unique(array_merge($selectedCategoryIds->all(), $childIds))));
        }

        match ($source) {
            StoreHomeSectionCollectionSource::Newest => $query->orderByDesc('products.publication_year')->orderByDesc('products.id'),
            StoreHomeSectionCollectionSource::Discounted => $query->whereNotNull('products.discount_price')->orderByDesc('products.id'),
            StoreHomeSectionCollectionSource::MostDemanded,
            StoreHomeSectionCollectionSource::Manual => $query->orderByDemand(),
        };

        return $query->limit($limit)->get();
    }

    private function resolveBannerLink(StoreHomeSection $section): string
    {
        return match ($section->link_source) {
            StoreHomeSectionLinkSource::Category => $section->linkCategory && $section->linkCategory->is_active && $section->linkCategory->show_in_shop
                ? '/category/'.$section->linkCategory->id
                : '/category',
            StoreHomeSectionLinkSource::CustomUrl => $this->sanitizeBannerUrl($section->link_url),
            StoreHomeSectionLinkSource::Catalog,
            null => '/category',
        };
    }

    private function sanitizeBannerUrl(?string $url): string
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            return '/category';
        }

        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        if (preg_match('/^https?:\/\//i', $trimmed) === 1) {
            return $trimmed;
        }

        return '/category';
    }
}
