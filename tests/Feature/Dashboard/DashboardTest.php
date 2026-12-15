<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\FiscalYearStatus;
use App\Enums\Accounting\JournalEntryStatus;
use App\Enums\Accounting\JournalType;
use App\Enums\ExpenseStatus;
use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryDocumentType;
use App\Enums\Payment\PaymentRelatedType;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\PaymentType;
use App\Enums\PaymentMethodType;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\StockMovementDirection;
use App\Models\Account;
use App\Models\AccountClass;
use App\Models\AccountingPeriod;
use App\Models\AccountType;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\FiscalYear;
use App\Models\InventoryDocument;
use App\Models\InventoryDocumentItem;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentMethod;
use App\Models\PosReturn;
use App\Models\PosReturnItem;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Models\PosShift;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseInvoice;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Pos\PosShiftService;
use Carbon\Carbon;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Warehouse $warehouse;

    protected PaymentMethod $cashMethod;

    protected PosShift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $superAdminRole = Role::query()->create([
            'name' => 'Super Admin',
            'guard_name' => 'web',
            'is_super_admin' => true,
            'is_system' => true,
        ]);
        $this->user->assignRole($superAdminRole);
        Sanctum::actingAs($this->user);

        $this->seed(PaymentMethodSeeder::class);
        $this->seed(WarehouseSeeder::class);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->cashMethod = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();

        $this->shift = app(PosShiftService::class)->openShift($this->user, 100.00);
    }

    public function test_unauthenticated_user_cannot_access_dashboard(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/dashboard')
            ->assertUnauthorized();
    }

    public function test_non_super_admin_cannot_access_dashboard(): void
    {
        $regularUser = User::factory()->create();
        Sanctum::actingAs($regularUser);

        $this->getJson('/api/dashboard')
            ->assertForbidden();
    }

    public function test_dashboard_validates_date_range_parameters(): void
    {
        $this->getJson('/api/dashboard?preset=invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['preset']);

        $this->getJson('/api/dashboard?preset=custom')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_from', 'date_to']);

        $this->getJson('/api/dashboard?preset=custom&date_from=2026-11-10&date_to=2026-11-05')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);

        $this->getJson('/api/dashboard?preset=custom&date_from=2025-01-01&date_to=2026-06-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);
    }

    public function test_dashboard_handles_empty_datasets_cleanly(): void
    {
        $response = $this->getJson('/api/dashboard?preset=today');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.sales.kpis.net_sales', '0.00')
            ->assertJsonPath('data.sales.kpis.sales_count', 0)
            ->assertJsonPath('data.sales.kpis.average_invoice_value', '0.00')
            ->assertJsonPath('data.sales.kpis.sales_growth_pct', '0.00')
            ->assertJsonPath('data.inventory.summary.total_quantity', '0.000')
            ->assertJsonPath('data.inventory.summary.total_cost_value', '0.00')
            ->assertJsonPath('data.financial.cash_and_bank.total', '0.00')
            ->assertJsonPath('data.financial.net_profit.available', false);
    }

    public function test_sales_kpis_returns_and_previous_period_comparison(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-15 14:00:00'));

        try {
            $category = ProductCategory::factory()->create(['name' => 'القانون المدني']);
            $bookA = Product::factory()->create([
                'category_id' => $category->id,
                'name' => 'الوسيط',
                'purchase_price' => '60.00',
                'selling_price' => '100.00',
            ]);
            $bookB = Product::factory()->create([
                'category_id' => $category->id,
                'name' => 'شرح العقوبات',
                'purchase_price' => '90.00',
                'selling_price' => '100.00',
            ]);

            // Yesterday (previous period for 'today'): 200.00 net sales
            $prevSale = PosSale::query()->create([
                'invoice_number' => 'INV-PREV-001',
                'shift_id' => $this->shift->id,
                'payment_method_id' => $this->cashMethod->id,
                'subtotal' => '200.00',
                'grand_total' => '200.00',
                'created_by' => $this->user->id,
                'sold_at' => Carbon::parse('2026-11-14 11:00:00'),
            ]);
            PosSaleItem::query()->create([
                'sale_id' => $prevSale->id,
                'product_id' => $bookA->id,
                'product_snapshot' => ['name' => $bookA->name],
                'quantity' => '2.000',
                'original_unit_price' => '100.00',
                'unit_price' => '100.00',
                'subtotal' => '200.00',
                'total' => '200.00',
                'allocated_invoice_discount' => '0.00',
            ]);

            // Today: 300.00 sale + 100.00 return => 200.00? Let's make 400.00 sale - 100.00 return = 300.00 (+50% growth)
            $todaySale = PosSale::query()->create([
                'invoice_number' => 'INV-TODAY-001',
                'shift_id' => $this->shift->id,
                'payment_method_id' => $this->cashMethod->id,
                'subtotal' => '400.00',
                'grand_total' => '400.00',
                'created_by' => $this->user->id,
                'sold_at' => Carbon::parse('2026-11-15 10:00:00'),
            ]);
            $saleItemA = PosSaleItem::query()->create([
                'sale_id' => $todaySale->id,
                'product_id' => $bookA->id,
                'product_snapshot' => ['name' => $bookA->name],
                'quantity' => '3.000',
                'original_unit_price' => '100.00',
                'unit_price' => '100.00',
                'subtotal' => '300.00',
                'total' => '300.00',
                'allocated_invoice_discount' => '0.00',
            ]);
            PosSaleItem::query()->create([
                'sale_id' => $todaySale->id,
                'product_id' => $bookB->id,
                'product_snapshot' => ['name' => $bookB->name],
                'quantity' => '1.000',
                'original_unit_price' => '100.00',
                'unit_price' => '100.00',
                'subtotal' => '100.00',
                'total' => '100.00',
                'allocated_invoice_discount' => '0.00',
            ]);

            $return = PosReturn::query()->create([
                'return_number' => 'RET-TODAY-001',
                'pos_sale_id' => $todaySale->id,
                'shift_id' => $this->shift->id,
                'payment_method_id' => $this->cashMethod->id,
                'total_returned' => '100.00',
                'created_by' => $this->user->id,
                'returned_at' => Carbon::parse('2026-11-15 12:00:00'),
            ]);
            PosReturnItem::query()->create([
                'pos_return_id' => $return->id,
                'pos_sale_item_id' => $saleItemA->id,
                'product_id' => $bookA->id,
                'quantity' => '1.000',
                'unit_price' => '100.00',
                'refund_amount' => '100.00',
            ]);

            $response = $this->getJson('/api/dashboard?preset=today');
            $response->assertOk()
                ->assertJsonPath('data.sales.kpis.gross_sales', '400.00')
                ->assertJsonPath('data.sales.kpis.total_returns', '100.00')
                ->assertJsonPath('data.sales.kpis.net_sales', '300.00')
                ->assertJsonPath('data.sales.kpis.prev_net_sales', '200.00')
                ->assertJsonPath('data.sales.kpis.sales_growth_pct', '50.00')
                ->assertJsonPath('data.sales.kpis.sales_count', 1)
                ->assertJsonPath('data.sales.kpis.returns_count', 1)
                ->assertJsonPath('data.sales.kpis.average_invoice_value', '400.00')
                // Estimated COGS: (2 * 60) + (1 * 90) = 210.00; Gross profit = 300 - 210 = 90.00
                ->assertJsonPath('data.sales.kpis.estimated_cogs', '210.00')
                ->assertJsonPath('data.sales.kpis.estimated_gross_profit', '90.00')
                ->assertJsonPath('data.sales.kpis.gross_margin_pct', '30.00')
                ->assertJsonPath('data.sales.kpis.gross_profit_is_estimated', true);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_inventory_valuation_alerts_and_movements(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-15 12:00:00'));

        try {
            $outBook = Product::factory()->create(['purchase_price' => '50.00', 'selling_price' => '80.00', 'is_active' => true]);
            $lowBook = Product::factory()->create(['purchase_price' => '40.00', 'selling_price' => '70.00', 'is_active' => true]);
            $healthyBook = Product::factory()->create(['purchase_price' => '25.00', 'selling_price' => '50.00', 'is_active' => true]);

            WarehouseStock::query()->create(['warehouse_id' => $this->warehouse->id, 'product_id' => $outBook->id, 'quantity' => '0.000']);
            WarehouseStock::query()->create(['warehouse_id' => $this->warehouse->id, 'product_id' => $lowBook->id, 'quantity' => '3.000']);
            WarehouseStock::query()->create(['warehouse_id' => $this->warehouse->id, 'product_id' => $healthyBook->id, 'quantity' => '10.000']);

            $invDoc = InventoryDocument::query()->create([
                'document_number' => 'INV-DOC-001',
                'document_type' => InventoryDocumentType::OPENING_BALANCE,
                'destination_warehouse_id' => $this->warehouse->id,
                'status' => InventoryDocumentStatus::DRAFT,
                'document_date' => '2026-11-15',
                'created_by' => $this->user->id,
            ]);
            $invDocItem = InventoryDocumentItem::query()->create([
                'inventory_document_id' => $invDoc->id,
                'product_id' => $healthyBook->id,
                'quantity' => '10.000',
            ]);
            StockMovement::query()->create([
                'inventory_document_id' => $invDoc->id,
                'inventory_document_item_id' => $invDocItem->id,
                'product_id' => $healthyBook->id,
                'warehouse_id' => $this->warehouse->id,
                'direction' => StockMovementDirection::INBOUND,
                'quantity' => '10.000',
                'movement_date' => '2026-11-15',
                'created_by' => $this->user->id,
            ]);

            $response = $this->getJson('/api/dashboard?preset=today');

            // Total qty: 3 + 10 = 13.000
            // Cost value: (3 * 40) + (10 * 25) = 120 + 250 = 370.00
            $response->assertOk()
                ->assertJsonPath('data.inventory.summary.total_quantity', '13.000')
                ->assertJsonPath('data.inventory.summary.total_cost_value', '370.00')
                ->assertJsonPath('data.inventory.summary.wac_available', false)
                ->assertJsonPath('data.inventory.summary.out_of_stock_count', 1)
                ->assertJsonPath('data.inventory.summary.low_stock_count', 1)
                ->assertJsonPath('data.inventory.summary.slow_moving_count', 2)
                ->assertJsonPath('data.inventory.movements.inbound_qty', '10.000')
                ->assertJsonPath('data.inventory.movements.outbound_qty', '0.000');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_financial_overview_filters_drafts_and_computes_gl_balances_and_payables(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-15 12:00:00'));

        try {
            $supplier = Contact::factory()->create(['is_supplier' => true, 'is_customer' => false]);
            $bankType = AccountType::query()->create([
                'account_class_id' => $this->createAssetClassId(),
                'code' => AccountTypeCode::BankCash->value,
                'name' => 'Bank & Cash',
                'include_in_balance_sheet' => true,
                'include_in_profit_loss' => false,
                'sort_order' => 1,
                'is_active' => true,
            ]);
            $cashAccount = Account::query()->create([
                'account_type_id' => $bankType->id,
                'code' => '1001',
                'name' => 'Main Cash',
                'is_active' => true,
            ]);
            $expenseType = AccountType::query()->create([
                'account_class_id' => $bankType->account_class_id,
                'code' => AccountTypeCode::Expenses->value,
                'name' => 'Expenses',
                'include_in_balance_sheet' => false,
                'include_in_profit_loss' => true,
                'sort_order' => 2,
                'is_active' => true,
            ]);
            $expenseAccount = Account::query()->create([
                'account_type_id' => $expenseType->id,
                'code' => '5002',
                'name' => 'General Expense',
                'is_active' => true,
            ]);

            $journal = Journal::query()->create([
                'code' => 'GEN',
                'name' => 'General Journal',
                'type' => JournalType::Miscellaneous,
                'is_active' => true,
            ]);
            $fy = FiscalYear::query()->create([
                'code' => 'FY2026',
                'name' => '2026',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'status' => FiscalYearStatus::Open,
            ]);
            $period = AccountingPeriod::query()->create([
                'fiscal_year_id' => $fy->id,
                'name' => 'Nov 2026',
                'period_number' => 11,
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
                'status' => 'open',
            ]);

            // Posted Journal Entry: Debit Cash 1000, Credit Expense 1000
            $postedEntry = JournalEntry::query()->create([
                'journal_id' => $journal->id,
                'fiscal_year_id' => $fy->id,
                'accounting_period_id' => $period->id,
                'entry_number' => 'JE-001',
                'entry_date' => '2026-11-15',
                'status' => JournalEntryStatus::Posted,
                'created_by' => $this->user->id,
            ]);
            JournalEntryLine::query()->create(['journal_entry_id' => $postedEntry->id, 'account_id' => $cashAccount->id, 'line_number' => 1, 'debit' => '1000.00', 'credit' => '0.00']);
            JournalEntryLine::query()->create(['journal_entry_id' => $postedEntry->id, 'account_id' => $expenseAccount->id, 'line_number' => 2, 'debit' => '0.00', 'credit' => '1000.00']);

            // Draft Journal Entry (must NOT affect Cash balance)
            $draftEntry = JournalEntry::query()->create([
                'journal_id' => $journal->id,
                'fiscal_year_id' => $fy->id,
                'accounting_period_id' => $period->id,
                'entry_number' => 'JE-002',
                'entry_date' => '2026-11-15',
                'status' => JournalEntryStatus::Draft,
                'created_by' => $this->user->id,
            ]);
            JournalEntryLine::query()->create(['journal_entry_id' => $draftEntry->id, 'account_id' => $cashAccount->id, 'line_number' => 1, 'debit' => '5000.00', 'credit' => '0.00']);
            JournalEntryLine::query()->create(['journal_entry_id' => $draftEntry->id, 'account_id' => $expenseAccount->id, 'line_number' => 2, 'debit' => '0.00', 'credit' => '5000.00']);

            // Purchase Invoices: 1 posted (500.00, due yesterday => overdue, 200.00 paid => 300.00 outstanding), 1 draft (900.00)
            $postedPurchase = PurchaseInvoice::query()->create([
                'invoice_number' => 'PIN-001',
                'supplier_id' => $supplier->id,
                'invoice_date' => '2026-11-15',
                'due_date' => '2026-11-14',
                'subtotal' => '500.00',
                'total' => '500.00',
                'status' => PurchaseInvoiceStatus::POSTED,
                'created_by' => $this->user->id,
            ]);
            PurchaseInvoice::query()->create([
                'invoice_number' => 'PIN-002',
                'supplier_id' => $supplier->id,
                'invoice_date' => '2026-11-15',
                'due_date' => '2026-11-30',
                'subtotal' => '900.00',
                'total' => '900.00',
                'status' => PurchaseInvoiceStatus::DRAFT,
                'created_by' => $this->user->id,
            ]);

            $payment = Payment::query()->create([
                'payment_number' => 'PAY-001',
                'payment_type' => PaymentType::SEND,
                'related_type' => PaymentRelatedType::SUPPLIER,
                'contact_id' => $supplier->id,
                'payment_method_id' => $this->cashMethod->id,
                'journal_id' => $journal->id,
                'payment_date' => '2026-11-15',
                'amount' => '200.00',
                'status' => PaymentStatus::POSTED,
                'created_by' => $this->user->id,
            ]);
            PaymentAllocation::query()->create([
                'payment_id' => $payment->id,
                'allocatable_type' => (new PurchaseInvoice)->getMorphClass(),
                'allocatable_id' => $postedPurchase->id,
                'allocated_amount' => '200.00',
            ]);

            // Expenses: 1 posted (150.00), 1 draft (400.00)
            $expCat = ExpenseCategory::query()->create(['name' => 'كهرباء', 'is_active' => true]);
            $postedExpense = Expense::query()->create([
                'expense_number' => 'EXP-001',
                'journal_id' => $journal->id,
                'expense_date' => '2026-11-15',
                'subtotal' => '150.00',
                'total' => '150.00',
                'status' => ExpenseStatus::POSTED,
                'created_by' => $this->user->id,
            ]);
            ExpenseItem::query()->create([
                'expense_id' => $postedExpense->id,
                'expense_category_id' => $expCat->id,
                'description' => 'فاتورة كهرباء',
                'amount' => '150.00',
            ]);
            Expense::query()->create([
                'expense_number' => 'EXP-002',
                'journal_id' => $journal->id,
                'expense_date' => '2026-11-15',
                'subtotal' => '400.00',
                'total' => '400.00',
                'status' => ExpenseStatus::DRAFT,
                'created_by' => $this->user->id,
            ]);

            $response = $this->getJson('/api/dashboard?preset=today');

            $response->assertOk()
                ->assertJsonPath('data.financial.cash_and_bank.total', '1000.00')
                ->assertJsonPath('data.financial.purchases.posted_total', '500.00')
                ->assertJsonPath('data.financial.purchases.posted_count', 1)
                ->assertJsonPath('data.financial.supplier_payables.outstanding_total', '300.00')
                ->assertJsonPath('data.financial.supplier_payables.unpaid_count', 1)
                ->assertJsonPath('data.financial.supplier_payables.overdue_count', 1)
                ->assertJsonPath('data.financial.expenses.posted_total', '150.00')
                ->assertJsonPath('data.financial.expenses.posted_count', 1)
                ->assertJsonPath('data.financial.cash_flow.total_outflows', '200.00')
                ->assertJsonPath('data.financial.pending_documents.draft_journal_entries', 1)
                ->assertJsonPath('data.financial.pending_documents.draft_purchase_invoices', 1)
                ->assertJsonPath('data.financial.pending_documents.draft_expenses', 1);

            $alertKeys = collect($response->json('data.alerts'))->pluck('key')->all();
            $this->assertContains('overdue_supplier_invoices', $alertKeys);
            $this->assertContains('draft_journal_entries', $alertKeys);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createAssetClassId(): int
    {
        return (int) AccountClass::query()->create([
            'code' => 'asset',
            'name' => 'Assets',
            'sort_order' => 1,
        ])->id;
    }
}
