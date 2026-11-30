<?php

declare(strict_types=1);

namespace Tests\Feature\Expense;

use App\Enums\Accounting\AccountingPeriodStatus;
use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\FiscalYearStatus;
use App\Enums\Accounting\JournalEntryStatus;
use App\Enums\Accounting\JournalType;
use App\Enums\Payment\PaymentStatus;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Models\User;
use App\Services\Accounting\AccountingSettingRegistry;
use App\Services\Expense\ExpenseService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpensePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $payableAccount;

    private Account $bankCashAccount;

    private Account $expenseAccount;

    private ExpenseCategory $category;

    private PaymentMethod $cashMethod;

    private Journal $cashJournal;

    private Journal $expenseJournal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsSuperAdmin();
        $this->seed([AccountingSeeder::class, PaymentMethodSeeder::class]);

        $fiscalYear = FiscalYear::query()->create([
            'code' => 'FY-2026',
            'name' => '2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => FiscalYearStatus::Open->value,
        ]);

        AccountingPeriod::query()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'name' => 'Nov 2026',
            'period_number' => 11,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'status' => AccountingPeriodStatus::Open->value,
        ]);

        $this->payableAccount = Account::query()
            ->where('is_active', true)
            ->whereHas('accountType', static fn ($q) => $q->where('code', AccountTypeCode::Payable->value))
            ->firstOrFail();

        $this->bankCashAccount = Account::query()
            ->where('is_active', true)
            ->whereHas('accountType', static fn ($q) => $q->where('code', AccountTypeCode::BankCash->value))
            ->firstOrFail();

        $this->expenseAccount = Account::query()
            ->where('is_active', true)
            ->whereHas('accountType', static fn ($q) => $q->where('code', AccountTypeCode::Expenses->value))
            ->firstOrFail();

        $this->category = ExpenseCategory::factory()->create(['name' => 'Utilities']);

        $this->cashMethod = PaymentMethod::query()->where('is_active', true)->firstOrFail();
        $this->cashMethod->update(['account_id' => $this->bankCashAccount->id]);

        $this->cashJournal = Journal::query()->where('type', JournalType::Cash->value)->firstOrFail();
        $this->expenseJournal = Journal::query()->where('type', JournalType::Expense->value)->firstOrFail();

        Setting::query()->create([
            'type' => AccountingSettingRegistry::SETTING_TYPE,
            'data' => [
                'accounts_payable' => $this->payableAccount->id,
            ],
        ]);
    }

    private function createExpense(?int $contactId = null, string $amount = '500.00', bool $post = true): Expense
    {
        $res = $this->postJson('/api/expenses', [
            'contact_id' => $contactId,
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount->id,
                'expense_category_id' => $this->category->id,
                'description' => 'Electricity',
                'amount' => $amount,
            ]],
        ])->assertCreated();

        $expense = Expense::query()->findOrFail((int) $res->json('data.id'));

        if ($post) {
            $expense = app(ExpenseService::class)->postExpense($expense, $this->user);
        }

        return $expense;
    }

    public function test_draft_and_cancelled_expenses_cannot_be_paid(): void
    {
        $draft = $this->createExpense(null, '300.00', post: false);

        $this->postJson('/api/payments', [
            'payment_type' => 'send',
            'related_type' => 'supplier',
            'contact_id' => null,
            'payment_method_id' => $this->cashMethod->id,
            'journal_id' => $this->cashJournal->id,
            'payment_date' => '2026-11-15',
            'amount' => '100.00',
            'allocations' => [[
                'expense_id' => $draft->id,
                'allocated_amount' => '100.00',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['allocations.0.expense_id']);

        $cancelled = app(ExpenseService::class)->cancelExpense($draft, $this->user);

        $this->postJson('/api/payments', [
            'payment_type' => 'send',
            'related_type' => 'supplier',
            'contact_id' => null,
            'payment_method_id' => $this->cashMethod->id,
            'journal_id' => $this->cashJournal->id,
            'payment_date' => '2026-11-15',
            'amount' => '100.00',
            'allocations' => [[
                'expense_id' => $cancelled->id,
                'allocated_amount' => '100.00',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['allocations.0.expense_id']);
    }

    public function test_full_payment_on_posted_expense_without_supplier_posts_balanced_journal_entry_and_updates_balance(): void
    {
        $expense = $this->createExpense(null, '450.00', post: true);

        $this->getJson("/api/expenses/{$expense->id}")
            ->assertOk()
            ->assertJsonPath('data.paid_amount', '0.00')
            ->assertJsonPath('data.outstanding_amount', '450.00');

        $payRes = $this->postJson('/api/payments', [
            'payment_type' => 'send',
            'related_type' => 'supplier',
            'contact_id' => null,
            'payment_method_id' => $this->cashMethod->id,
            'journal_id' => $this->cashJournal->id,
            'payment_date' => '2026-11-20',
            'amount' => '450.00',
            'allocations' => [[
                'expense_id' => $expense->id,
                'allocated_amount' => '450.00',
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.status', PaymentStatus::DRAFT->value);

        $paymentId = (int) $payRes->json('data.id');

        // Draft payment already reserves outstanding balance
        $this->getJson("/api/expenses/{$expense->id}")
            ->assertOk()
            ->assertJsonPath('data.paid_amount', '450.00')
            ->assertJsonPath('data.outstanding_amount', '0.00');

        // Post payment
        $this->postJson("/api/payments/{$paymentId}/post")
            ->assertOk()
            ->assertJsonPath('data.status', PaymentStatus::POSTED->value);

        $paymentEntry = JournalEntry::query()
            ->where('source_type', (new Payment)->getMorphClass())
            ->where('source_id', $paymentId)
            ->with('lines')
            ->firstOrFail();

        $this->assertSame(JournalEntryStatus::Posted, $paymentEntry->status);
        $this->assertNull($paymentEntry->contact_id);

        $debitLine = $paymentEntry->lines->firstWhere('debit', '450.00');
        $creditLine = $paymentEntry->lines->firstWhere('credit', '450.00');
        $this->assertNotNull($debitLine);
        $this->assertNotNull($creditLine);
        $this->assertSame($this->payableAccount->id, $debitLine->account_id);
        $this->assertSame($this->bankCashAccount->id, $creditLine->account_id);
    }

    public function test_partial_payments_overpayment_rejection_and_cancellation_restore_balance(): void
    {
        $supplier = Contact::factory()->create([
            'is_supplier' => true,
            'is_active' => true,
        ]);

        $expense = $this->createExpense($supplier->id, '500.00', post: true);

        // First partial payment (200.00)
        $p1 = $this->postJson('/api/payments', [
            'payment_type' => 'send',
            'related_type' => 'supplier',
            'contact_id' => $supplier->id,
            'payment_method_id' => $this->cashMethod->id,
            'journal_id' => $this->cashJournal->id,
            'payment_date' => '2026-11-20',
            'amount' => '200.00',
            'allocations' => [[
                'expense_id' => $expense->id,
                'allocated_amount' => '200.00',
            ]],
        ])->assertCreated();

        $p1Id = (int) $p1->json('data.id');
        $this->postJson("/api/payments/{$p1Id}/post")->assertOk();

        $this->getJson("/api/expenses/{$expense->id}")
            ->assertOk()
            ->assertJsonPath('data.paid_amount', '200.00')
            ->assertJsonPath('data.outstanding_amount', '300.00');

        // Overpayment (300.01) is rejected
        $this->postJson('/api/payments', [
            'payment_type' => 'send',
            'related_type' => 'supplier',
            'contact_id' => $supplier->id,
            'payment_method_id' => $this->cashMethod->id,
            'journal_id' => $this->cashJournal->id,
            'payment_date' => '2026-11-21',
            'amount' => '300.01',
            'allocations' => [[
                'expense_id' => $expense->id,
                'allocated_amount' => '300.01',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['allocations.0.allocated_amount']);

        // Second partial draft payment (150.00)
        $p2 = $this->postJson('/api/payments', [
            'payment_type' => 'send',
            'related_type' => 'supplier',
            'contact_id' => $supplier->id,
            'payment_method_id' => $this->cashMethod->id,
            'journal_id' => $this->cashJournal->id,
            'payment_date' => '2026-11-21',
            'amount' => '150.00',
            'allocations' => [[
                'expense_id' => $expense->id,
                'allocated_amount' => '150.00',
            ]],
        ])->assertCreated();

        $p2Id = (int) $p2->json('data.id');

        $this->getJson("/api/expenses/{$expense->id}")
            ->assertOk()
            ->assertJsonPath('data.paid_amount', '350.00')
            ->assertJsonPath('data.outstanding_amount', '150.00');

        // Cancelling draft payment restores unpaid balance to 300.00
        $this->postJson("/api/payments/{$p2Id}/cancel")->assertOk();

        $this->getJson("/api/expenses/{$expense->id}")
            ->assertOk()
            ->assertJsonPath('data.paid_amount', '200.00')
            ->assertJsonPath('data.outstanding_amount', '300.00');

        $this->assertDatabaseMissing('journal_entries', [
            'source_type' => (new Payment)->getMorphClass(),
            'source_id' => $p2Id,
        ]);
    }

    public function test_expense_payment_rejects_mismatched_supplier(): void
    {
        $supplier1 = Contact::factory()->create(['is_supplier' => true, 'is_active' => true]);
        $supplier2 = Contact::factory()->create(['is_supplier' => true, 'is_active' => true]);

        $expense = $this->createExpense($supplier1->id, '250.00', post: true);

        $this->postJson('/api/payments', [
            'payment_type' => 'send',
            'related_type' => 'supplier',
            'contact_id' => $supplier2->id,
            'payment_method_id' => $this->cashMethod->id,
            'journal_id' => $this->cashJournal->id,
            'payment_date' => '2026-11-20',
            'amount' => '250.00',
            'allocations' => [[
                'expense_id' => $expense->id,
                'allocated_amount' => '250.00',
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['allocations.0.expense_id']);
    }
}
