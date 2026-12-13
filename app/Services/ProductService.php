<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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

            $product = new Product;
            $product->fill($data);
            $product->save();

            if ($relatedIds !== null) {
                $this->syncRelatedProducts($product, $relatedIds);
            }

            return $product->fresh(self::detailRelations());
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

            $product->update($data);

            if ($relatedIds !== null) {
                $this->syncRelatedProducts($product, $relatedIds);
            }

            return $product->fresh(self::detailRelations());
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
}
