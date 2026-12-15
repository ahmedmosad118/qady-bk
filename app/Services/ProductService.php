<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ProductService
{
    /**
     * Relations returned with a single product in the admin API.
     *
     * @return array<string|int, mixed>
     */
    public static function detailRelations(): array
    {
        return [
            'media',
            'category:id,name,parent_id',
            'relatedProducts' => fn (BelongsToMany $query) => $query->select([
                'products.id', 'products.name', 'products.barcode', 'products.author',
            ]),
        ];
    }

    /**
     * Create a new product.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $relatedIds = $this->pullRelatedProductIds($data);
            $mediaInputs = $this->pullMediaInputs($data);

            $product = new Product;
            $product->fill($data);
            $product->save();

            $this->applyMedia($product, $mediaInputs);

            if ($relatedIds !== null) {
                $this->syncRelatedProducts($product, $relatedIds);
            }

            return $product->fresh(self::detailRelations())->append(Product::MEDIA_APPENDS);
        });
    }

    /**
     * Update an existing product.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            $relatedIds = $this->pullRelatedProductIds($data);
            $mediaInputs = $this->pullMediaInputs($data);

            $product->update($data);

            $this->applyMedia($product, $mediaInputs);

            if ($relatedIds !== null) {
                $this->syncRelatedProducts($product, $relatedIds);
            }

            return $product->fresh(self::detailRelations())->append(Product::MEDIA_APPENDS);
        });
    }

    /**
     * Delete products by IDs.
     *
     * @param  array<int|string>  $ids
     */
    public function delete(array $ids): int
    {
        $idArray = array_values(array_filter(array_map('intval', $ids)));

        return DB::transaction(function () use ($idArray) {
            return Product::whereIn('id', $idArray)->delete();
        });
    }

    /**
     * Remove `related_product_ids` from the payload. Null means "not sent, leave unchanged".
     *
     * @param  array<string, mixed>  $data
     * @return list<int>|null
     */
    private function pullRelatedProductIds(array &$data): ?array
    {
        if (! array_key_exists('related_product_ids', $data)) {
            return null;
        }

        $ids = array_map('intval', (array) ($data['related_product_ids'] ?? []));
        unset($data['related_product_ids']);

        return array_values($ids);
    }

    /**
     * Replace the product's related books, keeping the submitted order.
     *
     * @param  list<int>  $relatedIds
     */
    private function syncRelatedProducts(Product $product, array $relatedIds): void
    {
        $pivotRows = [];
        foreach ($relatedIds as $position => $relatedId) {
            $pivotRows[$relatedId] = ['sort_order' => $position];
        }

        $product->relatedProducts()->sync($pivotRows);
    }

    /**
     * Extract media file/removal inputs out of the payload (they are not model columns).
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     cover_image_file: UploadedFile|null,
     *     remove_cover_image: bool,
     *     table_of_contents_file: UploadedFile|null,
     *     remove_table_of_contents_file: bool,
     * }
     */
    private function pullMediaInputs(array &$data): array
    {
        $coverImage = $data['cover_image_file'] ?? null;
        $removeCoverImage = (bool) ($data['remove_cover_image'] ?? false);
        $tocFile = $data['table_of_contents_file'] ?? null;
        $removeTocFile = (bool) ($data['remove_table_of_contents_file'] ?? false);

        unset(
            $data['cover_image_file'],
            $data['remove_cover_image'],
            $data['table_of_contents_file'],
            $data['remove_table_of_contents_file'],
        );

        return [
            'cover_image_file' => $coverImage instanceof UploadedFile ? $coverImage : null,
            'remove_cover_image' => $removeCoverImage,
            'table_of_contents_file' => $tocFile instanceof UploadedFile ? $tocFile : null,
            'remove_table_of_contents_file' => $removeTocFile,
        ];
    }

    /**
     * Store or clear the product's cover image and table of contents media collections.
     *
     * @param  array{
     *     cover_image_file: UploadedFile|null,
     *     remove_cover_image: bool,
     *     table_of_contents_file: UploadedFile|null,
     *     remove_table_of_contents_file: bool,
     * }  $mediaInputs
     */
    private function applyMedia(Product $product, array $mediaInputs): void
    {
        $this->syncSingleMediaCollection(
            $product,
            Product::COVER_IMAGE_COLLECTION,
            $mediaInputs['cover_image_file'],
            $mediaInputs['remove_cover_image']
        );

        $this->syncSingleMediaCollection(
            $product,
            Product::TABLE_OF_CONTENTS_COLLECTION,
            $mediaInputs['table_of_contents_file'],
            $mediaInputs['remove_table_of_contents_file']
        );
    }

    private function syncSingleMediaCollection(
        Product $product,
        string $collection,
        ?UploadedFile $file,
        bool $remove
    ): void {
        if ($file !== null) {
            $product->addMedia($file)->toMediaCollection($collection);

            return;
        }

        if ($remove) {
            $product->clearMediaCollection($collection);
        }
    }
}
