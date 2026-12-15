<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Enums\DiscountType;
use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryDocumentType;
use App\Enums\StockMovementDirection;
use App\Models\Contact;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\InventoryDocument;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StoreOrder;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreOrderInventoryTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $defaultWarehouse;

    private Product $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(WarehouseSeeder::class);
        $this->defaultWarehouse = Warehouse::query()->where('is_default', true)->firstOrFail();

        $this->book = Product::factory()->visibleInShop()->create([
            'name' => 'أصول الفقه',
            'selling_price' => 150.00,
            'discount_price' => null,
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $this->defaultWarehouse->id,
            'product_id' => $this->book->id,
            'quantity' => '10.000',
        ]);
    }

    public function test_placing_store_order_posts_goods_delivery_document_and_deducts_stock(): void
    {
        $response = $this->postJson('/api/store/orders', [
            'customer_name' => 'محمد إبراهيم',
            'phone' => '01012345678',
            'address' => 'القاهرة - مدينة نصر - شارع عباس العقاد',
            'payment_method' => 'cash',
            'items' => [
                ['id' => $this->book->id, 'qty' => 3],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true);

        $orderId = (int) $response->json('data.id');
        /** @var StoreOrder $order */
        $order = StoreOrder::query()->findOrFail($orderId);

        $this->assertDatabaseHas('warehouse_stocks', [
            'warehouse_id' => $this->defaultWarehouse->id,
            'product_id' => $this->book->id,
            'quantity' => '7.000',
        ]);

        /** @var InventoryDocument|null $document */
        $document = InventoryDocument::query()
            ->where('referenceable_type', 'store_order')
            ->where('referenceable_id', $order->id)
            ->first();

        $this->assertNotNull($document);
        $this->assertSame(InventoryDocumentType::GOODS_DELIVERY, $document->document_type);
        $this->assertSame(InventoryDocumentStatus::POSTED, $document->status);
        $this->assertSame($this->defaultWarehouse->id, $document->source_warehouse_id);
        $this->assertNull($document->created_by);
        $this->assertNull($document->posted_by);
        $this->assertNotNull($document->posted_at);

        $this->assertDatabaseHas('inventory_document_items', [
            'inventory_document_id' => $document->id,
            'product_id' => $this->book->id,
            'quantity' => '3.000',
        ]);

        /** @var StockMovement|null $movement */
        $movement = StockMovement::query()
            ->where('inventory_document_id', $document->id)
            ->where('product_id', $this->book->id)
            ->first();

        $this->assertNotNull($movement);
        $this->assertSame(StockMovementDirection::OUTBOUND, $movement->direction);
        $this->assertSame($this->defaultWarehouse->id, $movement->warehouse_id);
        $this->assertSame('3.000', $movement->quantity);
        $this->assertNull($movement->created_by);

        $this->assertCount(1, $order->inventoryDocuments);
    }

    public function test_insufficient_default_warehouse_stock_rolls_back_order_and_coupon_usage(): void
    {
        $secondaryWarehouse = Warehouse::query()->create([
            'code' => 'WH-SEC',
            'name' => 'مخزن فرعي',
            'address' => 'القاهرة',
            'is_default' => false,
            'is_active' => true,
        ]);

        // Put 20 units in secondary warehouse, while default warehouse only has 10.
        // Storefront availability shows 30, but default warehouse only has 10.
        WarehouseStock::query()->create([
            'warehouse_id' => $secondaryWarehouse->id,
            'product_id' => $this->book->id,
            'quantity' => '20.000',
        ]);

        $customer = Contact::factory()->create();

        $coupon = Coupon::query()->create([
            'code' => 'SAVE10',
            'name' => 'خصم 10',
            'discount_type' => DiscountType::FIXED,
            'discount_value' => 10.00,
            'is_active' => true,
        ]);

        Sanctum::actingAs($customer, ['store']);

        $response = $this->postJson('/api/store/orders', [
            'customer_name' => 'سارة أحمد',
            'phone' => '01098765432',
            'address' => 'الجيزة - المهندسين - شارع جامعة الدول',
            'coupon_code' => 'SAVE10',
            'items' => [
                ['id' => $this->book->id, 'qty' => 15],
            ],
        ]);

        $response->assertUnprocessable();

        $this->assertSame(0, StoreOrder::query()->count());
        $this->assertSame(0, InventoryDocument::query()->count());
        $this->assertSame(0, StockMovement::query()->count());
        $this->assertSame(0, CouponUsage::query()->count());
        $this->assertDatabaseHas('warehouse_stocks', [
            'warehouse_id' => $this->defaultWarehouse->id,
            'product_id' => $this->book->id,
            'quantity' => '10.000',
        ]);
    }

    public function test_missing_default_warehouse_fails_order_and_rolls_back(): void
    {
        $this->defaultWarehouse->update(['is_default' => false]);

        $response = $this->postJson('/api/store/orders', [
            'customer_name' => 'خالد محمود',
            'phone' => '01112223334',
            'address' => 'الإسكندرية - سموحة - شارع فوزي معاذ',
            'items' => [
                ['id' => $this->book->id, 'qty' => 2],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse']);

        $this->assertSame(0, StoreOrder::query()->count());
        $this->assertSame(0, InventoryDocument::query()->count());
        $this->assertSame(0, StockMovement::query()->count());
    }
}
