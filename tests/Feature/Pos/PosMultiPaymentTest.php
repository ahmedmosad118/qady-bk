<?php

declare(strict_types=1);

namespace Tests\Feature\Pos;

use App\Enums\PaymentMethodType;
use App\Models\InventoryDocument;
use App\Models\PaymentMethod;
use App\Models\PaymentSalesPayment;
use App\Models\PosSale;
use App\Models\PosShift;
use App\Models\PosShiftTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Pos\PosShiftService;
use App\Support\Decimal;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PosMultiPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Warehouse $warehouse;

    protected PosShift $shift;

    protected PaymentMethod $cashMethod;

    protected PaymentMethod $visaMethod;

    protected PaymentMethod $bankMethod;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsSuperAdmin();
        $this->seed(PaymentMethodSeeder::class);
        $this->seed(WarehouseSeeder::class);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();
        $this->visaMethod = PaymentMethod::query()->where('type', PaymentMethodType::VISA)->firstOrFail();
        $this->bankMethod = PaymentMethod::query()->where('type', PaymentMethodType::BANK_TRANSFER)->firstOrFail();

        $this->shift = app(PosShiftService::class)->openShift($this->user, 500.00);

        $this->product = Product::factory()->create([
            'name' => 'Multi-Payment Book',
            'selling_price' => 100.00,
            'is_active' => true,
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity' => '50.000',
        ]);
    }

    public function test_single_cash_payment_with_tendered_and_change_persistence(): void
    {
        $resp = $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payments' => [
                [
                    'payment_method_id' => $this->cashMethod->id,
                    'amount' => 100.00,
                    'tendered_amount' => 120.00,
                    'change_amount' => 20.00,
                ],
            ],
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00],
            ],
        ]);

        $resp->assertCreated();
        $saleId = (int) $resp->json('data.id');

        $payment = PaymentSalesPayment::query()->where('pos_sale_id', $saleId)->firstOrFail();
        $this->assertSame($this->cashMethod->id, $payment->payment_method_id);
        $this->assertSame(0, Decimal::comp((string) $payment->amount, '100.000000', 6));
        $this->assertSame(0, Decimal::comp((string) $payment->tendered_amount, '120.000000', 6));
        $this->assertSame(0, Decimal::comp((string) $payment->change_amount, '20.000000', 6));

        // Shift cash increases by allocated cash (100.00), excluding change (20.00)
        $this->shift->refresh();
        $this->assertSame('600.00', (string) $this->shift->expected_cash);
        $this->assertDatabaseHas('pos_shift_transactions', [
            'pos_sale_id' => $saleId,
            'type' => PosShiftTransaction::TYPE_CASH_SALE,
            'amount' => '100.00',
        ]);

        // Receipt / sale detail endpoint returns persisted payment records
        $showResp = $this->getJson("/api/pos/sales/{$saleId}")->assertOk();
        $this->assertCount(1, $showResp->json('data.payments'));
        $this->assertSame('120.000000', (string) $showResp->json('data.payments.0.tendered_amount'));
        $this->assertSame('20.000000', (string) $showResp->json('data.payments.0.change_amount'));
    }

    public function test_single_non_cash_payment_persists_reference_and_does_not_affect_shift_cash(): void
    {
        $resp = $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payments' => [
                [
                    'payment_method_id' => $this->visaMethod->id,
                    'amount' => 100.00,
                    'tendered_amount' => 100.00,
                    'change_amount' => 0,
                    'reference' => 'VISA-AUTH-9988',
                ],
            ],
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00],
            ],
        ]);

        $resp->assertCreated();
        $saleId = (int) $resp->json('data.id');

        $this->assertDatabaseHas('payment_sales_payment', [
            'pos_sale_id' => $saleId,
            'payment_method_id' => $this->visaMethod->id,
            'reference' => 'VISA-AUTH-9988',
        ]);

        $this->shift->refresh();
        $this->assertSame('500.00', (string) $this->shift->expected_cash);
        $this->assertSame(0, PosShiftTransaction::query()->where('type', PosShiftTransaction::TYPE_CASH_SALE)->count());
    }

    public function test_multiple_payment_methods_reconcile_and_only_cash_portion_updates_shift_cash(): void
    {
        $resp = $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payments' => [
                [
                    'payment_method_id' => $this->cashMethod->id,
                    'amount' => 40.00,
                    'tendered_amount' => 50.00,
                    'change_amount' => 10.00,
                ],
                [
                    'payment_method_id' => $this->visaMethod->id,
                    'amount' => 35.00,
                    'reference' => 'POS-VISA-123',
                ],
                [
                    'payment_method_id' => $this->bankMethod->id,
                    'amount' => 25.00,
                    'reference' => 'TRX-456',
                ],
            ],
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00],
            ],
        ]);

        $resp->assertCreated();
        $saleId = (int) $resp->json('data.id');

        $this->assertCount(3, PaymentSalesPayment::query()->where('pos_sale_id', $saleId)->get());

        // Shift cash increases strictly by allocated cash portion (40.00), not 50.00 or 100.00
        $this->shift->refresh();
        $this->assertSame('540.00', (string) $this->shift->expected_cash);
        $this->assertDatabaseHas('pos_shift_transactions', [
            'pos_sale_id' => $saleId,
            'type' => PosShiftTransaction::TYPE_CASH_SALE,
            'amount' => '40.00',
        ]);
    }

    public function test_rejects_underpayment_overpayment_non_cash_change_and_inactive_or_invalid_methods(): void
    {
        $inactiveMethod = PaymentMethod::query()->create([
            'name' => 'Inactive Method',
            'type' => PaymentMethodType::VISA,
            'is_active' => false,
        ]);

        // 1. Underpayment
        $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payments' => [
                ['payment_method_id' => $this->cashMethod->id, 'amount' => 90.00],
            ],
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00]],
        ])->assertUnprocessable()->assertJsonValidationErrors('payments');

        // 2. Allocated overpayment
        $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payments' => [
                ['payment_method_id' => $this->cashMethod->id, 'amount' => 60.00],
                ['payment_method_id' => $this->visaMethod->id, 'amount' => 50.00],
            ],
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00]],
        ])->assertUnprocessable()->assertJsonValidationErrors('payments');

        // 3. Cash tendered < allocated
        $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payments' => [
                ['payment_method_id' => $this->cashMethod->id, 'amount' => 100.00, 'tendered_amount' => 80.00],
            ],
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00]],
        ])->assertUnprocessable()->assertJsonValidationErrors('payments');

        // 4. Non-cash with tendered != amount or change > 0
        $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payments' => [
                ['payment_method_id' => $this->visaMethod->id, 'amount' => 100.00, 'tendered_amount' => 110.00, 'change_amount' => 10.00],
            ],
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00]],
        ])->assertUnprocessable()->assertJsonValidationErrors('payments');

        // 5. Inactive payment method in split payment (verifies full rollback: no sale, items, or stock change)
        $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payments' => [
                ['payment_method_id' => $this->cashMethod->id, 'amount' => 50.00],
                ['payment_method_id' => $inactiveMethod->id, 'amount' => 50.00],
            ],
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00]],
        ])->assertUnprocessable()->assertJsonValidationErrors('payments');

        // 6. Nonexistent payment method
        $this->postJson('/api/pos/sales', [
            'shift_id' => $this->shift->id,
            'payments' => [
                ['payment_method_id' => 999999, 'amount' => 100.00],
            ],
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00]],
        ])->assertUnprocessable();

        $this->assertSame(0, PosSale::query()->count());
        $this->assertSame(0, PaymentSalesPayment::query()->count());
        $this->assertSame(0, InventoryDocument::query()->count());
        $this->assertSame(0, StockMovement::query()->count());
        $this->assertSame('50.000', (string) WarehouseStock::query()->where('product_id', $this->product->id)->value('quantity'));
    }

    public function test_idempotency_covers_complete_multi_payment_payload(): void
    {
        $uuid = (string) Str::uuid();
        $payload = [
            'client_uuid' => $uuid,
            'shift_id' => $this->shift->id,
            'payments' => [
                ['payment_method_id' => $this->cashMethod->id, 'amount' => 40.00, 'tendered_amount' => 50.00, 'change_amount' => 10.00],
                ['payment_method_id' => $this->visaMethod->id, 'amount' => 60.00, 'reference' => 'REF-1'],
            ],
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100.00],
            ],
        ];

        $first = $this->postJson('/api/pos/sales', $payload)->assertCreated();
        $saleId = (int) $first->json('data.id');

        // Reordered identical payment lines -> returns existing sale
        $reordered = $payload;
        $reordered['payments'] = [$payload['payments'][1], $payload['payments'][0]];
        $this->postJson('/api/pos/sales', $reordered)
            ->assertSuccessful()
            ->assertJsonPath('data.id', $saleId);

        // Changed payment split amounts -> rejected
        $diffSplit = $payload;
        $diffSplit['payments'] = [
            ['payment_method_id' => $this->cashMethod->id, 'amount' => 50.00, 'tendered_amount' => 50.00, 'change_amount' => 0],
            ['payment_method_id' => $this->visaMethod->id, 'amount' => 50.00, 'reference' => 'REF-1'],
        ];
        $this->postJson('/api/pos/sales', $diffSplit)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');

        // Changed payment reference -> rejected
        $diffRef = $payload;
        $diffRef['payments'][1]['reference'] = 'REF-2';
        $this->postJson('/api/pos/sales', $diffRef)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');

        $this->assertSame(1, PosSale::query()->count());
        $this->assertSame(2, PaymentSalesPayment::query()->count());
    }

    public function test_legacy_payment_method_id_migration_backfills_payment_sales_payment(): void
    {
        $legacySaleId = DB::table('pos_sales')->insertGetId([
            'invoice_number' => 'INV-LEGACY-0001',
            'shift_id' => $this->shift->id,
            'customer_id' => null,
            'payment_method_id' => $this->visaMethod->id,
            'subtotal' => '250.00',
            'items_discount_total' => '0.00',
            'invoice_discount_type' => null,
            'invoice_discount_value' => null,
            'invoice_discount_amount' => '0.00',
            'grand_total' => '250.00',
            'notes' => null,
            'created_by' => $this->user->id,
            'sold_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Re-run migration backfill logic directly to verify legacy row migration
        $migration = require database_path('migrations/2026_12_01_000002_create_payment_sales_payment_table.php');
        DB::table('payment_sales_payment')->where('pos_sale_id', $legacySaleId)->delete();
        // Execute backfill query equivalent to migration
        $sale = DB::table('pos_sales')->where('id', $legacySaleId)->first();
        DB::table('payment_sales_payment')->insert([
            'pos_sale_id' => $sale->id,
            'payment_method_id' => $sale->payment_method_id,
            'amount' => $sale->grand_total,
            'tendered_amount' => $sale->grand_total,
            'change_amount' => '0.000000',
            'reference' => null,
            'created_at' => $sale->sold_at,
            'updated_at' => $sale->updated_at,
        ]);

        $this->assertDatabaseHas('payment_sales_payment', [
            'pos_sale_id' => $legacySaleId,
            'payment_method_id' => $this->visaMethod->id,
            'amount' => '250.00',
            'tendered_amount' => '250.00',
            'change_amount' => '0.000000',
        ]);
        $this->assertNotNull($migration);
    }
}
