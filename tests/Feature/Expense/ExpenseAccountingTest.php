<?php

declare(strict_types=1);

namespace Tests\Feature\Expense;

use App\Enums\Accounting\AccountingPeriodStatus;
use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\FiscalYearStatus;
use App\Enums\Accounting\JournalEntryStatus;
use App\Enums\Accounting\JournalType;
use App\Enums\ExpenseStatus;
use App\Events\Expense\ExpenseCancelled;
use App\Events\Expense\ExpenseDeleted;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Setting;
use App\Models\User;
use App\Services\Accounting\AccountingSettingRegistry;
use App\Services\Expense\ExpenseService;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExpenseAccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private FiscalYear $fy;

    private AccountingPeriod $period;

    private Journal $expenseJournal;

    private Account $expenseAccount1;

    private Account $expenseAccount2;

    private Account $defaultPayableAccount;

    private ExpenseCategory $category1;

    private ExpenseCategory $category2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccountingSeeder::class);
        $this->user = $this->createSuperAdmin();

        $this->fy = FiscalYear::query()->create([
            'code' => 'FY-2026',
            'name' => 'FY 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => FiscalYearStatus::Open->value,
        ]);

        $this->period = AccountingPeriod::query()->create([
            'fiscal_year_id' => $this->fy->id,
            'period_number' => 11,
            'name' => 'Nov 2026',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'status' => AccountingPeriodStatus::Open->value,
        ]);

        $this->expenseJournal = Journal::query()->where('code', 'EXP')->firstOrFail();

        $expenseAccounts = Account::query()
            ->where('is_active', true)
            ->whereHas('accountType', static fn ($q) => $q->where('code', AccountTypeCode::Expenses->value))
            ->orderBy('id')
            ->get();

        $this->expenseAccount1 = $expenseAccounts->get(0);
        $this->expenseAccount2 = $expenseAccounts->get(1) ?? $this->expenseAccount1;

        $this->defaultPayableAccount = Account::query()
            ->where('is_active', true)
            ->whereHas('accountType', static fn ($q) => $q->where('code', AccountTypeCode::Payable->value))
            ->firstOrFail();

        Setting::query()->create([
            'type' => AccountingSettingRegistry::SETTING_TYPE,
            'data' => [
                'accounts_payable' => $this->defaultPayableAccount->id,
            ],
        ]);

        $this->category1 = ExpenseCategory::factory()->create(['name' => 'Utilities']);
        $this->category2 = ExpenseCategory::factory()->create(['name' => 'Maintenance']);
    }

    public function test_creating_expense_creates_balanced_draft_journal_entry_with_item_debit_lines_and_default_payable(): void
    {
        Sanctum::actingAs($this->user);

        $res = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [
                [
                    'account_id' => $this->expenseAccount1->id,
                    'expense_category_id' => $this->category1->id,
                    'description' => 'Electricity bill',
                    'amount' => '120.50',
                ],
                [
                    'account_id' => $this->expenseAccount2->id,
                    'expense_category_id' => $this->category2->id,
                    'description' => null,
                    'amount' => '79.50',
                ],
            ],
        ])->assertCreated();

        $expenseId = $res->json('data.id');
        $expenseNumber = $res->json('data.expense_number');

        /** @var JournalEntry|null $entry */
        $entry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId)
            ->with('lines')
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame(JournalEntryStatus::Draft, $entry->status);
        $this->assertSame($this->expenseJournal->id, $entry->journal_id);
        $this->assertSame($this->fy->id, $entry->fiscal_year_id);
        $this->assertSame($this->period->id, $entry->accounting_period_id);
        $this->assertNull($entry->contact_id);
        $this->assertSame('2026-11-15', $entry->entry_date->toDateString());
        $this->assertSame($expenseNumber, $entry->reference);
        $this->assertSame(__('accounting.labels.expense_entry_description', ['number' => $expenseNumber]), $entry->description);

        $lines = $entry->lines->sortBy('line_number')->values();
        $this->assertCount(3, $lines);

        // Debit lines
        $this->assertSame($this->expenseAccount1->id, $lines[0]->account_id);
        $this->assertSame('120.50', $lines[0]->debit);
        $this->assertSame('0.00', $lines[0]->credit);
        $this->assertSame('Electricity bill', $lines[0]->label);

        $this->assertSame($this->expenseAccount2->id, $lines[1]->account_id);
        $this->assertSame('79.50', $lines[1]->debit);
        $this->assertSame('0.00', $lines[1]->credit);
        $this->assertSame('Maintenance', $lines[1]->label);

        // Credit line using default accounts_payable
        $this->assertSame($this->defaultPayableAccount->id, $lines[2]->account_id);
        $this->assertSame('0.00', $lines[2]->debit);
        $this->assertSame('200.00', $lines[2]->credit);
        $this->assertSame($expenseNumber, $lines[2]->label);
    }

    public function test_uses_supplier_payable_account_when_valid_and_falls_back_when_null(): void
    {
        Sanctum::actingAs($this->user);

        $payableTypeId = $this->defaultPayableAccount->account_type_id;
        $customPayable = Account::query()->create([
            'account_type_id' => $payableTypeId,
            'code' => '211999',
            'name' => 'Custom Supplier Payable',
            'is_active' => true,
        ]);

        $supplierWithAccount = Contact::factory()->create([
            'name' => 'Supplier A',
            'is_supplier' => true,
            'is_active' => true,
            'payable_account_id' => $customPayable->id,
        ]);

        $res1 = $this->postJson('/api/expenses', [
            'contact_id' => $supplierWithAccount->id,
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => 100,
            ]],
        ])->assertCreated();

        $entry1 = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $res1->json('data.id'))
            ->with('lines')
            ->firstOrFail();

        $this->assertSame($supplierWithAccount->id, $entry1->contact_id);
        $creditLine1 = $entry1->lines->firstWhere('credit', '100.00');
        $this->assertSame($customPayable->id, $creditLine1->account_id);
        $this->assertSame('Supplier A', $creditLine1->label);

        // Supplier without payable_account_id falls back to default accounts_payable
        $supplierWithoutAccount = Contact::factory()->create([
            'name' => 'Supplier B',
            'is_supplier' => true,
            'is_active' => true,
            'payable_account_id' => null,
        ]);

        $res2 = $this->postJson('/api/expenses', [
            'contact_id' => $supplierWithoutAccount->id,
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => 50,
            ]],
        ])->assertCreated();

        $entry2 = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $res2->json('data.id'))
            ->with('lines')
            ->firstOrFail();

        $creditLine2 = $entry2->lines->firstWhere('credit', '50.00');
        $this->assertSame($this->defaultPayableAccount->id, $creditLine2->account_id);
    }

    public function test_rejects_invalid_supplier_payable_account_without_falling_back_and_rolls_back(): void
    {
        Sanctum::actingAs($this->user);

        // Inactive payable account on supplier
        $inactivePayable = Account::query()->create([
            'account_type_id' => $this->defaultPayableAccount->account_type_id,
            'code' => '211998',
            'name' => 'Inactive Payable',
            'is_active' => false,
        ]);

        $supplierInactiveAcc = Contact::factory()->create([
            'is_supplier' => true,
            'is_active' => true,
            'payable_account_id' => $inactivePayable->id,
        ]);

        $this->postJson('/api/expenses', [
            'contact_id' => $supplierInactiveAcc->id,
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => 100,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['contact_id']);

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('expense_items', 0);
        $this->assertDatabaseCount('journal_entries', 0);

        // Wrong account type on supplier (Expenses instead of Payable)
        $supplierWrongType = Contact::factory()->create([
            'is_supplier' => true,
            'is_active' => true,
            'payable_account_id' => $this->expenseAccount1->id,
        ]);

        $this->postJson('/api/expenses', [
            'contact_id' => $supplierWrongType->id,
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => 100,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['contact_id']);

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_rejects_expense_when_no_valid_payable_account_is_configured(): void
    {
        Sanctum::actingAs($this->user);

        Setting::query()->where('type', AccountingSettingRegistry::SETTING_TYPE)->delete();
        $this->defaultPayableAccount->update(['is_active' => false]);

        $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => 100,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['contact_id']);

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_updating_expense_updates_same_draft_journal_entry_and_lines_without_creating_new_entry(): void
    {
        Sanctum::actingAs($this->user);

        $supplier = Contact::factory()->create([
            'name' => 'Vendor X',
            'is_supplier' => true,
            'is_active' => true,
        ]);

        $createRes = $this->postJson('/api/expenses', [
            'contact_id' => $supplier->id,
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-10',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'description' => 'Initial line',
                'amount' => 100,
            ]],
        ])->assertCreated();

        $expenseId = $createRes->json('data.id');
        $itemId = $createRes->json('data.items.0.id');

        $originalEntry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId)
            ->firstOrFail();

        $secondJournal = Journal::query()->create([
            'code' => 'EXP-2',
            'name' => 'Second Expense Journal',
            'type' => JournalType::Expense,
            'is_active' => true,
        ]);

        $this->putJson("/api/expenses/{$expenseId}", [
            'contact_id' => null,
            'journal_id' => $secondJournal->id,
            'expense_date' => '2026-11-20',
            'items' => [
                [
                    'id' => $itemId,
                    'account_id' => $this->expenseAccount2->id,
                    'expense_category_id' => $this->category2->id,
                    'description' => 'Updated line',
                    'amount' => 150,
                ],
                [
                    'account_id' => $this->expenseAccount1->id,
                    'expense_category_id' => $this->category1->id,
                    'description' => 'Added line',
                    'amount' => 50,
                ],
            ],
        ])->assertOk();

        $this->assertSame(1, JournalEntry::query()->where('source_type', 'expense')->where('source_id', $expenseId)->count());

        $updatedEntry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId)
            ->with('lines')
            ->firstOrFail();

        $this->assertSame($originalEntry->id, $updatedEntry->id);
        $this->assertSame($originalEntry->entry_number, $updatedEntry->entry_number);
        $this->assertSame($secondJournal->id, $updatedEntry->journal_id);
        $this->assertNull($updatedEntry->contact_id);
        $this->assertSame('2026-11-20', $updatedEntry->entry_date->toDateString());

        $lines = $updatedEntry->lines->sortBy('line_number')->values();
        $this->assertCount(3, $lines);
        $this->assertSame('150.00', $lines[0]->debit);
        $this->assertSame('50.00', $lines[1]->debit);
        $this->assertSame('200.00', $lines[2]->credit);
    }

    public function test_journal_entry_failure_on_update_rolls_back_expense_and_items_completely(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-10',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'description' => 'Original',
                'amount' => 100,
            ]],
        ])->assertCreated();

        $expenseId = $createRes->json('data.id');
        $itemId = $createRes->json('data.items.0.id');

        // Attempt update into a date with no open accounting period -> JE context fails -> full rollback
        $this->putJson("/api/expenses/{$expenseId}", [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-10-15',
            'items' => [[
                'id' => $itemId,
                'account_id' => $this->expenseAccount2->id,
                'expense_category_id' => $this->category2->id,
                'description' => 'Should rollback',
                'amount' => 999,
            ]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['accounting_period_id']);

        $expense = Expense::query()->with('items')->findOrFail($expenseId);
        $this->assertSame('2026-11-10', $expense->expense_date->toDateString());
        $this->assertSame('100.00', $expense->total);
        $this->assertSame('Original', $expense->items->first()->description);
    }

    public function test_posting_expense_posts_existing_linked_journal_entry_preserving_id_and_number(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'description' => 'Office rent',
                'amount' => '350.00',
            ]],
        ])->assertCreated();

        $expenseId = (int) $createRes->json('data.id');
        $expense = Expense::query()->findOrFail($expenseId);

        $originalEntry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId)
            ->firstOrFail();

        $this->assertSame(JournalEntryStatus::Draft, $originalEntry->status);

        $posted = app(ExpenseService::class)->postExpense($expense, $this->user);

        $this->assertSame(ExpenseStatus::POSTED, $posted->status);
        $this->assertSame($this->user->id, $posted->posted_by);
        $this->assertNotNull($posted->posted_at);

        $this->assertSame(
            1,
            JournalEntry::query()->where('source_type', 'expense')->where('source_id', $expenseId)->count()
        );

        $postedEntry = JournalEntry::query()->findOrFail($originalEntry->id);
        $this->assertSame($originalEntry->id, $postedEntry->id);
        $this->assertSame($originalEntry->entry_number, $postedEntry->entry_number);
        $this->assertSame(JournalEntryStatus::Posted, $postedEntry->status);
        $this->assertSame($this->user->id, $postedEntry->posted_by);
        $this->assertNotNull($postedEntry->posted_at);
    }

    public function test_posting_expense_failure_rolls_back_expense_and_keeps_journal_entry_draft(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '100.00',
            ]],
        ])->assertCreated();

        $expenseId = (int) $createRes->json('data.id');
        $expense = Expense::query()->findOrFail($expenseId);

        // Close accounting period after expense creation
        $this->period->update(['status' => AccountingPeriodStatus::Closed->value]);

        try {
            app(ExpenseService::class)->postExpense($expense, $this->user);
            $this->fail('Expected ValidationException when accounting period is closed.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('accounting_period_id', $e->errors());
        }

        $freshExpense = Expense::query()->findOrFail($expenseId);
        $this->assertSame(ExpenseStatus::DRAFT, $freshExpense->status);
        $this->assertNull($freshExpense->posted_by);
        $this->assertNull($freshExpense->posted_at);

        $entry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId)
            ->firstOrFail();
        $this->assertSame(JournalEntryStatus::Draft, $entry->status);
    }

    public function test_posting_expense_fails_when_linked_journal_entry_is_missing(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '100.00',
            ]],
        ])->assertCreated();

        $expenseId = (int) $createRes->json('data.id');
        $expense = Expense::query()->findOrFail($expenseId);

        // Remove linked journal entry directly to simulate missing entry
        $entry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId)
            ->firstOrFail();
        $entry->lines()->delete();
        $entry->delete();

        try {
            app(ExpenseService::class)->postExpense($expense, $this->user);
            $this->fail('Expected ValidationException when linked journal entry is missing.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('journal_entry', $e->errors());
        }

        $freshExpense = Expense::query()->findOrFail($expenseId);
        $this->assertSame(ExpenseStatus::DRAFT, $freshExpense->status);
        $this->assertNull($freshExpense->posted_by);
        $this->assertNull($freshExpense->posted_at);
    }

    public function test_posting_expense_rejects_already_posted_and_cancelled_expenses(): void
    {
        Sanctum::actingAs($this->user);

        $service = app(ExpenseService::class);

        $res1 = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '100.00',
            ]],
        ])->assertCreated();

        $postedExpense = Expense::query()->findOrFail((int) $res1->json('data.id'));
        $service->postExpense($postedExpense, $this->user);

        try {
            $service->postExpense($postedExpense, $this->user);
            $this->fail('Expected ValidationException when posting an already-posted expense.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $res2 = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '75.00',
            ]],
        ])->assertCreated();

        $cancelledExpense = Expense::query()->findOrFail((int) $res2->json('data.id'));
        $service->cancelExpense($cancelledExpense, $this->user, 'No longer needed');

        try {
            $service->postExpense($cancelledExpense, $this->user);
            $this->fail('Expected ValidationException when posting a cancelled expense.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    public function test_cancelling_draft_expense_removes_linked_draft_journal_entry_and_lines(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '150.00',
            ]],
        ])->assertCreated();

        $expenseId = (int) $createRes->json('data.id');
        $expense = Expense::query()->findOrFail($expenseId);

        $entry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId)
            ->firstOrFail();

        $cancelled = app(ExpenseService::class)->cancelExpense($expense, $this->user, 'Duplicate entry');

        $this->assertSame(ExpenseStatus::CANCELLED, $cancelled->status);
        $this->assertStringContainsString('Duplicate entry', (string) $cancelled->notes);
        $this->assertDatabaseMissing('journal_entries', ['id' => $entry->id]);
        $this->assertDatabaseMissing('journal_entry_lines', ['journal_entry_id' => $entry->id]);

        // Duplicate cancellation is rejected
        try {
            app(ExpenseService::class)->cancelExpense($cancelled, $this->user);
            $this->fail('Expected ValidationException when cancelling an already-cancelled expense.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }

    public function test_cancelling_expense_rejects_posted_expense_and_rolls_back_when_linked_entry_is_posted(): void
    {
        Sanctum::actingAs($this->user);

        $service = app(ExpenseService::class);

        $res1 = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '200.00',
            ]],
        ])->assertCreated();

        $postedExpense = Expense::query()->findOrFail((int) $res1->json('data.id'));
        $service->postExpense($postedExpense, $this->user);

        $postedEntry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $postedExpense->id)
            ->firstOrFail();

        try {
            $service->cancelExpense($postedExpense, $this->user);
            $this->fail('Expected ValidationException when cancelling a posted expense.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertDatabaseHas('journal_entries', [
            'id' => $postedEntry->id,
            'status' => JournalEntryStatus::Posted->value,
        ]);

        // Even if Expense row is Draft, a Posted linked Journal Entry blocks cancellation and rolls back
        $res2 = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'notes' => 'Original note',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '220.00',
            ]],
        ])->assertCreated();

        $draftWithPostedJe = Expense::query()->findOrFail((int) $res2->json('data.id'));
        $linkedEntry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $draftWithPostedJe->id)
            ->firstOrFail();
        $linkedEntry->update([
            'status' => JournalEntryStatus::Posted->value,
            'posted_by' => $this->user->id,
            'posted_at' => now(),
        ]);

        try {
            $service->cancelExpense($draftWithPostedJe, $this->user, 'Should rollback');
            $this->fail('Expected ValidationException when linked journal entry is posted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $fresh = Expense::query()->findOrFail($draftWithPostedJe->id);
        $this->assertSame(ExpenseStatus::DRAFT, $fresh->status);
        $this->assertSame('Original note', $fresh->notes);
        $this->assertDatabaseHas('journal_entries', [
            'id' => $linkedEntry->id,
            'status' => JournalEntryStatus::Posted->value,
        ]);
    }

    public function test_cancelling_expense_rolls_back_on_unexpected_listener_failure(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'notes' => 'Keep intact',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '180.00',
            ]],
        ])->assertCreated();

        $expenseId = (int) $createRes->json('data.id');
        $expense = Expense::query()->findOrFail($expenseId);

        Event::listen(ExpenseCancelled::class, static function (): void {
            throw new \RuntimeException('Simulated cancellation failure');
        });

        try {
            app(ExpenseService::class)->cancelExpense($expense, $this->user, 'Should rollback');
            $this->fail('Expected RuntimeException to trigger transaction rollback.');
        } catch (\RuntimeException) {
            // expected
        }

        $fresh = Expense::query()->findOrFail($expenseId);
        $this->assertSame(ExpenseStatus::DRAFT, $fresh->status);
        $this->assertSame('Keep intact', $fresh->notes);
        $this->assertDatabaseHas('journal_entries', [
            'source_type' => 'expense',
            'source_id' => $expenseId,
            'status' => JournalEntryStatus::Draft->value,
        ]);
    }

    public function test_deleting_draft_expense_removes_linked_draft_journal_entry_and_leaves_no_orphans(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '95.00',
            ]],
        ])->assertCreated();

        $expenseId = (int) $createRes->json('data.id');
        $entry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId)
            ->firstOrFail();

        $this->deleteJson("/api/expenses/{$expenseId}")->assertOk();

        $this->assertDatabaseMissing('expenses', ['id' => $expenseId]);
        $this->assertDatabaseMissing('expense_items', ['expense_id' => $expenseId]);
        $this->assertDatabaseMissing('journal_entries', ['id' => $entry->id]);
        $this->assertDatabaseMissing('journal_entry_lines', ['journal_entry_id' => $entry->id]);
    }

    public function test_deleting_expense_with_posted_journal_entry_is_rejected_and_rolls_back(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '310.00',
            ]],
        ])->assertCreated();

        $expenseId = (int) $createRes->json('data.id');
        $expense = Expense::query()->findOrFail($expenseId);

        $entry = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId)
            ->firstOrFail();
        $entry->update([
            'status' => JournalEntryStatus::Posted->value,
            'posted_by' => $this->user->id,
            'posted_at' => now(),
        ]);

        $this->deleteJson("/api/expenses/{$expenseId}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->assertDatabaseHas('expenses', ['id' => $expenseId]);
        $this->assertDatabaseHas('journal_entries', [
            'id' => $entry->id,
            'status' => JournalEntryStatus::Posted->value,
        ]);

        // Also verify posted expense cannot be deleted via service or API
        $expense->update([
            'status' => ExpenseStatus::POSTED,
            'posted_by' => $this->user->id,
            'posted_at' => now(),
        ]);

        try {
            app(ExpenseService::class)->deleteExpense($expense);
            $this->fail('Expected ValidationException when deleting a posted expense.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertDatabaseHas('expenses', ['id' => $expenseId]);
        $this->assertDatabaseHas('journal_entries', ['id' => $entry->id]);
    }

    public function test_deleting_expense_rolls_back_all_changes_on_failure(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '125.00',
            ]],
        ])->assertCreated();

        $expenseId = (int) $createRes->json('data.id');
        $expense = Expense::query()->findOrFail($expenseId);

        Event::listen(ExpenseDeleted::class, static function (): void {
            throw new \RuntimeException('Simulated deletion failure');
        });

        try {
            app(ExpenseService::class)->deleteExpense($expense);
            $this->fail('Expected RuntimeException to trigger transaction rollback.');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertDatabaseHas('expenses', ['id' => $expenseId]);
        $this->assertDatabaseHas('expense_items', ['expense_id' => $expenseId]);
        $this->assertDatabaseHas('journal_entries', [
            'source_type' => 'expense',
            'source_id' => $expenseId,
            'status' => JournalEntryStatus::Draft->value,
        ]);
    }

    public function test_journal_selector_endpoint_returns_only_active_expense_journals(): void
    {
        Sanctum::actingAs($this->user);

        $activeExpense2 = Journal::query()->create([
            'code' => 'EXP-OPS',
            'name' => 'Operations Expense Journal',
            'type' => JournalType::Expense,
            'is_active' => true,
        ]);

        Journal::query()->create([
            'code' => 'EXP-INACTIVE',
            'name' => 'Inactive Expense Journal',
            'type' => JournalType::Expense,
            'is_active' => false,
        ]);

        Journal::query()->create([
            'code' => 'PUR-TEST',
            'name' => 'Purchase Journal',
            'type' => JournalType::Purchase,
            'is_active' => true,
        ]);

        $res = $this->getJson('/api/accounting/journals?type=Expense&is_active=1&per_page=10')
            ->assertOk()
            ->assertJsonPath('success', true);

        $returnedIds = collect($res->json('data'))->pluck('id')->all();
        $this->assertContains($this->expenseJournal->id, $returnedIds);
        $this->assertContains($activeExpense2->id, $returnedIds);
        foreach ($res->json('data') as $row) {
            $this->assertSame(JournalType::Expense->value, $row['type']);
            $this->assertTrue((bool) $row['is_active']);
        }

        // Supports backend search
        $searchRes = $this->getJson('/api/accounting/journals?type=Expense&is_active=1&search=Operations')
            ->assertOk();
        $this->assertCount(1, $searchRes->json('data'));
        $this->assertSame($activeExpense2->id, $searchRes->json('data.0.id'));
    }

    public function test_cancelled_expense_update_returns_cancelled_validation_message(): void
    {
        Sanctum::actingAs($this->user);

        $createRes = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '100.00',
            ]],
        ])->assertCreated();

        $expenseId = (int) $createRes->json('data.id');
        $expense = Expense::query()->findOrFail($expenseId);

        app(ExpenseService::class)->cancelExpense($expense, $this->user, 'Cancelled before edit');

        $this->putJson("/api/expenses/{$expenseId}", [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-16',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '200.00',
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['status'])
            ->assertJsonPath('errors.status.0', __('expenses.errors.cannot_modify_cancelled_expense'));
    }

    public function test_post_and_cancel_api_endpoints_handle_lifecycle_authorization_and_invalid_transitions(): void
    {
        Sanctum::actingAs($this->user);

        $createRes1 = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'reference_number' => 'REF-POST-1',
                'description' => 'API post test',
                'amount' => '250.00',
            ]],
        ])->assertCreated();

        $expenseId1 = (int) $createRes1->json('data.id');
        $originalJe = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId1)
            ->firstOrFail();

        // Unauthorized user without expenses.update receives 403
        $unauthorizedUser = User::factory()->create();
        Sanctum::actingAs($unauthorizedUser);
        $this->postJson("/api/expenses/{$expenseId1}/post")->assertForbidden();
        $this->postJson("/api/expenses/{$expenseId1}/cancel")->assertForbidden();

        // Authorized user posts expense via API
        Sanctum::actingAs($this->user);
        $postRes = $this->postJson("/api/expenses/{$expenseId1}/post")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', ExpenseStatus::POSTED->value)
            ->assertJsonPath('data.journal.id', $this->expenseJournal->id)
            ->assertJsonPath('data.items.0.account.id', $this->expenseAccount1->id)
            ->assertJsonPath('data.items.0.category.id', $this->category1->id);

        $this->assertSame($this->user->id, $postRes->json('data.posted_by.id'));

        $postedJe = JournalEntry::query()->findOrFail($originalJe->id);
        $this->assertSame($originalJe->entry_number, $postedJe->entry_number);
        $this->assertSame(JournalEntryStatus::Posted, $postedJe->status);

        // Duplicate post and cancel on posted expense are rejected
        $this->postJson("/api/expenses/{$expenseId1}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
        $this->postJson("/api/expenses/{$expenseId1}/cancel")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // Cancel draft expense via API
        $createRes2 = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '120.00',
            ]],
        ])->assertCreated();

        $expenseId2 = (int) $createRes2->json('data.id');
        $draftJe2 = JournalEntry::query()
            ->where('source_type', 'expense')
            ->where('source_id', $expenseId2)
            ->firstOrFail();

        $cancelRes = $this->postJson("/api/expenses/{$expenseId2}/cancel", [
            'reason' => 'Cancelled via API',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', ExpenseStatus::CANCELLED->value);

        $this->assertStringContainsString('Cancelled via API', (string) $cancelRes->json('data.notes'));
        $this->assertDatabaseMissing('journal_entries', ['id' => $draftJe2->id]);

        // Duplicate cancel and post on cancelled expense are rejected
        $this->postJson("/api/expenses/{$expenseId2}/cancel")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
        $this->postJson("/api/expenses/{$expenseId2}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_post_and_cancel_api_endpoints_roll_back_on_missing_or_posted_journal_entry(): void
    {
        Sanctum::actingAs($this->user);

        // Missing linked JE prevents posting via API
        $res1 = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '100.00',
            ]],
        ])->assertCreated();

        $expenseId1 = (int) $res1->json('data.id');
        $je1 = JournalEntry::query()->where('source_type', 'expense')->where('source_id', $expenseId1)->firstOrFail();
        $je1->lines()->delete();
        $je1->delete();

        $this->postJson("/api/expenses/{$expenseId1}/post")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['journal_entry']);
        $this->assertSame(ExpenseStatus::DRAFT, Expense::query()->findOrFail($expenseId1)->status);

        // Posted linked JE blocks cancelling draft expense via API and preserves JE
        $res2 = $this->postJson('/api/expenses', [
            'journal_id' => $this->expenseJournal->id,
            'expense_date' => '2026-11-15',
            'items' => [[
                'account_id' => $this->expenseAccount1->id,
                'expense_category_id' => $this->category1->id,
                'amount' => '150.00',
            ]],
        ])->assertCreated();

        $expenseId2 = (int) $res2->json('data.id');
        $je2 = JournalEntry::query()->where('source_type', 'expense')->where('source_id', $expenseId2)->firstOrFail();
        $je2->update([
            'status' => JournalEntryStatus::Posted->value,
            'posted_by' => $this->user->id,
            'posted_at' => now(),
        ]);

        $this->postJson("/api/expenses/{$expenseId2}/cancel")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
        $this->assertSame(ExpenseStatus::DRAFT, Expense::query()->findOrFail($expenseId2)->status);
        $this->assertDatabaseHas('journal_entries', [
            'id' => $je2->id,
            'status' => JournalEntryStatus::Posted->value,
        ]);
    }
}
