<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Product;

/**
 * Maps a shop-visible product to the storefront book payload.
 *
 * Expects the product to be loaded with `category.parent` and the `available_qty`
 * aggregate (see {@see Product::scopeWithStoreAvailableQuantity()}).
 */
class StoreBookPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(Product $product): array
    {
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
            'edition' => $product->edition,
            'pages_count' => $product->pages_count,
            'language' => $product->language,
            'volumes_count' => $product->volumes_count,
            'paper_type' => $product->paper_type,
            'binding_type' => $product->binding_type,
            'size' => $product->size,
            'isbn' => $product->barcode ?: '',
            'price' => (float) ($product->discount_price ?? $product->selling_price),
            'oldPrice' => $product->discount_price !== null ? (float) $product->selling_price : null,
            'cover_image' => $product->cover_image_url ?: $product->cover_image,
            'category_id' => $product->category_id,
            'category' => $cat?->name ?? 'إصدارات عامة',
            'parent_category_id' => $parent?->id ?? $cat?->id,
            'parent_category_name' => $parent?->name ?? $cat?->name ?? 'إصدارات عامة',
            'available_qty' => $qty,
            'in_stock' => $qty > 0,
            'coverTheme' => 'crimson',
            'icon' => 'book',
            'description' => $product->description
                ?: ($product->edition ? "{$product->name} — {$product->edition}" : $product->name),
            'toc' => $this->tableOfContentsLines($product->table_of_contents),
            'table_of_contents_url' => $product->table_of_contents_url,
            'table_of_contents_mime' => $product->table_of_contents_mime,
            'table_of_contents_name' => $product->table_of_contents_name,
        ];
    }

    /**
     * Split the stored table of contents (one entry per line) into a list of non-empty entries.
     *
     * @return list<string>
     */
    private function tableOfContentsLines(?string $tableOfContents): array
    {
        if ($tableOfContents === null) {
            return [];
        }

        $lines = preg_split('/\R/u', $tableOfContents) ?: [];

        return array_values(array_filter(
            array_map('trim', $lines),
            static fn (string $line): bool => $line !== ''
        ));
    }
}
