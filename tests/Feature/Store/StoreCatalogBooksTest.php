<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreCatalogBooksTest extends TestCase
{
    use RefreshDatabase;

    public function test_books_endpoint_exposes_book_details_description_and_table_of_contents(): void
    {
        $product = Product::factory()->visibleInShop()->create([
            'edition' => 'الطبعة الثانية',
            'pages_count' => 640,
            'language' => 'العربية',
            'volumes_count' => 3,
            'paper_type' => 'شاموا',
            'binding_type' => 'مجلد فاخر',
            'size' => '17×24',
            'description' => 'شرح موسع للقانون المدني.',
            'table_of_contents' => "الباب الأول: العقود\r\n\n  الباب الثاني: الالتزامات  \n",
        ]);

        $this->getJson('/api/store/books')
            ->assertOk()
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.edition', 'الطبعة الثانية')
            ->assertJsonPath('data.0.pages_count', 640)
            ->assertJsonPath('data.0.language', 'العربية')
            ->assertJsonPath('data.0.volumes_count', 3)
            ->assertJsonPath('data.0.paper_type', 'شاموا')
            ->assertJsonPath('data.0.binding_type', 'مجلد فاخر')
            ->assertJsonPath('data.0.size', '17×24')
            ->assertJsonPath('data.0.description', 'شرح موسع للقانون المدني.')
            ->assertJsonPath('data.0.toc', ['الباب الأول: العقود', 'الباب الثاني: الالتزامات']);
    }

    public function test_books_endpoint_uses_discount_price_and_returns_original_as_old_price(): void
    {
        $discounted = Product::factory()->visibleInShop()->create([
            'purchase_price' => 50,
            'selling_price' => 100,
            'discount_price' => 70,
        ]);
        $regular = Product::factory()->visibleInShop()->create([
            'purchase_price' => 50,
            'selling_price' => 80,
            'discount_price' => null,
        ]);

        // Discounted book (70) is cheaper than the regular one (80) once the discount applies.
        $this->getJson('/api/store/books?sort=price-asc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $discounted->id)
            ->assertJsonPath('data.0.price', 70)
            ->assertJsonPath('data.0.oldPrice', 100)
            ->assertJsonPath('data.1.id', $regular->id)
            ->assertJsonPath('data.1.price', 80)
            ->assertJsonPath('data.1.oldPrice', null);

        $this->getJson('/api/store/books?sort=price-desc')
            ->assertOk()
            ->assertJsonPath('data.0.id', $regular->id);
    }

    public function test_books_endpoint_falls_back_when_book_details_are_missing(): void
    {
        $product = Product::factory()->visibleInShop()->create([
            'name' => 'الفقه المقارن',
            'edition' => null,
            'pages_count' => null,
            'description' => null,
            'table_of_contents' => null,
        ]);

        $this->getJson('/api/store/books')
            ->assertOk()
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.pages_count', null)
            ->assertJsonPath('data.0.description', 'الفقه المقارن')
            ->assertJsonPath('data.0.toc', []);
    }

    public function test_books_endpoint_supports_optional_pagination(): void
    {
        Product::factory()->visibleInShop()->count(5)->create();

        $this->getJson('/api/store/books?page=1&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.has_more', true);

        $this->getJson('/api/store/books?page=3&per_page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('meta.has_more', false);
    }

    public function test_categories_endpoint_supports_optional_pagination(): void
    {
        foreach (range(1, 5) as $idx) {
            ProductCategory::create([
                'name' => "قسم {$idx}",
                'is_active' => true,
            ]);
        }

        $this->getJson('/api/store/categories?page=1&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.has_more', true);
    }
}
