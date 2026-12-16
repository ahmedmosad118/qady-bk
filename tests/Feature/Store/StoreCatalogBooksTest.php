<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Enums\PaymentMethodType;
use App\Enums\Store\StoreOrderStatus;
use App\Models\PaymentMethod;
use App\Models\PosReturn;
use App\Models\PosReturnItem;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Pos\PosShiftService;
use Database\Seeders\PaymentMethodSeeder;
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
                'show_in_shop' => true,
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

    public function test_categories_endpoint_only_returns_active_and_shop_visible_parents_and_children(): void
    {
        $visibleParent = ProductCategory::factory()->visibleInShop()->create(['name' => 'القانون العام']);
        $visibleChild = ProductCategory::factory()->childOf($visibleParent)->visibleInShop()->create(['name' => 'القانون الدستوري']);
        $hiddenChild = ProductCategory::factory()->childOf($visibleParent)->create(['name' => 'فرع مخفي', 'show_in_shop' => false]);
        ProductCategory::factory()->childOf($visibleParent)->visibleInShop()->inactive()->create(['name' => 'فرع معطل']);

        $hiddenParent = ProductCategory::factory()->create(['name' => 'قسم مخفي', 'show_in_shop' => false]);
        ProductCategory::factory()->childOf($hiddenParent)->visibleInShop()->create(['name' => 'فرع تابع لقسم مخفي']);

        ProductCategory::factory()->visibleInShop()->inactive()->create(['name' => 'قسم معطل']);

        Product::factory()->visibleInShop()->create(['category_id' => $visibleChild->id]);
        Product::factory()->visibleInShop()->create(['category_id' => $hiddenChild->id]);

        $response = $this->getJson('/api/store/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visibleParent->id)
            ->assertJsonPath('data.0.books_count', 1)
            ->assertJsonCount(1, 'data.0.children')
            ->assertJsonPath('data.0.children.0.id', $visibleChild->id);

        $this->assertSame([$visibleChild->id], collect($response->json('data.0.children'))->pluck('id')->all());
    }

    public function test_books_endpoint_category_filter_respects_category_shop_visibility(): void
    {
        $visibleParent = ProductCategory::factory()->visibleInShop()->create(['name' => 'القانون']);
        $visibleChild = ProductCategory::factory()->childOf($visibleParent)->visibleInShop()->create(['name' => 'مدني']);
        $hiddenChild = ProductCategory::factory()->childOf($visibleParent)->create(['name' => 'جنائي مخفي', 'show_in_shop' => false]);
        $hiddenParent = ProductCategory::factory()->create(['name' => 'قسم مخفي', 'show_in_shop' => false]);
        $childOfHiddenParent = ProductCategory::factory()->childOf($hiddenParent)->visibleInShop()->create(['name' => 'فرع ظاهر لأب مخفي']);

        $bookInVisibleChild = Product::factory()->visibleInShop()->create(['category_id' => $visibleChild->id]);
        $bookInHiddenChild = Product::factory()->visibleInShop()->create(['category_id' => $hiddenChild->id]);
        $bookInHiddenParent = Product::factory()->visibleInShop()->create(['category_id' => $hiddenParent->id]);
        $bookInChildOfHiddenParent = Product::factory()->visibleInShop()->create(['category_id' => $childOfHiddenParent->id]);

        $this->getJson("/api/store/books?category_id={$visibleParent->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $bookInVisibleChild->id);

        $this->getJson("/api/store/books?category_id={$hiddenChild->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/store/books?category_id={$hiddenParent->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/store/books?category_id={$childOfHiddenParent->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Unfiltered /api/store/books still returns all shop-visible products.
        $allBookIds = collect($this->getJson('/api/store/books')->assertOk()->json('data'))
            ->pluck('id')
            ->all();
        $this->assertEqualsCanonicalizing(
            [$bookInVisibleChild->id, $bookInHiddenChild->id, $bookInHiddenParent->id, $bookInChildOfHiddenParent->id],
            $allBookIds
        );
    }

    public function test_books_endpoint_featured_sort_orders_by_combined_store_orders_and_net_pos_sales(): void
    {
        $this->seed(PaymentMethodSeeder::class);
        $user = User::factory()->create();
        $cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();
        $shift = app(PosShiftService::class)->openShift($user, 100.00);

        $bookA = Product::factory()->visibleInShop()->create(['name' => 'كتاب أ']);
        $bookB = Product::factory()->visibleInShop()->create(['name' => 'كتاب ب']);
        $bookC = Product::factory()->visibleInShop()->create(['name' => 'كتاب ج']);

        // Book A has only cancelled and returned store orders (must not count toward demand).
        foreach ([StoreOrderStatus::Cancelled->value, StoreOrderStatus::Returned->value] as $idx => $excludedStatus) {
            $excludedOrder = StoreOrder::query()->create([
                'order_number' => 'ORD-EXCL-'.$idx,
                'customer_name' => 'عميل مستبعد',
                'phone' => '0100000000'.$idx,
                'address' => 'القاهرة',
                'payment_method' => 'cash',
                'subtotal' => '1000.00',
                'shipping_fee' => '0.00',
                'discount_amount' => '0.00',
                'total' => '1000.00',
                'status' => $excludedStatus,
            ]);
            StoreOrderItem::query()->create([
                'store_order_id' => $excludedOrder->id,
                'product_id' => $bookA->id,
                'product_name' => $bookA->name,
                'unit_price' => '100.00',
                'qty' => 10,
                'line_total' => '1000.00',
            ]);
        }

        // Book B: 3 units via active store order + 2 units via POS - 1 returned = net 4.
        $orderB = StoreOrder::query()->create([
            'order_number' => 'ORD-B-1',
            'customer_name' => 'عميل ب',
            'phone' => '01011111111',
            'address' => 'القاهرة',
            'payment_method' => 'cash',
            'subtotal' => '300.00',
            'shipping_fee' => '0.00',
            'discount_amount' => '0.00',
            'total' => '300.00',
            'status' => StoreOrderStatus::Confirmed->value,
        ]);
        StoreOrderItem::query()->create([
            'store_order_id' => $orderB->id,
            'product_id' => $bookB->id,
            'product_name' => $bookB->name,
            'unit_price' => '100.00',
            'qty' => 3,
            'line_total' => '300.00',
        ]);

        $posSale = PosSale::query()->create([
            'invoice_number' => 'INV-DEMAND-1',
            'shift_id' => $shift->id,
            'payment_method_id' => $cashMethod->id,
            'subtotal' => '200.00',
            'grand_total' => '200.00',
            'created_by' => $user->id,
            'sold_at' => now(),
        ]);
        $posSaleItem = PosSaleItem::query()->create([
            'sale_id' => $posSale->id,
            'product_id' => $bookB->id,
            'product_snapshot' => ['name' => $bookB->name],
            'quantity' => '2.000',
            'original_unit_price' => '100.00',
            'unit_price' => '100.00',
            'subtotal' => '200.00',
            'total' => '200.00',
            'allocated_invoice_discount' => '0.00',
        ]);
        $posReturn = PosReturn::query()->create([
            'return_number' => 'RET-DEMAND-1',
            'pos_sale_id' => $posSale->id,
            'shift_id' => $shift->id,
            'payment_method_id' => $cashMethod->id,
            'total_returned' => '100.00',
            'created_by' => $user->id,
            'returned_at' => now(),
        ]);
        PosReturnItem::query()->create([
            'pos_return_id' => $posReturn->id,
            'pos_sale_item_id' => $posSaleItem->id,
            'product_id' => $bookB->id,
            'quantity' => '1.000',
            'unit_price' => '100.00',
            'refund_amount' => '100.00',
        ]);

        // Book C: 6 units via active store order = net 6 (highest demand despite lowest ID? Actually created last, so test also checks Book B > Book A where Book B < Book A or vice versa).
        $orderC = StoreOrder::query()->create([
            'order_number' => 'ORD-C-1',
            'customer_name' => 'عميل ج',
            'phone' => '01022222222',
            'address' => 'الجيزة',
            'payment_method' => 'cash',
            'subtotal' => '600.00',
            'shipping_fee' => '0.00',
            'discount_amount' => '0.00',
            'total' => '600.00',
            'status' => StoreOrderStatus::Delivered->value,
        ]);
        StoreOrderItem::query()->create([
            'store_order_id' => $orderC->id,
            'product_id' => $bookC->id,
            'product_name' => $bookC->name,
            'unit_price' => '100.00',
            'qty' => 6,
            'line_total' => '600.00',
        ]);

        // Also create a 4th book D with 0 demand and highest ID, so A & D tie at 0 and D comes before A (ID DESC),
        // while C (6) and B (4) both outrank D despite lower IDs.
        $bookD = Product::factory()->visibleInShop()->create(['name' => 'كتاب د']);

        $expectedOrder = [$bookC->id, $bookB->id, $bookD->id, $bookA->id];

        $this->assertSame(
            $expectedOrder,
            collect($this->getJson('/api/store/books?sort=featured')->assertOk()->json('data'))
                ->pluck('id')
                ->all()
        );

        // Default (no sort param) behaves identically to sort=featured.
        $this->assertSame(
            $expectedOrder,
            collect($this->getJson('/api/store/books')->assertOk()->json('data'))
                ->pluck('id')
                ->all()
        );

        // Pagination preserves accurate total count and demand ordering.
        $paginated = $this->getJson('/api/store/books?sort=featured&page=1&per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonCount(2, 'data');

        $this->assertSame([$bookC->id, $bookB->id], collect($paginated->json('data'))->pluck('id')->all());
    }

    public function test_filters_endpoint_returns_facets_and_invalidates_cache_on_product_changes(): void
    {
        $parentA = ProductCategory::factory()->visibleInShop()->create(['name' => 'القانون المدني']);
        $parentB = ProductCategory::factory()->visibleInShop()->create(['name' => 'القانون الجنائي']);
        ProductCategory::factory()->create(['name' => 'قسم مخفي', 'show_in_shop' => false]);

        Product::factory()->visibleInShop()->inCategory($parentA)->create([
            'publication_year' => 2024,
            'publisher' => 'دار النهضة',
            'author' => 'د. السنهوري',
        ]);
        Product::factory()->visibleInShop()->inCategory($parentB)->create([
            'publication_year' => 2022,
            'publisher' => 'دار الشروق',
            'author' => 'د. نجيب حسني',
        ]);
        // Hidden product must not leak into facets.
        Product::factory()->create([
            'show_in_shop' => false,
            'publication_year' => 1999,
            'publisher' => 'ناشر مخفي',
            'author' => 'مؤلف مخفي',
        ]);

        $this->getJson('/api/store/filters')
            ->assertOk()
            ->assertJsonPath('data.years', [2024, 2022])
            ->assertJsonPath('data.publishers', ['دار الشروق', 'دار النهضة'])
            ->assertJsonPath('data.authors', ['د. السنهوري', 'د. نجيب حسني'])
            ->assertJsonPath('data.total_books', 2)
            ->assertJsonPath('data.total_categories', 2);

        // Category-scoped facets preserve global counts.
        $this->getJson("/api/store/filters?category_id={$parentA->id}")
            ->assertOk()
            ->assertJsonPath('data.years', [2024])
            ->assertJsonPath('data.publishers', ['دار النهضة'])
            ->assertJsonPath('data.authors', ['د. السنهوري'])
            ->assertJsonPath('data.total_books', 2)
            ->assertJsonPath('data.total_categories', 2);

        // Creating a new visible product invalidates cached facets automatically.
        Product::factory()->visibleInShop()->inCategory($parentA)->create([
            'publication_year' => 2026,
            'publisher' => 'مكتبة دار القاضي',
            'author' => 'د. فتحي سرور',
        ]);

        $this->getJson('/api/store/filters')
            ->assertOk()
            ->assertJsonPath('data.years', [2026, 2024, 2022])
            ->assertJsonPath('data.total_books', 3)
            ->assertJsonFragment(['د. فتحي سرور']);
    }

    public function test_books_endpoint_filters_by_author_and_ids(): void
    {
        $book1 = Product::factory()->visibleInShop()->create(['author' => 'د. عبد الرزاق السنهوري']);
        $book2 = Product::factory()->visibleInShop()->create(['author' => 'د. محمود نجيب حسني']);
        $book3 = Product::factory()->visibleInShop()->create(['author' => 'د. عبد الرزاق السنهوري']);

        $authorResponse = $this->getJson('/api/store/books?author='.urlencode('د. عبد الرزاق السنهوري'))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertEqualsCanonicalizing(
            [$book1->id, $book3->id],
            collect($authorResponse->json('data'))->pluck('id')->all()
        );

        $idsResponse = $this->getJson("/api/store/books?ids={$book2->id},{$book3->id}&page=1&per_page=10")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->assertEqualsCanonicalizing(
            [$book2->id, $book3->id],
            collect($idsResponse->json('data'))->pluck('id')->all()
        );

        // Empty ids query yields 0 results rather than returning all books.
        $this->getJson('/api/store/books?ids=')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_books_endpoint_logical_sorting_modes_and_in_stock_priority(): void
    {
        $warehouse = Warehouse::query()->create([
            'code' => 'WH-MAIN',
            'name' => 'المخزن الرئيسي',
            'address' => 'القاهرة',
            'is_default' => true,
            'is_active' => true,
        ]);

        $outOfStockNew = Product::factory()->visibleInShop()->create([
            'name' => 'نفدت كميته 2026',
            'publication_year' => 2026,
            'selling_price' => 200,
            'discount_price' => null,
            'created_at' => now(),
        ]);

        $inStock2023 = Product::factory()->visibleInShop()->create([
            'name' => 'متاح 2023 بخصم كبير',
            'publication_year' => 2023,
            'selling_price' => 200,
            'discount_price' => 100, // 50% off
            'created_at' => now()->subDays(2),
        ]);

        $inStockNullYear = Product::factory()->visibleInShop()->create([
            'name' => 'متاح بدون سنة بخصم صغير',
            'publication_year' => null,
            'selling_price' => 100,
            'discount_price' => 90, // 10% off
            'created_at' => now()->subDay(),
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $inStock2023->id,
            'quantity' => 5,
        ]);
        WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $inStockNullYear->id,
            'quantity' => 3,
        ]);

        // latest: in-stock first ordered by created_at DESC, then out-of-stock
        $this->assertSame(
            [$inStockNullYear->id, $inStock2023->id, $outOfStockNew->id],
            collect($this->getJson('/api/store/books?sort=latest')->assertOk()->json('data'))->pluck('id')->all()
        );

        // newest: in-stock first, non-null publication_year DESC before null year, then out-of-stock
        $this->assertSame(
            [$inStock2023->id, $inStockNullYear->id, $outOfStockNew->id],
            collect($this->getJson('/api/store/books?sort=newest')->assertOk()->json('data'))->pluck('id')->all()
        );

        // discounted: highest discount percentage first, non-discounted last
        $this->assertSame(
            [$inStock2023->id, $inStockNullYear->id, $outOfStockNew->id],
            collect($this->getJson('/api/store/books?sort=discounted')->assertOk()->json('data'))->pluck('id')->all()
        );

        // most_demanded: in-stock books rank ahead of out-of-stock even when out-of-stock has higher ID
        $mostDemandedIds = collect($this->getJson('/api/store/books?sort=most_demanded')->assertOk()->json('data'))
            ->pluck('id')
            ->all();
        $this->assertSame($outOfStockNew->id, end($mostDemandedIds));
    }

    public function test_single_book_and_category_endpoints_and_category_search(): void
    {
        $parent = ProductCategory::factory()->visibleInShop()->create(['name' => 'القانون الدستوري']);
        $child = ProductCategory::factory()->childOf($parent)->visibleInShop()->create(['name' => 'الحقوق والحريات']);
        ProductCategory::factory()->visibleInShop()->create(['name' => 'القانون التجاري']);

        $visibleBook = Product::factory()->visibleInShop()->inCategory($child)->create([
            'author' => 'د. يحيى الجمل',
        ]);
        Product::factory()->visibleInShop()->inCategory($parent)->create([
            'author' => 'د. يحيى الجمل',
        ]);
        $hiddenBook = Product::factory()->create(['show_in_shop' => false]);

        $this->getJson("/api/store/books/{$visibleBook->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $visibleBook->id)
            ->assertJsonPath('data.author_books_count', 2);

        $this->getJson("/api/store/books/{$hiddenBook->id}")->assertNotFound();

        // Resolving a subcategory ID returns its visible parent with children.
        $this->getJson("/api/store/categories/{$child->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $parent->id)
            ->assertJsonPath('data.children.0.id', $child->id);

        // Searching categories matches parent or child names.
        $this->getJson('/api/store/categories?search='.urlencode('الحريات').'&page=1&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $parent->id)
            ->assertJsonPath('meta.total', 1);
    }
}
