<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Enums\Accounting\AccountingPeriodStatus;
use App\Enums\Accounting\FiscalYearStatus;
use App\Enums\Accounting\JournalEntryStatus;
use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryDocumentType;
use App\Enums\PaymentMethodType;
use App\Enums\Store\ShippingCollectionStatus;
use App\Enums\Store\ShippingDeductionReason;
use App\Enums\Store\ShippingRemittanceStatus;
use App\Enums\Store\StoreOrderStatus;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Models\Governorate;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ShippingCompany;
use App\Models\ShippingRemittance;
use App\Models\StoreOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\ShippingAccountingSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShippingCollectionsAndRemittanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Warehouse $warehouse;

    private Product $book;

    private Governorate $governorate;

    private PaymentMethod $bankMethod;

    private PaymentMethod $cashMethod;

    private Account $shippingReceivables;

    private Account $storeSalesRevenue;

    private Account $shippingRevenue;

    private Account $shippingCommissionExpense;

    private Account $storeSalesReturns;

    private Account $bankAccount;

    private AccountingPeriod $openPeriod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->actingAsSuperAdmin();

        $this->seed([
            AccountingSeeder::class,
            PaymentMethodSeeder::class,
            WarehouseSeeder::class,
            ShippingAccountingSeeder::class,
        ]);

        $fiscalYear = FiscalYear::query()->create([
            'code' => 'FY-SHIP',
            'name' => 'السنة المالية للشحن',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'status' => FiscalYearStatus::Open,
        ]);

        $this->openPeriod = AccountingPeriod::query()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'period_number' => 1,
            'name' => 'الفترة الأولى',
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'status' => AccountingPeriodStatus::Open,
        ]);

        $this->shippingReceivables = Account::query()->where('system_key', 'shipping_receivables')->firstOrFail();
        $this->storeSalesRevenue = Account::query()->where('code', '4101')->firstOrFail();
        $this->shippingRevenue = Account::query()->where('system_key', 'shipping_revenue')->firstOrFail();
        $this->shippingCommissionExpense = Account::query()->where('system_key', 'shipping_commission_expense')->firstOrFail();
        $this->storeSalesReturns = Account::query()->where('code', '4102')->firstOrFail();
        $this->bankAccount = Account::query()->where('code', '1102')->firstOrFail();
        $cashAccount = Account::query()->where('code', '1101')->firstOrFail();

        $this->cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();
        $this->cashMethod->update(['account_id' => $cashAccount->id, 'is_active' => true]);

        $this->bankMethod = PaymentMethod::query()->where('type', PaymentMethodType::BANK_TRANSFER)->first()
            ?? PaymentMethod::query()->where('type', PaymentMethodType::VISA)->firstOrFail();
        $this->bankMethod->update(['account_id' => $this->bankAccount->id, 'is_active' => true]);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();

        $this->book = Product::factory()->visibleInShop()->create([
            'name' => 'كتاب الشرح القانوني',
            'selling_price' => 200.00,
            'discount_price' => null,
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->book->id,
            'quantity' => '100.000',
        ]);

        $this->governorate = Governorate::query()->create([
            'name' => 'القاهرة',
            'name_en' => 'Cairo',
            'shipping_fee' => 60.00,
            'is_active' => true,
        ]);
    }

    private function createShippingCompany(string $code = 'ARAMEX', ?Account $customReceivable = null): ShippingCompany
    {
        return ShippingCompany::query()->create([
            'name' => "شركة شحن {$code}",
            'code' => $code,
            'phone' => '01099999999',
            'receivable_account_id' => $customReceivable?->id,
            'is_active' => true,
        ]);
    }

    private function placeStoreOrder(string $paymentMethod = 'cash', int $qty = 1): StoreOrder
    {
        $res = $this->postJson('/api/store/orders', [
            'customer_name' => 'أحمد محمود',
            'phone' => '01012345678',
            'governorate_id' => $this->governorate->id,
            'address' => 'القاهرة - وسط البلد - 29 عبد الخالق ثروت',
            'payment_method' => $paymentMethod,
            'items' => [
                ['id' => $this->book->id, 'qty' => $qty],
            ],
        ])->assertCreated();

        return StoreOrder::query()->findOrFail((int) $res->json('data.id'));
    }

    private function assertEntryBalanced(JournalEntry $entry): void
    {
        $entry->load('lines');
        $this->assertGreaterThanOrEqual(2, $entry->lines->count());
        $debit = $entry->lines->reduce(fn (string $carry, JournalEntryLine $l) => bcadd($carry, (string) $l->debit, 2), '0.00');
        $credit = $entry->lines->reduce(fn (string $carry, JournalEntryLine $l) => bcadd($carry, (string) $l->credit, 2), '0.00');
        $this->assertSame($debit, $credit, 'Journal entry must be strictly balanced.');
        $this->assertSame(JournalEntryStatus::Posted, $entry->status);
    }

    public function test_delivering_cod_order_creates_balanced_entry_once_and_does_not_touch_cash(): void
    {
        $company = $this->createShippingCompany();
        $order = $this->placeStoreOrder('cash', 1); // 200 + 60 = 260

        // Trying to mark COD order delivered without shipping company fails
        $this->patchJson("/api/store/orders/{$order->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
        ])->assertStatus(422);

        // Assign shipping company & tracking
        $this->patchJson("/api/store/orders/{$order->id}/shipping", [
            'shipping_company_id' => $company->id,
            'tracking_number' => 'TRK-1001',
            'actual_shipping_cost' => 45.00,
        ])->assertOk()
            ->assertJsonPath('data.shipping_company_id', $company->id)
            ->assertJsonPath('data.tracking_number', 'TRK-1001');

        // Mark delivered
        $this->patchJson("/api/store/orders/{$order->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
        ])->assertOk()
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonPath('data.collection_status', ShippingCollectionStatus::PendingCollection->value)
            ->assertJsonPath('data.cod_due_amount', 260);

        // Re-sending delivered status is idempotent
        $this->patchJson("/api/store/orders/{$order->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
        ])->assertOk();

        $entries = JournalEntry::query()
            ->where('source_type', 'store_order')
            ->where('source_id', $order->id)
            ->where('source_sub_type', 'cod_delivery')
            ->get();

        $this->assertCount(1, $entries);
        $entry = $entries->first();
        $this->assertEntryBalanced($entry);

        // Verify lines: DR Shipping Receivables 260, CR Sales Revenue 200, CR Shipping Revenue 60
        $this->assertDatabaseHas('journal_entry_lines', [
            'journal_entry_id' => $entry->id,
            'account_id' => $this->shippingReceivables->id,
            'debit' => '260.00',
            'credit' => '0.00',
        ]);
        $this->assertDatabaseHas('journal_entry_lines', [
            'journal_entry_id' => $entry->id,
            'account_id' => $this->storeSalesRevenue->id,
            'debit' => '0.00',
            'credit' => '200.00',
        ]);
        $this->assertDatabaseHas('journal_entry_lines', [
            'journal_entry_id' => $entry->id,
            'account_id' => $this->shippingRevenue->id,
            'debit' => '0.00',
            'credit' => '60.00',
        ]);

        // Cash / Bank must NOT be touched upon delivery
        $this->assertDatabaseMissing('journal_entry_lines', [
            'journal_entry_id' => $entry->id,
            'account_id' => $this->bankAccount->id,
        ]);
        $this->assertDatabaseMissing('journal_entry_lines', [
            'journal_entry_id' => $entry->id,
            'account_id' => $this->cashMethod->account_id,
        ]);
    }

    public function test_full_partial_and_multi_remittance_flows_and_over_remittance_rejection(): void
    {
        $company = $this->createShippingCompany();
        $order = $this->placeStoreOrder('cash', 1); // 260

        $this->patchJson("/api/store/orders/{$order->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
            'shipping_company_id' => $company->id,
        ])->assertOk();

        // Partial remittance: 100
        $rem1 = $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'reference_number' => 'REF-001',
            'items' => [
                ['store_order_id' => $order->id, 'received_amount' => 100.00, 'deducted_amount' => 0],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.net_received_amount', 100);

        $order->refresh();
        $this->assertSame(ShippingCollectionStatus::PartiallyRemitted, $order->collection_status);
        $this->assertSame('100.00', (string) $order->remitted_amount);

        // Over-remittance attempt (remaining is 160, trying 165) -> 422
        $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'items' => [
                ['store_order_id' => $order->id, 'received_amount' => 165.00, 'deducted_amount' => 0],
            ],
        ])->assertStatus(422);

        $order->refresh();
        $this->assertSame('100.00', (string) $order->remitted_amount);

        // Second partial remittance completing remaining 160 -> fully_remitted
        $rem2 = $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'reference_number' => 'REF-002',
            'items' => [
                ['store_order_id' => $order->id, 'received_amount' => 160.00, 'deducted_amount' => 0],
            ],
        ])->assertCreated();

        $order->refresh();
        $this->assertSame(ShippingCollectionStatus::FullyRemitted, $order->collection_status);
        $this->assertSame('260.00', (string) $order->remitted_amount);

        foreach ([$rem1->json('data.id'), $rem2->json('data.id')] as $remId) {
            $je = JournalEntry::query()
                ->where('source_type', 'shipping_remittance')
                ->where('source_id', $remId)
                ->where('source_sub_type', 'remittance')
                ->firstOrFail();
            $this->assertEntryBalanced($je);
        }
    }

    public function test_single_remittance_across_multiple_orders_with_approved_commission_deduction(): void
    {
        $company = $this->createShippingCompany();
        $order1 = $this->placeStoreOrder('cash', 1); // 260
        $order2 = $this->placeStoreOrder('cash', 2); // 460 (400 + 60)

        foreach ([$order1, $order2] as $ord) {
            $this->patchJson("/api/store/orders/{$ord->id}/status", [
                'status' => StoreOrderStatus::Delivered->value,
                'shipping_company_id' => $company->id,
            ])->assertOk();
        }

        // Unapproved deduction rejected
        $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'items' => [
                ['store_order_id' => $order1->id, 'received_amount' => 250.00, 'deducted_amount' => 10.00],
            ],
            'deductions' => [
                ['store_order_id' => $order1->id, 'reason' => ShippingDeductionReason::CodCommission->value, 'amount' => 10.00, 'is_approved' => false],
            ],
        ])->assertStatus(422);

        // Unexplained deduction mismatch rejected
        $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'items' => [
                ['store_order_id' => $order1->id, 'received_amount' => 250.00, 'deducted_amount' => 10.00],
            ],
            'deductions' => [],
        ])->assertStatus(422);

        // Approved remittance covering order1 (250 + 10 comm) and order2 (440 + 20 comm)
        $res = $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'reference_number' => 'BATCH-100',
            'idempotency_key' => 'batch-100-key',
            'items' => [
                ['store_order_id' => $order1->id, 'received_amount' => 250.00, 'deducted_amount' => 10.00],
                ['store_order_id' => $order2->id, 'received_amount' => 440.00, 'deducted_amount' => 20.00],
            ],
            'deductions' => [
                [
                    'store_order_id' => $order1->id,
                    'reason' => ShippingDeductionReason::CodCommission->value,
                    'amount' => 10.00,
                    'description' => 'عمولة تحصيل الطلب الأول',
                    'is_approved' => true,
                ],
                [
                    'store_order_id' => $order2->id,
                    'reason' => ShippingDeductionReason::CodCommission->value,
                    'amount' => 20.00,
                    'description' => 'عمولة تحصيل الطلب الثاني',
                    'is_approved' => true,
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.net_received_amount', 690)
            ->assertJsonPath('data.total_deductions_amount', 30)
            ->assertJsonPath('data.gross_settled_amount', 720);

        $remittanceId = (int) $res->json('data.id');

        // Idempotency retry returns same remittance without creating a second one
        $retry = $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'idempotency_key' => 'batch-100-key',
            'items' => [
                ['store_order_id' => $order1->id, 'received_amount' => 250.00, 'deducted_amount' => 10.00],
            ],
        ])->assertCreated();
        $this->assertSame($remittanceId, (int) $retry->json('data.id'));
        $this->assertSame(1, ShippingRemittance::query()->count());

        // Verify 3-line balanced Journal Entry: DR Bank 690, DR Commission Expense 30, CR Shipping Receivables 720
        $je = JournalEntry::query()
            ->where('source_type', 'shipping_remittance')
            ->where('source_id', $remittanceId)
            ->where('source_sub_type', 'remittance')
            ->firstOrFail();
        $this->assertEntryBalanced($je);

        $this->assertDatabaseHas('journal_entry_lines', [
            'journal_entry_id' => $je->id,
            'account_id' => $this->bankAccount->id,
            'debit' => '690.00',
            'credit' => '0.00',
        ]);
        $this->assertDatabaseHas('journal_entry_lines', [
            'journal_entry_id' => $je->id,
            'account_id' => $this->shippingCommissionExpense->id,
            'debit' => '30.00',
            'credit' => '0.00',
        ]);
        $this->assertDatabaseHas('journal_entry_lines', [
            'journal_entry_id' => $je->id,
            'account_id' => $this->shippingReceivables->id,
            'debit' => '0.00',
            'credit' => '720.00',
        ]);

        // Reconciled flag test: partial receipt flagged for reconciliation sets reconciliation_required
        $order3 = $this->placeStoreOrder('cash', 1); // 260
        $this->patchJson("/api/store/orders/{$order3->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
            'shipping_company_id' => $company->id,
        ])->assertOk();

        $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'items' => [
                ['store_order_id' => $order3->id, 'received_amount' => 240.00, 'deducted_amount' => 0, 'flag_reconciliation' => true],
            ],
        ])->assertCreated();

        $order3->refresh();
        $this->assertSame(ShippingCollectionStatus::ReconciliationRequired, $order3->collection_status);
    }

    public function test_electronic_card_orders_and_ineligible_orders_cannot_be_remitted(): void
    {
        $company = $this->createShippingCompany();
        $cardOrder = $this->placeStoreOrder('card', 1);
        $pendingCodOrder = $this->placeStoreOrder('cash', 1);

        // Assign shipping company to card order and deliver it
        $this->patchJson("/api/store/orders/{$cardOrder->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
            'shipping_company_id' => $company->id,
        ])->assertOk()
            ->assertJsonPath('data.collection_status', ShippingCollectionStatus::NotApplicable->value)
            ->assertJsonPath('data.cod_due_amount', 0);

        // No COD receivable JE created for card order
        $this->assertDatabaseMissing('journal_entries', [
            'source_type' => 'store_order',
            'source_id' => $cardOrder->id,
        ]);

        // Remittance on card order rejected
        $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'items' => [
                ['store_order_id' => $cardOrder->id, 'received_amount' => 260.00],
            ],
        ])->assertStatus(422);

        // Remittance on pending COD order rejected
        $this->patchJson("/api/store/orders/{$pendingCodOrder->id}/shipping", [
            'shipping_company_id' => $company->id,
        ])->assertOk();

        $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'items' => [
                ['store_order_id' => $pendingCodOrder->id, 'received_amount' => 260.00],
            ],
        ])->assertStatus(422);
    }

    public function test_closed_accounting_period_rolls_back_delivery_and_remittance(): void
    {
        $company = $this->createShippingCompany();
        $order = $this->placeStoreOrder('cash', 1);

        $this->openPeriod->update(['status' => AccountingPeriodStatus::Closed]);

        $this->patchJson("/api/store/orders/{$order->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
            'shipping_company_id' => $company->id,
        ])->assertStatus(422);

        $order->refresh();
        $this->assertSame('pending', $order->status);
        $this->assertSame(ShippingCollectionStatus::NotApplicable, $order->collection_status);
        $this->assertSame(0, JournalEntry::query()->count());

        // Re-open, deliver, then close period before remittance
        $this->openPeriod->update(['status' => AccountingPeriodStatus::Open]);
        $this->patchJson("/api/store/orders/{$order->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
            'shipping_company_id' => $company->id,
        ])->assertOk();

        $this->openPeriod->update(['status' => AccountingPeriodStatus::Closed]);
        $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'items' => [
                ['store_order_id' => $order->id, 'received_amount' => 260.00],
            ],
        ])->assertStatus(422);

        $order->refresh();
        $this->assertSame('0.00', (string) $order->remitted_amount);
        $this->assertSame(0, ShippingRemittance::query()->count());
    }

    public function test_cancellation_returns_and_remittance_reversal_and_ledger_reconciliation(): void
    {
        $company = $this->createShippingCompany();

        // 1. Cancel before delivery: reverses stock, creates no sales JE
        $cancelledOrder = $this->placeStoreOrder('cash', 2); // deducts 2 -> 98 left
        $this->assertDatabaseHas('warehouse_stocks', [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->book->id,
            'quantity' => '98.000',
        ]);

        $this->patchJson("/api/store/orders/{$cancelledOrder->id}/status", [
            'status' => StoreOrderStatus::Cancelled->value,
        ])->assertOk();

        $this->assertDatabaseHas('warehouse_stocks', [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->book->id,
            'quantity' => '100.000',
        ]);
        $this->assertDatabaseHas('inventory_documents', [
            'referenceable_type' => 'store_order',
            'referenceable_id' => $cancelledOrder->id,
            'document_type' => InventoryDocumentType::INVENTORY_RETURN->value,
            'status' => InventoryDocumentStatus::POSTED->value,
        ]);
        $this->assertDatabaseMissing('journal_entries', [
            'source_type' => 'store_order',
            'source_id' => $cancelledOrder->id,
        ]);

        // 2. Return after delivery (before remittance): posts cod_return JE & clears due
        $returnedBeforeRemit = $this->placeStoreOrder('cash', 1); // 260
        $this->patchJson("/api/store/orders/{$returnedBeforeRemit->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
            'shipping_company_id' => $company->id,
        ])->assertOk();

        $this->patchJson("/api/store/orders/{$returnedBeforeRemit->id}/status", [
            'status' => StoreOrderStatus::Returned->value,
        ])->assertOk()
            ->assertJsonPath('data.status', 'returned')
            ->assertJsonPath('data.collection_status', ShippingCollectionStatus::NotApplicable->value)
            ->assertJsonPath('data.cod_due_amount', 0);

        $returnJe = JournalEntry::query()
            ->where('source_type', 'store_order')
            ->where('source_id', $returnedBeforeRemit->id)
            ->where('source_sub_type', 'cod_return')
            ->firstOrFail();
        $this->assertEntryBalanced($returnJe);

        // 3. Return after remittance: marks reconciliation_required + posts cod_return JE
        $returnedAfterRemit = $this->placeStoreOrder('cash', 1); // 260
        $this->patchJson("/api/store/orders/{$returnedAfterRemit->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
            'shipping_company_id' => $company->id,
        ])->assertOk();

        $remRes = $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'items' => [
                ['store_order_id' => $returnedAfterRemit->id, 'received_amount' => 260.00],
            ],
        ])->assertCreated();

        $this->patchJson("/api/store/orders/{$returnedAfterRemit->id}/status", [
            'status' => StoreOrderStatus::Returned->value,
        ])->assertOk()
            ->assertJsonPath('data.collection_status', ShippingCollectionStatus::ReconciliationRequired->value);

        // 4. Reverse a remittance on a normal delivered order -> mirror JE without deleting original, restores balance
        $activeOrder = $this->placeStoreOrder('cash', 1); // 260
        $this->patchJson("/api/store/orders/{$activeOrder->id}/status", [
            'status' => StoreOrderStatus::Delivered->value,
            'shipping_company_id' => $company->id,
        ])->assertOk();

        $remToReverse = $this->postJson('/api/shipping-remittances', [
            'shipping_company_id' => $company->id,
            'payment_method_id' => $this->bankMethod->id,
            'remittance_date' => now()->toDateString(),
            'items' => [
                ['store_order_id' => $activeOrder->id, 'received_amount' => 260.00],
            ],
        ])->assertCreated();

        $revId = (int) $remToReverse->json('data.id');
        $this->postJson("/api/shipping-remittances/{$revId}/reverse", [
            'reason' => 'تحويل مكرر بالخطأ',
        ])->assertOk()
            ->assertJsonPath('data.status', ShippingRemittanceStatus::Reversed->value);

        $activeOrder->refresh();
        $this->assertSame('0.00', (string) $activeOrder->remitted_amount);
        $this->assertSame(ShippingCollectionStatus::PendingCollection, $activeOrder->collection_status);

        $reversalJe = JournalEntry::query()
            ->where('source_type', 'shipping_remittance')
            ->where('source_id', $revId)
            ->where('source_sub_type', 'remittance_reversal')
            ->firstOrFail();
        $this->assertEntryBalanced($reversalJe);

        // 5. Also reverse the remittance on returnedAfterRemit so all COD orders & ledger align cleanly,
        // or verify ledger vs company report directly!
        $this->postJson('/api/shipping-remittances/'.(int) $remRes->json('data.id').'/reverse', [
            'reason' => 'تسوية المرتجع',
        ])->assertOk();

        // Check report balance == ledger balance on Shipping Receivables account (1202)
        $reportRes = $this->getJson('/api/reports/shipping-collections?shipping_company_id='.$company->id)
            ->assertOk();

        $reportRemaining = number_format((float) $reportRes->json('data.kpis.remaining_balance'), 2, '.', '');

        $ledgerTotals = JournalEntryLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.status', JournalEntryStatus::Posted->value)
            ->where('journal_entry_lines.account_id', $this->shippingReceivables->id)
            ->selectRaw('COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(credit), 0) as total_credit')
            ->first();

        $ledgerBalance = bcsub(
            number_format((float) ($ledgerTotals->total_debit ?? 0), 2, '.', ''),
            number_format((float) ($ledgerTotals->total_credit ?? 0), 2, '.', ''),
            2
        );

        $this->assertSame('260.00', $reportRemaining);
        $this->assertSame($ledgerBalance, $reportRemaining);
    }
}
