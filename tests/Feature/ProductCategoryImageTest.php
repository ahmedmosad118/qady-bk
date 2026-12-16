<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class ProductCategoryImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAsSuperAdmin();
    }

    private function storeCategoryWithImage(string $name = 'فقه', bool $showInShop = false): ProductCategory
    {
        $this->post('/api/product-categories', [
            'name' => $name,
            'is_active' => '1',
            'show_in_shop' => $showInShop ? '1' : '0',
            'image' => UploadedFile::fake()->image('cover.jpg', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated();

        return ProductCategory::query()->where('name', $name)->firstOrFail();
    }

    public function test_category_image_is_stored_with_a_webp_conversion_and_returned_as_url(): void
    {
        $response = $this->post('/api/product-categories', [
            'name' => 'فقه',
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('cover.jpg', 800, 600),
        ], ['Accept' => 'application/json']);

        $response->assertCreated();
        $this->assertStringEndsWith('.webp', (string) $response->json('data.image_url'));

        $media = ProductCategory::query()->firstOrFail()->getFirstMedia(ProductCategory::IMAGE_COLLECTION);
        $this->assertNotNull($media);
        $this->assertTrue($media->hasGeneratedConversion(ProductCategory::WEBP_CONVERSION));
        Storage::disk('public')->assertExists($media->getPathRelativeToRoot(ProductCategory::WEBP_CONVERSION));

        $this->getJson('/api/product-categories')
            ->assertOk()
            ->assertJsonPath('data.0.image_url', $media->getUrl(ProductCategory::WEBP_CONVERSION))
            ->assertJsonMissingPath('data.0.media');
    }

    public function test_category_without_image_returns_null_url(): void
    {
        $this->postJson('/api/product-categories', ['name' => 'تاريخ', 'is_active' => true])
            ->assertCreated()
            ->assertJsonPath('data.image_url', null);
    }

    public function test_uploading_a_new_image_replaces_the_old_one_and_its_files(): void
    {
        $category = $this->storeCategoryWithImage();
        $oldMedia = $category->getFirstMedia(ProductCategory::IMAGE_COLLECTION);
        $oldPath = $oldMedia->getPathRelativeToRoot();

        $this->post("/api/product-categories/{$category->id}", [
            '_method' => 'PUT',
            'name' => 'فقه',
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('new.png', 400, 400),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertDatabaseMissing('media', ['id' => $oldMedia->id]);
        Storage::disk('public')->assertMissing($oldPath);
        $this->assertSame(1, $category->fresh()->getMedia(ProductCategory::IMAGE_COLLECTION)->count());
    }

    public function test_updating_without_an_image_keeps_it_and_remove_image_deletes_it(): void
    {
        $category = $this->storeCategoryWithImage();
        $media = $category->getFirstMedia(ProductCategory::IMAGE_COLLECTION);

        $this->putJson("/api/product-categories/{$category->id}", ['name' => 'فقه مقارن', 'is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.image_url', $media->getUrl(ProductCategory::WEBP_CONVERSION));

        $this->putJson("/api/product-categories/{$category->id}", [
            'name' => 'فقه مقارن',
            'is_active' => true,
            'remove_image' => true,
        ])->assertOk()->assertJsonPath('data.image_url', null);

        $this->assertSame(0, Media::query()->count());
        Storage::disk('public')->assertMissing($media->getPathRelativeToRoot());
    }

    public function test_deleting_categories_deletes_their_images(): void
    {
        $first = $this->storeCategoryWithImage('أول');
        $second = $this->storeCategoryWithImage('ثاني');
        $paths = [
            $first->getFirstMedia(ProductCategory::IMAGE_COLLECTION)->getPathRelativeToRoot(),
            $second->getFirstMedia(ProductCategory::IMAGE_COLLECTION)->getPathRelativeToRoot(ProductCategory::WEBP_CONVERSION),
        ];

        $this->deleteJson("/api/product-categories/{$first->id},{$second->id}")
            ->assertOk()
            ->assertJsonPath('meta.deleted', 2);

        $this->assertSame(0, Media::query()->count());
        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
        }
    }

    public function test_non_image_files_and_oversized_images_are_rejected(): void
    {
        $this->post('/api/product-categories', [
            'name' => 'فقه',
            'is_active' => '1',
            'image' => UploadedFile::fake()->create('file.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);

        $this->post('/api/product-categories', [
            'name' => 'فقه',
            'is_active' => '1',
            'image' => UploadedFile::fake()->image('big.jpg')->size(6000),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);

        $this->assertDatabaseCount('product_categories', 0);
        $this->assertSame(0, Media::query()->count());
    }

    public function test_storefront_categories_return_webp_image_urls_for_parents_and_children(): void
    {
        $parent = $this->storeCategoryWithImage('قانون', true);
        $this->post('/api/product-categories', [
            'name' => 'مدني',
            'parent_id' => $parent->id,
            'is_active' => '1',
            'show_in_shop' => '1',
            'image' => UploadedFile::fake()->image('child.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();
        ProductCategory::factory()->visibleInShop()->create(['name' => 'جنائي', 'parent_id' => $parent->id]);

        $response = $this->getJson('/api/store/categories')->assertOk();

        $this->assertStringEndsWith('.webp', (string) $response->json('data.0.image_url'));
        $children = collect($response->json('data.0.children'))->keyBy('name');
        $this->assertStringEndsWith('.webp', (string) $children['مدني']['image_url']);
        $this->assertNull($children['جنائي']['image_url']);
    }
}
