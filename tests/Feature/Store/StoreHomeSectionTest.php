<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Enums\Store\StoreHomeSectionCollectionSource;
use App\Enums\Store\StoreHomeSectionLinkSource;
use App\Enums\Store\StoreHomeSectionType;
use App\Enums\Store\StoreOrderStatus;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreHomeSection;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class StoreHomeSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthorized_user_cannot_manage_home_sections(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $section = StoreHomeSection::factory()->create();

        $this->getJson('/api/store/settings/home-sections')->assertForbidden();
        $this->postJson('/api/store/settings/home-sections', [
            'section_type' => 'promo_banner',
            'title' => 'بنر',
        ])->assertForbidden();
        $this->putJson("/api/store/settings/home-sections/{$section->id}", [
            'section_type' => 'product_collection',
            'title' => 'معدل',
        ])->assertForbidden();
        $this->patchJson("/api/store/settings/home-sections/{$section->id}/toggle", [
            'is_enabled' => false,
        ])->assertForbidden();
        $this->putJson('/api/store/settings/home-sections/reorder', [
            'ids' => [$section->id],
        ])->assertForbidden();
        $this->deleteJson("/api/store/settings/home-sections/{$section->id}")->assertForbidden();
    }

    public function test_admin_can_create_update_toggle_reorder_and_delete_home_sections_with_webp_media(): void
    {
        Storage::fake('public');
        $this->actingAsUserWithPermissions(['governorates.view', 'governorates.update']);

        $category = ProductCategory::factory()->visibleInShop()->create(['name' => 'القانون المدني']);
        $bookA = Product::factory()->visibleInShop()->create(['category_id' => $category->id, 'name' => 'الوسيط']);
        $bookB = Product::factory()->visibleInShop()->create(['category_id' => $category->id, 'name' => 'الوجيز']);

        // 1. Create a promo banner with uploaded image (converted to WebP)
        $bannerRes = $this->post('/api/store/settings/home-sections', [
            'section_type' => StoreHomeSectionType::PromoBanner->value,
            'title' => 'بنر الافتتاح',
            'headline' => 'موسوعات القانون المصري ٢٠٢٦',
            'cta_label' => 'تسوق الآن',
            'media_type' => 'image',
            'link_source' => StoreHomeSectionLinkSource::Category->value,
            'link_category_id' => $category->id,
            'is_enabled' => '1',
            'banner_image' => UploadedFile::fake()->image('hero.jpg', 1600, 900),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.section_type', 'promo_banner');

        $bannerId = (int) $bannerRes->json('data.id');
        $this->assertStringEndsWith('.webp', (string) $bannerRes->json('data.banner_image_url'));

        // 2. Create a product collection with category filter & manual products
        $collectionRes = $this->postJson('/api/store/settings/home-sections', [
            'section_type' => StoreHomeSectionType::ProductCollection->value,
            'title' => 'الأكثر طلباً',
            'subtitle' => 'إصدارات مختارة للقضاة والمحامين',
            'collection_source' => StoreHomeSectionCollectionSource::Manual->value,
            'items_limit' => 8,
            'enable_category_filter' => true,
            'is_enabled' => true,
            'category_ids' => [$category->id],
            'product_ids' => [$bookB->id, $bookA->id],
        ])
            ->assertCreated()
            ->assertJsonPath('data.category_ids', [$category->id])
            ->assertJsonPath('data.product_ids', [$bookB->id, $bookA->id]);

        $collectionId = (int) $collectionRes->json('data.id');

        // 3. Reorder: move collection first, banner second
        $this->putJson('/api/store/settings/home-sections/reorder', [
            'ids' => [$collectionId, $bannerId],
        ])
            ->assertOk()
            ->assertJsonPath('data.0.id', $collectionId)
            ->assertJsonPath('data.1.id', $bannerId);

        // 4. Update collection title & clear products using sync_products
        $this->post("/api/store/settings/home-sections/{$collectionId}", [
            '_method' => 'PUT',
            'section_type' => StoreHomeSectionType::ProductCollection->value,
            'title' => 'مختارات دار القاضي',
            'collection_source' => StoreHomeSectionCollectionSource::Manual->value,
            'items_limit' => 6,
            'enable_category_filter' => '1',
            'sync_categories' => '1',
            'category_ids' => [(string) $category->id],
            'sync_products' => '1',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.title', 'مختارات دار القاضي')
            ->assertJsonPath('data.product_ids', []);

        // 5. Toggle banner disabled
        $this->patchJson("/api/store/settings/home-sections/{$bannerId}/toggle", [
            'is_enabled' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_enabled', false);

        // 6. Delete banner & confirm media cleanup
        $this->deleteJson("/api/store/settings/home-sections/{$bannerId}")
            ->assertOk();

        $this->assertDatabaseMissing('store_home_sections', ['id' => $bannerId]);
        $this->assertSame(0, Media::query()->where('model_type', StoreHomeSection::class)->where('model_id', $bannerId)->count());
    }

    public function test_public_home_sections_endpoint_filters_visibility_resolves_links_and_supports_auto_modes(): void
    {
        $visibleCat = ProductCategory::factory()->visibleInShop()->create(['name' => 'القانون المدني']);
        $hiddenCat = ProductCategory::factory()->create(['name' => 'قسم مخفي', 'show_in_shop' => false]);

        $demandedBook = Product::factory()->visibleInShop()->create([
            'category_id' => $visibleCat->id,
            'name' => 'الأكثر طلباً',
            'publication_year' => 2023,
            'selling_price' => 200,
            'discount_price' => null,
        ]);
        $newestDiscountedBook = Product::factory()->visibleInShop()->create([
            'category_id' => $visibleCat->id,
            'name' => 'أحدث إصدار مخفض',
            'publication_year' => 2026,
            'selling_price' => 300,
            'discount_price' => 240,
        ]);
        $hiddenBook = Product::factory()->create([
            'category_id' => $visibleCat->id,
            'name' => 'كتاب مخفي',
            'show_in_shop' => false,
        ]);

        // Give $demandedBook 5 store order qty so MostDemanded puts it first
        $order = StoreOrder::query()->create([
            'order_number' => 'ORD-HOME-1',
            'customer_name' => 'مشتري',
            'phone' => '01012345678',
            'address' => 'القاهرة',
            'payment_method' => 'cash',
            'subtotal' => '1000.00',
            'shipping_fee' => '0.00',
            'discount_amount' => '0.00',
            'total' => '1000.00',
            'status' => StoreOrderStatus::Confirmed->value,
        ]);
        StoreOrderItem::query()->create([
            'store_order_id' => $order->id,
            'product_id' => $demandedBook->id,
            'product_name' => $demandedBook->name,
            'unit_price' => '200.00',
            'qty' => 5,
            'line_total' => '1000.00',
        ]);

        // Disabled section (must be excluded)
        StoreHomeSection::factory()->promoBanner()->create([
            'title' => 'بنر مخفي',
            'is_enabled' => false,
            'sort_order' => 0,
        ]);

        // Enabled banner linking to visible category
        StoreHomeSection::factory()->promoBanner()->create([
            'title' => 'بنر رئيسي',
            'headline' => 'موسوعات ٢٠٢٦',
            'link_source' => StoreHomeSectionLinkSource::Category,
            'link_category_id' => $visibleCat->id,
            'is_enabled' => true,
            'sort_order' => 1,
        ]);

        // Most demanded collection with category filter (hidden category must be excluded)
        $mostDemandedSection = StoreHomeSection::factory()
            ->productCollection(StoreHomeSectionCollectionSource::MostDemanded, true)
            ->create([
                'title' => 'الأكثر طلباً',
                'is_enabled' => true,
                'sort_order' => 2,
            ]);
        $mostDemandedSection->categories()->sync([
            $visibleCat->id => ['sort_order' => 0],
            $hiddenCat->id => ['sort_order' => 1],
        ]);

        // Discounted collection
        StoreHomeSection::factory()
            ->productCollection(StoreHomeSectionCollectionSource::Discounted, false)
            ->create([
                'title' => 'عروض وخصومات',
                'is_enabled' => true,
                'sort_order' => 3,
            ]);

        // Manual collection containing both a visible book and a hidden book (hidden book must be excluded)
        $manualSection = StoreHomeSection::factory()
            ->productCollection(StoreHomeSectionCollectionSource::Manual, false)
            ->create([
                'title' => 'اختيارات المحرر',
                'is_enabled' => true,
                'sort_order' => 4,
            ]);
        $manualSection->products()->sync([
            $hiddenBook->id => ['sort_order' => 0],
            $newestDiscountedBook->id => ['sort_order' => 1],
        ]);

        $res = $this->getJson('/api/store/home-sections')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.section_type', 'promo_banner')
            ->assertJsonPath('data.0.resolved_link', "/category/{$visibleCat->id}")
            ->assertJsonPath('data.1.section_type', 'product_collection')
            ->assertJsonCount(1, 'data.1.categories')
            ->assertJsonPath('data.1.categories.0.id', $visibleCat->id)
            ->assertJsonPath('data.1.products.0.id', $demandedBook->id)
            ->assertJsonPath('data.2.title', 'عروض وخصومات')
            ->assertJsonCount(1, 'data.2.products')
            ->assertJsonPath('data.2.products.0.id', $newestDiscountedBook->id)
            ->assertJsonPath('data.3.title', 'اختيارات المحرر')
            ->assertJsonCount(1, 'data.3.products')
            ->assertJsonPath('data.3.products.0.id', $newestDiscountedBook->id);

        $this->assertNotContains($hiddenBook->id, collect($res->json('data.1.products'))->pluck('id')->all());
    }

    public function test_about_library_section_supports_body_and_optional_image(): void
    {
        Storage::fake('public');
        $this->actingAsUserWithPermissions(['governorates.view', 'governorates.update']);

        $createRes = $this->post('/api/store/settings/home-sections', [
            'section_type' => StoreHomeSectionType::AboutLibrary->value,
            'title' => 'في قلب وسط البلد',
            'headline' => 'عن مكتبة دار القاضي',
            'body' => "الفقرة الأولى عن المكتبة.\n\nالفقرة الثانية عن الإصدارات القانونية.",
            'cta_label' => 'تصفح الإصدارات',
            'link_source' => StoreHomeSectionLinkSource::Catalog->value,
            'is_enabled' => '1',
            'banner_image' => UploadedFile::fake()->image('library.jpg', 1200, 900),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.section_type', 'about_library')
            ->assertJsonPath('data.body', "الفقرة الأولى عن المكتبة.\n\nالفقرة الثانية عن الإصدارات القانونية.");

        $sectionId = (int) $createRes->json('data.id');
        $this->assertStringEndsWith('.webp', (string) $createRes->json('data.banner_image_url'));

        $this->getJson('/api/store/home-sections')
            ->assertOk()
            ->assertJsonPath('data.0.section_type', 'about_library')
            ->assertJsonPath('data.0.body', "الفقرة الأولى عن المكتبة.\n\nالفقرة الثانية عن الإصدارات القانونية.")
            ->assertJsonPath('data.0.resolved_link', '/category');

        $this->assertStringEndsWith('.webp', (string) $this->getJson('/api/store/home-sections')->json('data.0.image_url'));

        // Removing the optional image keeps the body & title intact in text-only mode.
        $this->post("/api/store/settings/home-sections/{$sectionId}", [
            '_method' => 'PUT',
            'section_type' => StoreHomeSectionType::AboutLibrary->value,
            'title' => 'في قلب وسط البلد',
            'headline' => 'عن مكتبة دار القاضي',
            'body' => "الفقرة الأولى عن المكتبة.\n\nالفقرة الثانية عن الإصدارات القانونية.",
            'remove_banner_image' => '1',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.banner_image_url', null)
            ->assertJsonPath('data.body', "الفقرة الأولى عن المكتبة.\n\nالفقرة الثانية عن الإصدارات القانونية.");

        $this->getJson('/api/store/home-sections')
            ->assertOk()
            ->assertJsonPath('data.0.image_url', null);
    }
}
