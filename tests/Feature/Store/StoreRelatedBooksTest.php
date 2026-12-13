<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreRelatedBooksTest extends TestCase
{
    use RefreshDatabase;

    public function test_related_books_are_the_manually_chosen_ones_in_their_chosen_order(): void
    {
        $book = Product::factory()->visibleInShop()->create();
        $first = Product::factory()->visibleInShop()->create();
        $second = Product::factory()->visibleInShop()->create();
        $hidden = Product::factory()->create(['show_in_shop' => false]);
        $inactive = Product::factory()->visibleInShop()->inactive()->create();
        Product::factory()->visibleInShop()->create(); // not chosen

        $book->relatedProducts()->sync([
            $second->id => ['sort_order' => 1],
            $hidden->id => ['sort_order' => 2],
            $first->id => ['sort_order' => 0],
            $inactive->id => ['sort_order' => 3],
        ]);

        $response = $this->getJson("/api/store/books/{$book->id}/related");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => [['id', 'title', 'price', 'oldPrice', 'in_stock', 'toc']]]);

        $this->assertSame([$first->id, $second->id], array_column($response->json('data'), 'id'));
    }

    public function test_book_without_chosen_related_books_returns_an_empty_list(): void
    {
        $book = Product::factory()->visibleInShop()->create();
        Product::factory()->count(2)->visibleInShop()->create(['category_id' => $book->category_id, 'author' => $book->author]);

        $this->getJson("/api/store/books/{$book->id}/related")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_related_books_of_a_book_hidden_from_the_shop_return_not_found(): void
    {
        $hidden = Product::factory()->create(['show_in_shop' => false]);
        $inactive = Product::factory()->visibleInShop()->inactive()->create();

        $this->getJson("/api/store/books/{$hidden->id}/related")->assertNotFound();
        $this->getJson("/api/store/books/{$inactive->id}/related")->assertNotFound();
    }
}
