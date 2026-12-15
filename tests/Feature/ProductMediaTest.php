<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class ProductMediaTest extends TestCase
{
    use RefreshDatabase;

    private ProductCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAsSuperAdmin();
        $this->category = ProductCategory::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'صحيح البخاري',
            'category_id' => $this->category->id,
            'purchase_price' => '100',
            'selling_price' => '150',
            'is_active' => '1',
            'show_in_shop' => '0',
        ], $overrides);
    }

    private function fakePdf(string $name = 'toc.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n"
        );
    }

    public function test_cover_image_and_pdf_table_of_contents_are_stored_and_returned(): void
    {
        $response = $this->post('/api/products', $this->basePayload([
            'cover_image_file' => UploadedFile::fake()->image('cover.jpg', 800, 1000),
            'table_of_contents_file' => $this->fakePdf('toc.pdf'),
        ]), ['Accept' => 'application/json']);

        $response->assertCreated();
        $this->assertStringEndsWith('.webp', (string) $response->json('data.cover_image_url'));
        $this->assertStringEndsWith('.pdf', (string) $response->json('data.table_of_contents_url'));
        $response->assertJsonPath('data.table_of_contents_mime', 'application/pdf');
        $response->assertJsonPath('data.table_of_contents_name', 'toc.pdf');
        $response->assertJsonMissingPath('data.media');

        $product = Product::query()->firstOrFail();
        $coverMedia = $product->getFirstMedia(Product::COVER_IMAGE_COLLECTION);
        $tocMedia = $product->getFirstMedia(Product::TABLE_OF_CONTENTS_COLLECTION);

        $this->assertNotNull($coverMedia);
        $this->assertTrue($coverMedia->hasGeneratedConversion(Product::WEBP_CONVERSION));
        Storage::disk('public')->assertExists($coverMedia->getPathRelativeToRoot(Product::WEBP_CONVERSION));

        $this->assertNotNull($tocMedia);
        Storage::disk('public')->assertExists($tocMedia->getPathRelativeToRoot());

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.0.cover_image_url', $coverMedia->getUrl(Product::WEBP_CONVERSION))
            ->assertJsonPath('data.0.table_of_contents_url', $tocMedia->getUrl())
            ->assertJsonMissingPath('data.0.media');
    }

    public function test_table_of_contents_can_also_be_uploaded_as_an_image_with_webp_conversion(): void
    {
        $response = $this->post('/api/products', $this->basePayload([
            'table_of_contents_file' => UploadedFile::fake()->image('index.png', 900, 1200),
        ]), ['Accept' => 'application/json']);

        $response->assertCreated();
        $this->assertStringEndsWith('.webp', (string) $response->json('data.table_of_contents_url'));
        $response->assertJsonPath('data.table_of_contents_mime', 'image/png');
    }

    public function test_updating_without_files_keeps_existing_media_and_remove_flags_clear_them(): void
    {
        $this->post('/api/products', $this->basePayload([
            'cover_image_file' => UploadedFile::fake()->image('cover.jpg', 500, 500),
            'table_of_contents_file' => $this->fakePdf('toc.pdf'),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $product = Product::query()->firstOrFail();
        $coverMedia = $product->getFirstMedia(Product::COVER_IMAGE_COLLECTION);
        $tocMedia = $product->getFirstMedia(Product::TABLE_OF_CONTENTS_COLLECTION);

        $this->post("/api/products/{$product->id}", $this->basePayload([
            '_method' => 'PUT',
            'name' => 'صحيح البخاري - طبعة جديدة',
        ]), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.cover_image_url', $coverMedia->getUrl(Product::WEBP_CONVERSION))
            ->assertJsonPath('data.table_of_contents_url', $tocMedia->getUrl());

        $this->post("/api/products/{$product->id}", $this->basePayload([
            '_method' => 'PUT',
            'remove_cover_image' => '1',
            'remove_table_of_contents_file' => '1',
        ]), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.cover_image_url', null)
            ->assertJsonPath('data.table_of_contents_url', null)
            ->assertJsonPath('data.table_of_contents_mime', null);

        $this->assertSame(0, Media::query()->count());
        Storage::disk('public')->assertMissing($coverMedia->getPathRelativeToRoot());
        Storage::disk('public')->assertMissing($tocMedia->getPathRelativeToRoot());
    }

    public function test_invalid_mime_types_and_oversized_files_are_rejected(): void
    {
        $this->post('/api/products', $this->basePayload([
            'cover_image_file' => UploadedFile::fake()->create('cover.pdf', 100, 'application/pdf'),
            'table_of_contents_file' => UploadedFile::fake()->create('notes.txt', 100, 'text/plain'),
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cover_image_file', 'table_of_contents_file']);

        $this->post('/api/products', $this->basePayload([
            'cover_image_file' => UploadedFile::fake()->image('huge.jpg')->size(6000),
            'table_of_contents_file' => UploadedFile::fake()->create('huge.pdf', 11000, 'application/pdf'),
        ]), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cover_image_file', 'table_of_contents_file']);
    }

    public function test_empty_related_product_ids_string_in_multipart_clears_related_products(): void
    {
        $other = Product::factory()->create(['category_id' => $this->category->id]);
        $product = Product::factory()->create(['category_id' => $this->category->id]);
        $product->relatedProducts()->attach($other->id, ['sort_order' => 0]);

        $this->post("/api/products/{$product->id}", $this->basePayload([
            '_method' => 'PUT',
            'related_product_ids' => '',
        ]), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonCount(0, 'data.related_products');
    }

    public function test_storefront_books_expose_uploaded_cover_image_and_table_of_contents_media(): void
    {
        $this->post('/api/products', $this->basePayload([
            'name' => 'كتاب المتجر',
            'show_in_shop' => '1',
            'cover_image_file' => UploadedFile::fake()->image('store-cover.jpg', 600, 800),
            'table_of_contents_file' => $this->fakePdf('store-toc.pdf'),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $this->post('/api/products', $this->basePayload([
            'name' => 'كتاب بدون ملفات',
            'show_in_shop' => '1',
        ]), ['Accept' => 'application/json'])->assertCreated();

        $response = $this->getJson('/api/store/books')->assertOk();
        $books = collect($response->json('data'));

        $withMedia = $books->firstWhere('title', 'كتاب المتجر');
        $withoutMedia = $books->firstWhere('title', 'كتاب بدون ملفات');

        $this->assertNotNull($withMedia);
        $this->assertStringEndsWith('.webp', (string) $withMedia['cover_image']);
        $this->assertStringEndsWith('.pdf', (string) $withMedia['table_of_contents_url']);
        $this->assertSame('application/pdf', $withMedia['table_of_contents_mime']);
        $this->assertSame('store-toc.pdf', $withMedia['table_of_contents_name']);

        $this->assertNotNull($withoutMedia);
        $this->assertNull($withoutMedia['cover_image']);
        $this->assertNull($withoutMedia['table_of_contents_url']);
        $this->assertNull($withoutMedia['table_of_contents_mime']);
    }
}
