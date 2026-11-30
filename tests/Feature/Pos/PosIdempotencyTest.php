<?php

declare(strict_types=1);

namespace Tests\Feature\Pos;

use App\Enums\InventoryDocumentType;
use App\Enums\PaymentMethodType;
use App\Models\Contact;
use App\Models\InventoryDocument;
use App\Models\PaymentMethod;
use App\Models\PosReturn;
use App\Models\PosSale;
use App\Models\PosShift;
use App\Models\PosShiftTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Pos\PosReturnService;
use App\Services\Pos\PosSaleService;
use App\Services\Pos\PosShiftService;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PosIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Warehouse $warehouse;

    protected PosShift $shift;

    protected PaymentMethod $cashMethod;

    protected Product $product;

    protected PosShiftService $shiftService;

    protected PosSaleService $saleService;

    protected PosReturnService $returnService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsSuperAdmin();

        $this->seed(PaymentMethodSeeder::class);
        $this->seed(WarehouseSeeder::class);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();

        $this->shiftService = app(PosShiftService::class);
        $this->saleService = app(PosSaleService::class);
        $this->returnService = app(PosReturnService::class);

        $this->shift = $this->shiftService->openShift($this->user, 500.00);

        $this->product = Product::factory()->create([
            'name' => 'تفسير ابن كثير',
            'barcode' => '9789771112223',
            'selling_price' => 150.00,
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity' => '20.000',
        ]);
    }

    public function test_sale_with_client_uuid_is_strictly_idempotent(): void
    {
        $uuid = (string) Str::uuid();

        $payload = [
            'client_uuid' => $uuid,
            'shift_id' => $this->shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 150.00],
            ],
        ];

        // First attempt (normal checkout)
        $resp1 = $this->postJson('/api/pos/sales', $payload);
        $resp1->assertCreated();
        $saleId = $resp1->json('data.id');
        $invoiceNum = $resp1->json('data.invoice_number');

        // Verify stock deducted by 2 (20 -> 18)
        $stock1 = WarehouseStock::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->value('quantity');
        $this->assertEquals('18.000', (string) $stock1);

        // Verify counts after first request
        $this->assertEquals(1, PosSale::query()->count());
        $this->assertEquals(1, InventoryDocument::query()->where('document_type', InventoryDocumentType::GOODS_DELIVERY)->count());
        $this->assertEquals(1, StockMovement::query()->count());
        $this->assertEquals(1, PosShiftTransaction::query()->where('type', PosShiftTransaction::TYPE_CASH_SALE)->count());

        // Second attempt with exact same client_uuid (simulating client retry after timeout)
        $resp2 = $this->postJson('/api/pos/sales', $payload);
        $resp2->assertSuccessful();
        $this->assertEquals($saleId, $resp2->json('data.id'));
        $this->assertEquals($invoiceNum, $resp2->json('data.invoice_number'));

        // Verify NO duplicate records created
        $this->assertEquals(1, PosSale::query()->count(), 'PosSale must not duplicate');
        $this->assertEquals(1, InventoryDocument::query()->where('document_type', InventoryDocumentType::GOODS_DELIVERY)->count(), 'InventoryDocument must not duplicate');
        $this->assertEquals(1, StockMovement::query()->count(), 'StockMovements must not duplicate');
        $this->assertEquals(1, PosShiftTransaction::query()->where('type', PosShiftTransaction::TYPE_CASH_SALE)->count(), 'Shift transaction must not duplicate');

        // Verify stock remains 18 (not deducted twice!)
        $stock2 = WarehouseStock::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->value('quantity');
        $this->assertEquals('18.000', (string) $stock2);
    }

    public function test_return_with_client_uuid_is_strictly_idempotent(): void
    {
        // 1. Create original sale
        $sale = $this->saleService->createSale([
            'client_uuid' => (string) Str::uuid(),
            'shift_id' => $this->shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 150.00],
            ],
        ], $this->user);

        $saleItem = $sale->items()->firstOrFail();
        $returnUuid = (string) Str::uuid();

        $returnPayload = [
            'client_uuid' => $returnUuid,
            'shift_id' => $this->shift->id,
            'pos_sale_id' => $sale->id,
            'items' => [
                ['pos_sale_item_id' => $saleItem->id, 'quantity' => 1],
            ],
        ];

        // First return attempt
        $resp1 = $this->postJson('/api/pos/returns', $returnPayload);
        $resp1->assertCreated();
        $returnId = $resp1->json('data.id');

        $this->assertEquals(1, PosReturn::query()->count());
        $this->assertEquals(1, PosShiftTransaction::query()->where('type', PosShiftTransaction::TYPE_CASH_RETURN)->count());
        $this->assertEquals(1, InventoryDocument::query()->where('document_type', InventoryDocumentType::GOODS_RECEIPT)->count());

        // Stock was 18, returned 1 -> 19
        $stockAfterReturn = WarehouseStock::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->value('quantity');
        $this->assertEquals('19.000', (string) $stockAfterReturn);

        // Second return attempt with exact same client_uuid
        $resp2 = $this->postJson('/api/pos/returns', $returnPayload);
        $resp2->assertSuccessful();
        $this->assertEquals($returnId, $resp2->json('data.id'));

        // Verify NO duplicate return, NO duplicate cash refund, NO duplicate stock increment
        $this->assertEquals(1, PosReturn::query()->count());
        $this->assertEquals(1, PosShiftTransaction::query()->where('type', PosShiftTransaction::TYPE_CASH_RETURN)->count());
        $this->assertEquals(1, InventoryDocument::query()->where('document_type', InventoryDocumentType::GOODS_RECEIPT)->count());

        $finalStock = WarehouseStock::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->value('quantity');
        $this->assertEquals('19.000', (string) $finalStock);
    }

    public function test_defective_item_cannot_be_returned_while_inactive_catalog_product_is_allowed(): void
    {
        $sale = $this->saleService->createSale([
            'client_uuid' => (string) Str::uuid(),
            'shift_id' => $this->shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2],
            ],
        ], $this->user);

        $saleItem = $sale->items()->firstOrFail();

        // 1. Deactivating product in catalog (is_active = false) does NOT block returning a previously sold item
        $this->product->update(['is_active' => false]);

        $allowedResp = $this->postJson('/api/pos/returns', [
            'shift_id' => $this->shift->id,
            'pos_sale_id' => $sale->id,
            'items' => [
                ['pos_sale_item_id' => $saleItem->id, 'quantity' => 1],
            ],
        ]);
        $allowedResp->assertCreated();

        // 2. Defective/damaged item is rejected
        $defectiveResp = $this->postJson('/api/pos/returns', [
            'shift_id' => $this->shift->id,
            'pos_sale_id' => $sale->id,
            'items' => [
                ['pos_sale_item_id' => $saleItem->id, 'quantity' => 1, 'is_defective' => true],
            ],
        ]);

        $defectiveResp->assertUnprocessable();
        $defectiveResp->assertJsonValidationErrors('items');
    }

    public function test_basic_pos_sell_permission_is_enforced(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
        ]);

        $response->assertForbidden();
    }

    public function test_sale_client_uuid_rejects_different_product_quantity_or_financial_values(): void
    {
        $otherProduct = Product::factory()->create([
            'name' => 'صحيح البخاري',
            'selling_price' => 200.00,
        ]);
        WarehouseStock::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $otherProduct->id,
            'quantity' => '20.000',
        ]);

        $uuid = (string) Str::uuid();
        $basePayload = [
            'client_uuid' => $uuid,
            'shift_id' => $this->shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 150.00],
            ],
        ];

        $this->postJson('/api/pos/sales', $basePayload)->assertCreated();

        // Different product with same UUID -> rejected
        $diffProduct = $basePayload;
        $diffProduct['items'] = [['product_id' => $otherProduct->id, 'quantity' => 2, 'unit_price' => 200.00]];
        $this->postJson('/api/pos/sales', $diffProduct)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');

        // Different quantity with same UUID -> rejected
        $diffQty = $basePayload;
        $diffQty['items'] = [['product_id' => $this->product->id, 'quantity' => 3, 'unit_price' => 150.00]];
        $this->postJson('/api/pos/sales', $diffQty)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');

        // Different financial value (unit_price / discount) with same UUID -> rejected
        $diffPrice = $basePayload;
        $diffPrice['items'] = [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 120.00]];
        $this->postJson('/api/pos/sales', $diffPrice)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');

        $this->assertSame(1, PosSale::query()->count());
    }

    public function test_return_client_uuid_rejects_different_payload(): void
    {
        $sale = $this->saleService->createSale([
            'client_uuid' => (string) Str::uuid(),
            'shift_id' => $this->shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 3, 'unit_price' => 150.00],
            ],
        ], $this->user);

        $saleItem = $sale->items()->firstOrFail();
        $returnUuid = (string) Str::uuid();

        $baseReturn = [
            'client_uuid' => $returnUuid,
            'shift_id' => $this->shift->id,
            'pos_sale_id' => $sale->id,
            'items' => [
                ['pos_sale_item_id' => $saleItem->id, 'quantity' => 1],
            ],
        ];

        $this->postJson('/api/pos/returns', $baseReturn)->assertCreated();

        // Exact retry succeeds
        $this->postJson('/api/pos/returns', $baseReturn)->assertSuccessful();

        // Different quantity with same UUID -> rejected
        $diffReturn = $baseReturn;
        $diffReturn['items'] = [['pos_sale_item_id' => $saleItem->id, 'quantity' => 2]];
        $this->postJson('/api/pos/returns', $diffReturn)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');

        $this->assertSame(1, PosReturn::query()->count());
    }

    public function test_sale_idempotency_rejects_every_divergent_field_and_accepts_logical_equivalents(): void
    {
        $otherProduct = Product::factory()->create(['selling_price' => 200.00]);
        WarehouseStock::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $otherProduct->id,
            'quantity' => '20.000',
        ]);

        $otherUser = $this->actingAsSuperAdmin();
        $otherShift = $this->shiftService->openShift($otherUser, 100.00);
        Sanctum::actingAs($this->user);

        $customer = Contact::factory()->create(['is_customer' => true]);
        $visaMethod = PaymentMethod::query()->where('type', PaymentMethodType::VISA)->firstOrFail();

        $uuid = (string) Str::uuid();
        $basePayload = [
            'client_uuid' => $uuid,
            'shift_id' => $this->shift->id,
            'customer_id' => $customer->id,
            'payment_method_id' => $this->cashMethod->id,
            'notes' => 'Original note',
            'invoice_discount_type' => 'fixed',
            'invoice_discount_value' => 10.00,
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => '2.000',
                    'unit_price' => '150.00',
                    'discount_type' => 'fixed',
                    'discount_value' => '5.00',
                ],
                [
                    'product_id' => $otherProduct->id,
                    'quantity' => '1.000',
                    'unit_price' => '200.00',
                ],
            ],
        ];

        $created = $this->postJson('/api/pos/sales', $basePayload)->assertCreated();
        $saleId = $created->json('data.id');

        // 1. Logical equivalence: reordered items & split product lines
        $reordered = $basePayload;
        $reordered['items'] = [$basePayload['items'][1], $basePayload['items'][0]];
        $this->postJson('/api/pos/sales', $reordered)
            ->assertSuccessful()
            ->assertJsonPath('data.id', $saleId);

        $splitLines = $basePayload;
        $splitLines['items'] = [
            [
                'product_id' => $this->product->id,
                'quantity' => '1.000',
                'unit_price' => '150.00',
                'discount_type' => 'fixed',
                'discount_value' => '5.00',
            ],
            [
                'product_id' => $this->product->id,
                'quantity' => '1.000',
                'unit_price' => '150.00',
                'discount_type' => 'fixed',
                'discount_value' => '5.00',
            ],
            $basePayload['items'][1],
        ];
        $this->postJson('/api/pos/sales', $splitLines)
            ->assertSuccessful()
            ->assertJsonPath('data.id', $saleId);

        // 2. Divergent fields must all be rejected independently
        $mutations = [
            'shift_id' => array_merge($basePayload, ['shift_id' => $otherShift->id]),
            'customer_id' => array_merge($basePayload, ['customer_id' => null]),
            'payment_method_id' => array_merge($basePayload, ['payment_method_id' => $visaMethod->id]),
            'notes' => array_merge($basePayload, ['notes' => 'Changed note']),
            'invoice_discount_type' => array_merge($basePayload, ['invoice_discount_type' => 'percentage']),
            'invoice_discount_value' => array_merge($basePayload, ['invoice_discount_value' => 15.00]),
            'item_discount_type' => array_merge($basePayload, [
                'items' => [
                    array_merge($basePayload['items'][0], ['discount_type' => 'percentage']),
                    $basePayload['items'][1],
                ],
            ]),
            'item_discount_value' => array_merge($basePayload, [
                'items' => [
                    array_merge($basePayload['items'][0], ['discount_value' => '8.00']),
                    $basePayload['items'][1],
                ],
            ]),
        ];

        foreach ($mutations as $mutatedPayload) {
            $this->postJson('/api/pos/sales', $mutatedPayload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('client_uuid');
        }

        $this->assertSame(1, PosSale::query()->count());
        $this->assertSame(2, StockMovement::query()->count());
        $this->assertSame(1, PosShiftTransaction::query()->where('type', PosShiftTransaction::TYPE_CASH_SALE)->count());
    }

    public function test_return_idempotency_rejects_divergent_fields_and_accepts_logical_equivalents(): void
    {
        $secondProduct = Product::factory()->create(['selling_price' => 100.00]);
        WarehouseStock::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $secondProduct->id,
            'quantity' => '20.000',
        ]);

        $sale = $this->saleService->createSale([
            'client_uuid' => (string) Str::uuid(),
            'shift_id' => $this->shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 4, 'unit_price' => 150.00],
                ['product_id' => $secondProduct->id, 'quantity' => 2, 'unit_price' => 100.00],
            ],
        ], $this->user);

        $sale2 = $this->saleService->createSale([
            'client_uuid' => (string) Str::uuid(),
            'shift_id' => $this->shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 150.00],
            ],
        ], $this->user);

        $otherUser = $this->actingAsSuperAdmin();
        $otherShift = $this->shiftService->openShift($otherUser, 100.00);
        Sanctum::actingAs($this->user);

        $item1 = $sale->items()->where('product_id', $this->product->id)->firstOrFail();
        $item2 = $sale->items()->where('product_id', $secondProduct->id)->firstOrFail();
        $otherSaleItem = $sale2->items()->firstOrFail();

        $returnUuid = (string) Str::uuid();
        $baseReturn = [
            'client_uuid' => $returnUuid,
            'shift_id' => $this->shift->id,
            'pos_sale_id' => $sale->id,
            'notes' => 'Customer changed mind',
            'items' => [
                ['pos_sale_item_id' => $item1->id, 'quantity' => '2.000'],
                ['pos_sale_item_id' => $item2->id, 'quantity' => '1.000'],
            ],
        ];

        $created = $this->postJson('/api/pos/returns', $baseReturn)->assertCreated();
        $returnId = $created->json('data.id');

        // 1. Logical equivalence: reordered, split lines, and unpadded decimal quantity
        $reorderedAndNormalized = $baseReturn;
        $reorderedAndNormalized['items'] = [
            ['pos_sale_item_id' => $item2->id, 'quantity' => 1],
            ['pos_sale_item_id' => $item1->id, 'quantity' => '1.250'],
            ['pos_sale_item_id' => $item1->id, 'quantity' => '0.750'],
        ];
        $this->postJson('/api/pos/returns', $reorderedAndNormalized)
            ->assertSuccessful()
            ->assertJsonPath('data.id', $returnId);

        // 2. Divergent fields must all be rejected
        $mutations = [
            'shift_id' => array_merge($baseReturn, ['shift_id' => $otherShift->id]),
            'pos_sale_id' => array_merge($baseReturn, [
                'pos_sale_id' => $sale2->id,
                'items' => [['pos_sale_item_id' => $otherSaleItem->id, 'quantity' => 1]],
            ]),
            'notes' => array_merge($baseReturn, ['notes' => 'Different note']),
            'pos_sale_item_id' => array_merge($baseReturn, [
                'items' => [['pos_sale_item_id' => $item1->id, 'quantity' => '2.000']],
            ]),
            'quantity' => array_merge($baseReturn, [
                'items' => [
                    ['pos_sale_item_id' => $item1->id, 'quantity' => '1.000'],
                    ['pos_sale_item_id' => $item2->id, 'quantity' => '1.000'],
                ],
            ]),
            'is_defective' => array_merge($baseReturn, [
                'items' => [
                    ['pos_sale_item_id' => $item1->id, 'quantity' => '2.000', 'is_defective' => true],
                    ['pos_sale_item_id' => $item2->id, 'quantity' => '1.000'],
                ],
            ]),
            'is_damaged' => array_merge($baseReturn, [
                'items' => [
                    ['pos_sale_item_id' => $item1->id, 'quantity' => '2.000', 'is_damaged' => true],
                    ['pos_sale_item_id' => $item2->id, 'quantity' => '1.000'],
                ],
            ]),
            'condition_defective' => array_merge($baseReturn, [
                'items' => [
                    ['pos_sale_item_id' => $item1->id, 'quantity' => '2.000', 'condition' => 'defective'],
                    ['pos_sale_item_id' => $item2->id, 'quantity' => '1.000'],
                ],
            ]),
        ];

        foreach ($mutations as $mutatedPayload) {
            $this->postJson('/api/pos/returns', $mutatedPayload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('client_uuid');
        }

        $this->assertSame(1, PosReturn::query()->count());
        $this->assertSame(1, PosShiftTransaction::query()->where('type', PosShiftTransaction::TYPE_CASH_RETURN)->count());
        // 3 sale outbound movements + 2 return inbound movements = 5 total
        $this->assertSame(5, StockMovement::query()->count());
    }
}
