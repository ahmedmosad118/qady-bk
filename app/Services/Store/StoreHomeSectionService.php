<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Store\StoreHomeSectionCollectionSource;
use App\Enums\Store\StoreHomeSectionMediaType;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreHomeSection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class StoreHomeSectionService
{
    /**
     * Retrieve all sections ordered for ERP administration.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForAdmin(): array
    {
        $sections = StoreHomeSection::query()
            ->with($this->adminRelations())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $sections->map(fn (StoreHomeSection $section): array => $this->presentForAdmin($section))->all();
    }

    /**
     * Create a new home page section.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            [$mediaInputs, $relations] = $this->extractExtraInputs($data);

            $data['media_type'] ??= StoreHomeSectionMediaType::Image->value;
            $data['collection_source'] ??= StoreHomeSectionCollectionSource::Manual->value;
            $data['items_limit'] ??= 8;
            $data['enable_category_filter'] = (bool) ($data['enable_category_filter'] ?? false);
            $data['is_enabled'] = (bool) ($data['is_enabled'] ?? true);

            if (! array_key_exists('sort_order', $data) || $data['sort_order'] === null) {
                $maxSort = (int) (StoreHomeSection::query()->max('sort_order') ?? -1);
                $data['sort_order'] = $maxSort + 1;
            }

            $section = StoreHomeSection::query()->create($data);
            $this->syncRelations($section, $relations);
            $this->applyMedia($section, $mediaInputs);

            $section->load($this->adminRelations());

            return $this->presentForAdmin($section);
        });
    }

    /**
     * Update an existing home page section.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(StoreHomeSection $section, array $data): array
    {
        return DB::transaction(function () use ($section, $data): array {
            [$mediaInputs, $relations] = $this->extractExtraInputs($data);

            $section->update($data);
            $this->syncRelations($section, $relations);
            $this->applyMedia($section, $mediaInputs);

            $fresh = $section->fresh($this->adminRelations()) ?? $section->load($this->adminRelations());

            return $this->presentForAdmin($fresh);
        });
    }

    /**
     * Toggle a section's enabled status.
     *
     * @return array<string, mixed>
     */
    public function toggleEnabled(StoreHomeSection $section, bool $enabled): array
    {
        $section->update(['is_enabled' => $enabled]);
        $fresh = $section->fresh($this->adminRelations()) ?? $section->load($this->adminRelations());

        return $this->presentForAdmin($fresh);
    }

    /**
     * Persist a new ordering of sections by IDs.
     *
     * @param  array<int, int|string>  $ids
     */
    public function reorder(array $ids): void
    {
        DB::transaction(function () use ($ids): void {
            foreach (array_values($ids) as $index => $id) {
                StoreHomeSection::query()
                    ->whereKey((int) $id)
                    ->update(['sort_order' => $index]);
            }
        });
    }

    /**
     * Delete a home page section and its uploaded media.
     */
    public function delete(StoreHomeSection $section): void
    {
        DB::transaction(function () use ($section): void {
            $section->loadMissing('media');
            $section->delete();
        });
    }

    /**
     * Format a section model for the admin SPA.
     *
     * @return array<string, mixed>
     */
    public function presentForAdmin(StoreHomeSection $section): array
    {
        return [
            'id' => $section->id,
            'section_type' => $section->section_type?->value ?? (string) $section->section_type,
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'body' => $section->body,
            'headline' => $section->headline,
            'cta_label' => $section->cta_label,
            'media_type' => $section->media_type?->value ?? (string) $section->media_type,
            'banner_image_url' => $section->banner_image_url,
            'banner_video_url' => $section->banner_video_url,
            'link_source' => $section->link_source?->value,
            'link_category_id' => $section->link_category_id,
            'link_category' => $section->linkCategory ? [
                'id' => $section->linkCategory->id,
                'name' => $section->linkCategory->name,
            ] : null,
            'link_url' => $section->link_url,
            'collection_source' => $section->collection_source?->value ?? (string) $section->collection_source,
            'items_limit' => (int) $section->items_limit,
            'enable_category_filter' => (bool) $section->enable_category_filter,
            'is_enabled' => (bool) $section->is_enabled,
            'sort_order' => (int) $section->sort_order,
            'category_ids' => $section->categories->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
            'categories' => $section->categories->map(static fn (ProductCategory $cat): array => [
                'id' => $cat->id,
                'name' => $cat->name,
                'parent_id' => $cat->parent_id,
            ])->values()->all(),
            'product_ids' => $section->products->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
            'products' => $section->products->map(static fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'category_id' => $product->category_id,
                'selling_price' => (float) $product->selling_price,
                'discount_price' => $product->discount_price !== null ? (float) $product->discount_price : null,
                'cover_image_url' => $product->cover_image_url,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function adminRelations(): array
    {
        return [
            'media',
            'linkCategory:id,name',
            'categories:id,name,parent_id',
            'products' => fn ($query) => $query
                ->select(['products.id', 'products.name', 'products.category_id', 'products.selling_price', 'products.discount_price'])
                ->with('media'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     0: array{image: ?UploadedFile, video: ?UploadedFile, removeImage: bool, removeVideo: bool},
     *     1: array{categoryIds: ?array<int, int>, productIds: ?array<int, int>}
     * }
     */
    private function extractExtraInputs(array &$data): array
    {
        $image = $data['banner_image'] ?? null;
        $video = $data['banner_video'] ?? null;
        $removeImage = (bool) ($data['remove_banner_image'] ?? false);
        $removeVideo = (bool) ($data['remove_banner_video'] ?? false);

        $syncCategories = array_key_exists('category_ids', $data) || (bool) ($data['sync_categories'] ?? false);
        $syncProducts = array_key_exists('product_ids', $data) || (bool) ($data['sync_products'] ?? false);

        $categoryIds = $syncCategories
            ? array_values(array_unique(array_map('intval', (array) ($data['category_ids'] ?? []))))
            : null;
        $productIds = $syncProducts
            ? array_values(array_unique(array_map('intval', (array) ($data['product_ids'] ?? []))))
            : null;

        unset(
            $data['banner_image'],
            $data['banner_video'],
            $data['remove_banner_image'],
            $data['remove_banner_video'],
            $data['category_ids'],
            $data['product_ids'],
            $data['sync_categories'],
            $data['sync_products'],
        );

        return [
            [
                'image' => $image instanceof UploadedFile ? $image : null,
                'video' => $video instanceof UploadedFile ? $video : null,
                'removeImage' => $removeImage,
                'removeVideo' => $removeVideo,
            ],
            [
                'categoryIds' => $categoryIds,
                'productIds' => $productIds,
            ],
        ];
    }

    /**
     * @param  array{categoryIds: ?array<int, int>, productIds: ?array<int, int>}  $relations
     */
    private function syncRelations(StoreHomeSection $section, array $relations): void
    {
        if ($relations['categoryIds'] !== null) {
            $pivotCategories = [];
            foreach (array_values($relations['categoryIds']) as $order => $categoryId) {
                $pivotCategories[$categoryId] = ['sort_order' => $order];
            }
            $section->categories()->sync($pivotCategories);
        }

        if ($relations['productIds'] !== null) {
            $pivotProducts = [];
            foreach (array_values($relations['productIds']) as $order => $productId) {
                $pivotProducts[$productId] = ['sort_order' => $order];
            }
            $section->products()->sync($pivotProducts);
        }
    }

    /**
     * @param  array{image: ?UploadedFile, video: ?UploadedFile, removeImage: bool, removeVideo: bool}  $mediaInputs
     */
    private function applyMedia(StoreHomeSection $section, array $mediaInputs): void
    {
        if ($mediaInputs['image'] !== null) {
            $section->addMedia($mediaInputs['image'])->toMediaCollection(StoreHomeSection::BANNER_IMAGE_COLLECTION);
        } elseif ($mediaInputs['removeImage']) {
            $section->clearMediaCollection(StoreHomeSection::BANNER_IMAGE_COLLECTION);
        }

        if ($mediaInputs['video'] !== null) {
            $section->addMedia($mediaInputs['video'])->toMediaCollection(StoreHomeSection::BANNER_VIDEO_COLLECTION);
        } elseif ($mediaInputs['removeVideo']) {
            $section->clearMediaCollection(StoreHomeSection::BANNER_VIDEO_COLLECTION);
        }
    }
}
