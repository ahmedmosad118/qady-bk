<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\FiscalYearStatus;
use App\Enums\Accounting\JournalEntryStatus;
use App\Enums\Accounting\JournalType;
use App\Enums\PaymentMethodType;
use App\Enums\PurchaseInvoiceStatus;
use App\Models\Account;
use App\Models\AccountClass;
use App\Models\AccountingPeriod;
use App\Models\AccountType;
use App\Models\Contact;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\PaymentMethod;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Models\PosShift;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseInvoice;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_require_authentication(): void
    {
        $this->getJson('/api/reports/sales-summary')->assertUnauthorized();
        $this->getJson('/api/reports/shifts')->assertUnauthorized();
        $this->getJson('/api/reports/inventory-valuation')->assertUnauthorized();
        $this->getJson('/api/reports/trial-balance')->assertUnauthorized();
        $this->getJson('/api/reports/account-statement')->assertUnauthorized();
        $this->getJson('/api/reports/aging')->assertUnauthorized();
    }

    public function test_sales_summary_groups_by_book_and_author_with_exact_math(): void
    {
        $user = $this->createSuperAdmin();
        Sanctum::actingAs($user);

        $this->seed(PaymentMethodSeeder::class);
        $pm = PaymentMethod::query()->where('type', PaymentMethodType::CASH)->firstOrFail();

        $category = ProductCategory::factory()->create(['name' => 'Fiction']);
        $book = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Al-Muqaddimah',
            'author' => 'Ibn Khaldun',
            'publisher' => 'Dar Al-Qadi',
            'purchase_price' => '50.00',
            'selling_price' => '120.00',
            'is_active' => true,
        ]);

        $shift = PosShift::create([
            'shift_number' => 'SH-0001',
            'opening_balance' => '100.00',
            'opened_by' => $user->id,
            'opened_at' => now()->subHour(),
        ]);

        $sale = PosSale::create([
            'invoice_number' => 'POS-0001',
            'shift_id' => $shift->id,
            'payment_method_id' => $pm->id,
            'created_by' => $user->id,
            'subtotal' => '240.00',
            'items_discount_total' => '0.00',
            'invoice_discount_amount' => '0.00',
            'grand_total' => '240.00',
            'sold_at' => now(),
        ]);

        PosSaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $book->id,
            'product_snapshot' => ['name' => $book->name],
            'quantity' => '2.000',
            'original_unit_price' => '120.00',
            'unit_price' => '120.00',
            'discount_amount' => '0.00',
            'subtotal' => '240.00',
            'total' => '240.00',
            'allocated_invoice_discount' => '0.00',
        ]);

        $this->getJson('/api/reports/sales-summary?preset=this_month&group_by=book')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.gross_sales', '240.00')
            ->assertJsonPath('data.summary.net_sales', '240.00')
            ->assertJsonPath('data.summary.estimated_cogs', '100.00')
            ->assertJsonPath('data.summary.estimated_profit', '140.00')
            ->assertJsonPath('data.items.0.label', 'Al-Muqaddimah')
            ->assertJsonPath('data.items.0.estimated_profit', '140.00');

        $this->getJson('/api/reports/sales-summary?preset=this_month&group_by=author')
            ->assertOk()
            ->assertJsonPath('data.items.0.label', 'Ibn Khaldun')
            ->assertJsonPath('data.items.0.net_amount', '240.00');
    }

    public function test_shifts_report_returns_variance_summary(): void
    {
        $user = $this->createSuperAdmin();
        Sanctum::actingAs($user);

        PosShift::create([
            'shift_number' => 'SH-0002',
            'opened_by' => $user->id,
            'closed_by' => $user->id,
            'opening_balance' => '100.00',
            'expected_cash' => '500.00',
            'actual_cash' => '490.00',
            'difference' => '-10.00',
            'opened_at' => now()->subHours(4),
            'closed_at' => now()->subHour(),
        ]);

        $this->getJson('/api/reports/shifts?preset=this_month&status=closed')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.shifts_count', 1)
            ->assertJsonPath('data.summary.total_difference', '-10.00')
            ->assertJsonPath('data.items.0.status', 'closed');
    }

    public function test_inventory_valuation_report_computes_cost_and_retail_values(): void
    {
        $user = $this->createSuperAdmin();
        Sanctum::actingAs($user);

        $this->seed(WarehouseSeeder::class);
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();

        $book = Product::factory()->create([
            'name' => 'Arabic Grammar',
            'purchase_price' => '40.00',
            'selling_price' => '100.00',
            'is_active' => true,
        ]);

        WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $book->id,
            'quantity' => '3.000',
        ]);

        $this->getJson("/api/reports/inventory-valuation?warehouse_id={$warehouse->id}&stock_status=low_stock")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.products_count', 1)
            ->assertJsonPath('data.summary.total_cost_value', '120.00')
            ->assertJsonPath('data.summary.total_retail_value', '300.00')
            ->assertJsonPath('data.items.0.stock_status', 'low_stock');
    }

    public function test_trial_balance_and_account_statement_reflect_posted_entries(): void
    {
        $user = $this->createSuperAdmin();
        Sanctum::actingAs($user);

        $class = AccountClass::create(['code' => '1', 'name' => 'Assets', 'normal_balance' => 'debit']);
        $type = AccountType::create([
            'account_class_id' => $class->id,
            'code' => AccountTypeCode::BankCash->value,
            'name' => 'Bank & Cash',
            'include_in_balance_sheet' => true,
            'include_in_profit_loss' => false,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $cash = Account::create([
            'account_type_id' => $type->id,
            'code' => '1110',
            'name' => 'Main Cash',
            'is_active' => true,
        ]);
        $capital = Account::create([
            'account_type_id' => $type->id,
            'code' => '3100',
            'name' => 'Capital',
            'is_active' => true,
        ]);

        $journal = Journal::create([
            'code' => 'GEN',
            'name' => 'General',
            'type' => JournalType::Miscellaneous->value,
            'is_active' => true,
        ]);

        $fiscalYear = FiscalYear::create([
            'name' => 'FY ' . now()->year,
            'code' => 'FY' . now()->year,
            'start_date' => now()->startOfYear()->toDateString(),
            'end_date' => now()->endOfYear()->toDateString(),
            'status' => FiscalYearStatus::Open->value,
        ]);

        $period = AccountingPeriod::create([
            'fiscal_year_id' => $fiscalYear->id,
            'name' => now()->format('M Y'),
            'period_number' => (int) now()->month,
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'is_closed' => false,
        ]);

        $entry = JournalEntry::create([
            'journal_id' => $journal->id,
            'fiscal_year_id' => $fiscalYear->id,
            'accounting_period_id' => $period->id,
            'entry_number' => 'JE-0001',
            'entry_date' => now()->toDateString(),
            'description' => 'Opening capital',
            'status' => JournalEntryStatus::Posted->value,
            'created_by' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => now(),
        ]);

        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $cash->id,
            'line_number' => 1,
            'label' => 'Cash In',
            'debit' => '1000.00',
            'credit' => '0.00',
        ]);
        JournalEntryLine::create([
            'journal_entry_id' => $entry->id,
            'account_id' => $capital->id,
            'line_number' => 2,
            'label' => 'Capital',
            'debit' => '0.00',
            'credit' => '1000.00',
        ]);

        $this->getJson('/api/reports/trial-balance?preset=this_month')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.closing_debit', '1000.00')
            ->assertJsonPath('data.summary.closing_credit', '1000.00');

        $this->getJson("/api/reports/account-statement?preset=this_month&account_id={$cash->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.closing_balance', '1000.00')
            ->assertJsonPath('data.items.0.running_balance', '1000.00');
    }

    public function test_aging_report_buckets_overdue_purchase_invoices(): void
    {
        $user = $this->createSuperAdmin();
        Sanctum::actingAs($user);

        $supplier = Contact::factory()->create([
            'name' => 'Al-Fajr Printing',
            'is_supplier' => true,
        ]);

        PurchaseInvoice::create([
            'invoice_number' => 'PINV-0001',
            'supplier_id' => $supplier->id,
            'invoice_date' => now()->subDays(45)->toDateString(),
            'due_date' => now()->subDays(15)->toDateString(),
            'subtotal' => '750.00',
            'discount_amount' => '0.00',
            'additional_expenses_total' => '0.00',
            'total' => '750.00',
            'status' => PurchaseInvoiceStatus::POSTED->value,
            'created_by' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => now()->subDays(45),
        ]);

        $this->getJson('/api/reports/aging')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.days_1_30', '750.00')
            ->assertJsonPath('data.summary.total_outstanding', '750.00')
            ->assertJsonPath('data.items.0.supplier_name', 'Al-Fajr Printing');
    }

    public function test_export_endpoint_downloads_excel_and_rejects_unknown_report(): void
    {
        $user = $this->createSuperAdmin();
        Sanctum::actingAs($user);

        $this->get('/api/reports/export/sales-summary?locale=ar')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->getJson('/api/reports/export/unknown-report')
            ->assertStatus(404);
    }

    public function test_invalid_filter_parameters_return_validation_error(): void
    {
        $user = $this->createSuperAdmin();
        Sanctum::actingAs($user);

        $this->getJson('/api/reports/sales-summary?preset=invalid&group_by=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['preset', 'group_by']);
    }
}
