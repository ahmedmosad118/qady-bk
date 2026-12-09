<?php

declare(strict_types=1);

namespace Tests\Feature\Pos;

use App\Enums\Accounting\AccountingPeriodStatus;
use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\FiscalYearStatus;
use App\Enums\Accounting\JournalEntryStatus;
use App\Enums\Accounting\PosShiftJournalEntryType;
use App\Enums\DiscountType;
use App\Enums\PaymentMethodType;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\AccountType;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\PaymentMethod;
use App\Models\PosShift;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Accounting\AccountingSettingService;
use App\Services\Accounting\JournalEntryService;
use App\Services\Pos\PosReturnService;
use App\Services\Pos\PosSaleService;
use App\Services\Pos\PosShiftAccountingService;
use App\Services\Pos\PosShiftService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PosShiftAccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Warehouse $warehouse;

    private PosShiftService $shiftService;

    private PosSaleService $saleService;

    private PosReturnService $returnService;

    private AccountingSettingService $settingService;

    private Journal $salesJournal;

    private Account $defaultRevenueAccount;

    private Account $shortageAccount;

    private Account $overageAccount;

    private PaymentMethod $cashMethod;

    private PaymentMethod $visaMethod;

    private AccountingPeriod $openPeriod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsSuperAdmin();

        $this->seed([
            AccountingSeeder::class,
            PaymentMethodSeeder::class,
            WarehouseSeeder::class,
        ]);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->shiftService = app(PosShiftService::class);
        $this->saleService = app(PosSaleService::class);
        $this->returnService = app(PosReturnService::class);
        $this->settingService = app(AccountingSettingService::class);

        $fiscalYear = FiscalYear::query()->create([
            'code' => 'FY-POS',
            'name' => 'السنة المالية لنقاط البيع',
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

        $this->salesJournal = Journal::query()->where('code', 'SAL')->firstOrFail();
        $this->defaultRevenueAccount = Account::query()->where('code', '4101')->firstOrFail();
        $this->shortageAccount = Account::query()->where('code', '5210')->firstOrFail();
        $this->overageAccount = Account::query()->where('code', '4201')->firstOrFail();

        $this->cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();
        $this->visaMethod = PaymentMethod::query()->where('type', PaymentMethodType::VISA)->firstOrFail();

        $cashAccount = Account::query()->where('code', '1101')->firstOrFail();
        $bankAccount = Account::query()->where('code', '1102')->firstOrFail();
        $this->cashMethod->update(['account_id' => $cashAccount->id]);
        $this->visaMethod->update(['account_id' => $bankAccount->id]);

        $this->settingService->updateSettings([
            'pos_sales_journal_id' => $this->salesJournal->id,
            'pos_sales_revenue_account_id' => $this->defaultRevenueAccount->id,
            'pos_cash_shortage_account_id' => $this->shortageAccount->id,
            'pos_cash_overage_account_id' => $this->overageAccount->id,
        ]);
    }

    private function createStockedProduct(float $price, ?ProductCategory $category = null): Product
    {
        $product = Product::factory()->create([
            'selling_price' => $price,
            'category_id' => $category?->id,
        ]);

        WarehouseStock::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $product->id,
            'quantity' => '100.000',
        ]);

        return $product;
    }

    public function test_close_shift_posts_sales_collection_and_shortage_entries_grouped_by_category_and_method(): void
    {
        $incomeType = AccountType::query()->where('code', AccountTypeCode::Income->value)->firstOrFail();
        $booksIncome = Account::query()->create([
            'account_type_id' => $incomeType->id,
            'code' => '4110',
            'name' => 'إيرادات الكتب',
            'is_active' => true,
        ]);
        $stationeryIncome = Account::query()->create([
            'account_type_id' => $incomeType->id,
            'code' => '4111',
            'name' => 'إيرادات الأدوات المكتبية',
            'is_active' => true,
        ]);

        $booksCatA = ProductCategory::factory()->create(['name' => 'كتب فقه', 'income_account_id' => $booksIncome->id]);
        $booksCatB = ProductCategory::factory()->create(['name' => 'كتب حديث', 'income_account_id' => $booksIncome->id]);
        $stationeryCat = ProductCategory::factory()->create(['name' => 'أدوات', 'income_account_id' => $stationeryIncome->id]);
        $fallbackCat = ProductCategory::factory()->create(['name' => 'متنوعات', 'income_account_id' => null]);

        $book1 = $this->createStockedProduct(100.00, $booksCatA);
        $book2 = $this->createStockedProduct(50.00, $booksCatB);
        $pen = $this->createStockedProduct(30.00, $stationeryCat);
        $misc = $this->createStockedProduct(20.00, $fallbackCat);

        $shift = $this->shiftService->openShift($this->user, '500.00');

        // Sale 1: 1x book1 (100) + 1x book2 (50) with invoice discount 15.00 => net = 135.00
        // Multi-payment: Cash amount=85.00 (tendered=100.00, change=15.00), Visa amount=50.00
        $this->saleService->createSale([
            'shift_id' => $shift->id,
            'invoice_discount_type' => DiscountType::FIXED->value,
            'invoice_discount_value' => '15.00',
            'items' => [
                ['product_id' => $book1->id, 'quantity' => 1],
                ['product_id' => $book2->id, 'quantity' => 1],
            ],
            'payments' => [
                [
                    'payment_method_id' => $this->cashMethod->id,
                    'amount' => '85.00',
                    'tendered_amount' => '100.00',
                    'change_amount' => '15.00',
                ],
                [
                    'payment_method_id' => $this->visaMethod->id,
                    'amount' => '50.00',
                    'tendered_amount' => '50.00',
                    'change_amount' => '0.00',
                ],
            ],
        ], $this->user);

        // Sale 2: 1x pen (30) + 1x misc (20) => net = 50.00 paid by Cash
        $this->saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [
                ['product_id' => $pen->id, 'quantity' => 1],
                ['product_id' => $misc->id, 'quantity' => 1],
            ],
        ], $this->user);

        // Expected cash = 500 + 85 + 50 = 635.00. Close with 615.00 => shortage 20.00
        $closed = $this->shiftService->closeShift($shift, $this->user, '615.00', 'عجز 20');
        $this->assertTrue($closed->isClosed());

        $entries = $closed->journalEntries()->with('lines')->get()->keyBy('source_sub_type');
        $this->assertCount(3, $entries);

        // 1. Sales Revenue Entry (total 185.00: books 135.00 grouped in 1 line, stationery 30.00, fallback 20.00)
        $revEntry = $entries->get(PosShiftJournalEntryType::SalesRevenue->value);
        $this->assertNotNull($revEntry);
        $this->assertSame(JournalEntryStatus::Posted, $revEntry->status);
        $this->assertSame(PosShift::class, $revEntry->source_type);
        $this->assertSame($shift->id, $revEntry->source_id);
        $this->assertCount(4, $revEntry->lines);
        $this->assertSame('185.00', $revEntry->lines->firstWhere('account_id', $this->defaultRevenueAccount->id)?->debit);
        $this->assertSame('135.00', $revEntry->lines->firstWhere('account_id', $booksIncome->id)?->credit);
        $this->assertSame('30.00', $revEntry->lines->firstWhere('account_id', $stationeryIncome->id)?->credit);
        $this->assertNotNull($revEntry->lines->first(
            fn ($line): bool => $line->account_id === $this->defaultRevenueAccount->id && $line->credit === '20.00'
        ));

        // 2. Sales Collection Entry (Cash=135.00 using amount NOT tendered 150.00, Visa=50.00)
        $colEntry = $entries->get(PosShiftJournalEntryType::SalesCollection->value);
        $this->assertNotNull($colEntry);
        $this->assertSame(JournalEntryStatus::Posted, $colEntry->status);
        $this->assertSame('135.00', $colEntry->lines->firstWhere('account_id', $this->cashMethod->account_id)?->debit);
        $this->assertSame('50.00', $colEntry->lines->firstWhere('account_id', $this->visaMethod->account_id)?->debit);
        $this->assertSame('185.00', $colEntry->lines->firstWhere('account_id', $this->defaultRevenueAccount->id)?->credit);

        // 3. Cash Adjustment Entry (Shortage 20.00)
        $adjEntry = $entries->get(PosShiftJournalEntryType::CashAdjustment->value);
        $this->assertNotNull($adjEntry);
        $this->assertSame(JournalEntryStatus::Posted, $adjEntry->status);
        $this->assertSame('20.00', $adjEntry->lines->firstWhere('account_id', $this->shortageAccount->id)?->debit);
        $this->assertSame('20.00', $adjEntry->lines->firstWhere('account_id', $this->cashMethod->account_id)?->credit);
    }

    public function test_close_shift_posts_overage_when_actual_exceeds_expected_and_skips_when_zero_diff(): void
    {
        $product = $this->createStockedProduct(100.00);

        // Shift A: Overage of +35.00
        $shiftA = $this->shiftService->openShift($this->user, '200.00');
        $this->saleService->createSale([
            'shift_id' => $shiftA->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $this->user);

        $closedA = $this->shiftService->closeShift($shiftA, $this->user, '335.00');
        $adjA = $closedA->journalEntries()->with('lines')->where('source_sub_type', PosShiftJournalEntryType::CashAdjustment->value)->firstOrFail();
        $this->assertSame('35.00', $adjA->lines->firstWhere('account_id', $this->cashMethod->account_id)?->debit);
        $this->assertSame('35.00', $adjA->lines->firstWhere('account_id', $this->overageAccount->id)?->credit);

        // Shift B: Exact match (0 difference) -> no cash adjustment entry
        $shiftB = $this->shiftService->openShift($this->user, '200.00');
        $this->saleService->createSale([
            'shift_id' => $shiftB->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $this->user);

        $closedB = $this->shiftService->closeShift($shiftB, $this->user, '300.00');
        $this->assertCount(2, $closedB->journalEntries);
        $this->assertFalse($closedB->journalEntries()->where('source_sub_type', PosShiftJournalEntryType::CashAdjustment->value)->exists());
    }

    public function test_close_shift_posts_return_revenue_and_return_refund_entries_for_full_and_partial_returns(): void
    {
        $incomeType = AccountType::query()->where('code', AccountTypeCode::Income->value)->firstOrFail();
        $booksIncome = Account::query()->create([
            'account_type_id' => $incomeType->id,
            'code' => '4120',
            'name' => 'إيرادات كتب التراث',
            'is_active' => true,
        ]);

        $booksCat = ProductCategory::factory()->create(['name' => 'تراث', 'income_account_id' => $booksIncome->id]);
        $fallbackCat = ProductCategory::factory()->create(['name' => 'عام', 'income_account_id' => null]);

        $book = $this->createStockedProduct(100.00, $booksCat);
        $misc = $this->createStockedProduct(50.00, $fallbackCat);

        $shift = $this->shiftService->openShift($this->user, '1000.00');

        // Cash sale: 2x book (200) -> partial return of 1x book (100)
        $cashSale = $this->saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [['product_id' => $book->id, 'quantity' => 2]],
        ], $this->user);

        // Visa sale: 1x misc (50) -> full return (50)
        $visaSale = $this->saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $this->visaMethod->id,
            'items' => [['product_id' => $misc->id, 'quantity' => 1]],
        ], $this->user);

        $this->returnService->processReturn([
            'shift_id' => $shift->id,
            'pos_sale_id' => $cashSale->id,
            'items' => [['pos_sale_item_id' => $cashSale->items->first()->id, 'quantity' => 1]],
        ], $this->user);

        $this->returnService->processReturn([
            'shift_id' => $shift->id,
            'pos_sale_id' => $visaSale->id,
            'items' => [['pos_sale_item_id' => $visaSale->items->first()->id, 'quantity' => 1]],
        ], $this->user);

        // Expected cash = 1000 + 200 - 100 = 1100.00
        $closed = $this->shiftService->closeShift($shift, $this->user, '1100.00');
        $entries = $closed->journalEntries()->with('lines')->get()->keyBy('source_sub_type');

        $this->assertCount(4, $entries);

        // Return Revenue Reversal: Dr booksIncome 100, Dr defaultRevenue 50 | Cr defaultRevenue 150
        $retRev = $entries->get(PosShiftJournalEntryType::ReturnRevenue->value);
        $this->assertNotNull($retRev);
        $this->assertSame('100.00', $retRev->lines->firstWhere('account_id', $booksIncome->id)?->debit);
        $this->assertSame('50.00', $retRev->lines->firstWhere('account_id', $this->defaultRevenueAccount->id)?->debit);
        $this->assertNotNull($retRev->lines->first(
            fn ($line): bool => $line->account_id === $this->defaultRevenueAccount->id && $line->credit === '150.00'
        ));

        // Return Refund: Dr defaultRevenue 150 | Cr Cash 100, Cr Visa 50
        $retRef = $entries->get(PosShiftJournalEntryType::ReturnRefund->value);
        $this->assertNotNull($retRef);
        $this->assertSame('150.00', $retRef->lines->firstWhere('account_id', $this->defaultRevenueAccount->id)?->debit);
        $this->assertSame('100.00', $retRef->lines->firstWhere('account_id', $this->cashMethod->account_id)?->credit);
        $this->assertSame('50.00', $retRef->lines->firstWhere('account_id', $this->visaMethod->account_id)?->credit);
    }

    public function test_shift_entries_are_immutable_visible_in_shift_view_and_idempotent(): void
    {
        $product = $this->createStockedProduct(100.00);
        $shift = $this->shiftService->openShift($this->user, '500.00');
        $this->saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $this->user);

        $closeRes = $this->postJson("/api/pos/shifts/{$shift->id}/close", [
            'actual_cash' => 590.00,
        ])->assertOk();

        $this->assertCount(3, $closeRes->json('data.journal_entries'));

        // Re-submitting close fails and does not duplicate entries
        $this->postJson("/api/pos/shifts/{$shift->id}/close", [
            'actual_cash' => 590.00,
        ])->assertUnprocessable();

        // Direct re-invocation of PosShiftAccountingService is strictly idempotent
        app(PosShiftAccountingService::class)->postShiftClosingEntries($shift->fresh(), $this->user, '-10.00', now());
        $this->assertSame(3, JournalEntry::query()->where('source_type', PosShift::class)->where('source_id', $shift->id)->count());

        // Visible in Shift View (show + paginated journal-entries) and openable via JournalEntry show endpoint
        $showRes = $this->getJson("/api/pos/shifts/{$shift->id}")->assertOk();
        $this->assertCount(3, $showRes->json('data.journal_entries'));

        $paginatedRes = $this->getJson("/api/pos/shifts/{$shift->id}/journal-entries")->assertOk();
        $this->assertCount(3, $paginatedRes->json('data'));

        $entryId = $showRes->json('data.journal_entries.0.id');
        $this->getJson("/api/accounting/journal-entries/{$entryId}")
            ->assertOk()
            ->assertJsonPath('data.status', JournalEntryStatus::Posted->value)
            ->assertJsonPath('data.source_type', PosShift::class)
            ->assertJsonPath('data.source_id', $shift->id);

        // Cannot update, delete, or re-post via API or Service
        $this->putJson("/api/accounting/journal-entries/{$entryId}", [
            'journal_id' => $this->salesJournal->id,
            'fiscal_year_id' => $this->openPeriod->fiscal_year_id,
            'accounting_period_id' => $this->openPeriod->id,
            'entry_date' => now()->toDateString(),
            'lines' => [
                ['account_id' => $this->defaultRevenueAccount->id, 'debit' => '100.00', 'credit' => '0.00'],
                ['account_id' => $this->cashMethod->account_id, 'debit' => '0.00', 'credit' => '100.00'],
            ],
        ])->assertUnprocessable();

        $this->deleteJson("/api/accounting/journal-entries/{$entryId}")->assertUnprocessable();
        $this->postJson("/api/accounting/journal-entries/{$entryId}/post")->assertUnprocessable();

        $entryModel = JournalEntry::query()->findOrFail($entryId);
        $this->expectException(ValidationException::class);
        app(JournalEntryService::class)->delete($entryModel);
    }

    public function test_failed_accounting_validation_rolls_back_and_keeps_shift_open(): void
    {
        $product = $this->createStockedProduct(100.00);
        $shift = $this->shiftService->openShift($this->user, '500.00');
        $this->saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $this->user);

        // 1. Missing overage account on overage -> rollback, shift stays open
        $this->settingService->updateSettings(['pos_cash_overage_account_id' => null]);

        $this->postJson("/api/pos/shifts/{$shift->id}/close", [
            'actual_cash' => 625.00,
        ])->assertUnprocessable()->assertJsonValidationErrors(['pos_cash_overage_account_id']);

        $this->assertTrue($shift->fresh()->isOpen());
        $this->assertSame(0, JournalEntry::query()->where('source_type', PosShift::class)->where('source_id', $shift->id)->count());

        // 2. Closed accounting period -> rollback, shift stays open
        $this->settingService->updateSettings(['pos_cash_overage_account_id' => $this->overageAccount->id]);
        $this->openPeriod->update(['status' => AccountingPeriodStatus::Closed->value]);

        $this->postJson("/api/pos/shifts/{$shift->id}/close", [
            'actual_cash' => 600.00,
        ])->assertUnprocessable()->assertJsonValidationErrors(['accounting_period_id']);

        $this->assertTrue($shift->fresh()->isOpen());
        $this->assertSame(0, JournalEntry::query()->where('source_type', PosShift::class)->where('source_id', $shift->id)->count());
    }

    public function test_rejects_closing_when_multiple_cash_methods_used_in_shift(): void
    {
        $secondCashAccount = Account::query()->where('code', '1102')->firstOrFail();
        $secondCashMethod = PaymentMethod::query()->create([
            'name' => 'خزينة مسائية',
            'type' => PaymentMethodType::CASH,
            'account_id' => $secondCashAccount->id,
            'is_active' => true,
        ]);

        $product = $this->createStockedProduct(100.00);
        $shift = $this->shiftService->openShift($this->user, '500.00');

        $this->saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $this->cashMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $this->user);

        $this->saleService->createSale([
            'shift_id' => $shift->id,
            'payment_method_id' => $secondCashMethod->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ], $this->user);

        // Shortage with 2 cash methods used -> rejected cleanly, shift remains open
        $this->postJson("/api/pos/shifts/{$shift->id}/close", [
            'actual_cash' => 690.00,
        ])->assertUnprocessable()->assertJsonValidationErrors(['shift']);

        $this->assertTrue($shift->fresh()->isOpen());
        $this->assertSame(0, JournalEntry::query()->where('source_type', PosShift::class)->where('source_id', $shift->id)->count());
    }
}
