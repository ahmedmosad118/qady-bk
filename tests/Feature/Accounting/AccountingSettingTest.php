<?php

declare(strict_types=1);

namespace Tests\Feature\Accounting;

use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\JournalType;
use App\Models\Account;
use App\Models\AccountType;
use App\Models\Journal;
use App\Models\Setting;
use App\Models\User;
use App\Services\Accounting\AccountingSettingRegistry;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\PermissionsTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AccountingSettingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            PermissionsTableSeeder::class,
            AccountingSeeder::class,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->user = User::factory()->create();
        $this->user->givePermissionTo([
            'accounting.settings.view',
            'accounting.settings.update',
        ]);
    }

    public function test_only_receivable_and_payable_appear_in_items_with_compatible_active_accounts(): void
    {
        $receivableType = AccountType::query()->where('code', AccountTypeCode::Receivable->value)->firstOrFail();
        $payableType = AccountType::query()->where('code', AccountTypeCode::Payable->value)->firstOrFail();

        $inactiveReceivable = Account::query()->create([
            'account_type_id' => $receivableType->id,
            'code' => '1299',
            'name' => 'عملاء معطل',
            'is_active' => false,
        ]);

        $inactivePayable = Account::query()->create([
            'account_type_id' => $payableType->id,
            'code' => '2199',
            'name' => 'موردون معطل',
            'is_active' => false,
        ]);

        $res = $this->actingAs($this->user)
            ->getJson('/api/settings/accounting')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.type', AccountingSettingRegistry::SETTING_TYPE);

        $items = collect($res->json('data.items'))->keyBy('key');
        $this->assertSame([
            'accounts_receivable',
            'accounts_payable',
            'default_stock_input_account_id',
            'additional_expenses_account_id',
        ], $items->keys()->all());

        $stockInputAccount = Account::query()->where('system_key', 'stock_input')->firstOrFail();
        $this->assertSame($stockInputAccount->id, $items->get('default_stock_input_account_id')['account_id']);
        $this->assertFalse($items->get('default_stock_input_account_id')['required']);

        foreach (['inventory', 'capital', 'owner_current', 'sales_revenue', 'sales_returns', 'cost_of_goods_sold', 'operating_expenses'] as $legacyKey) {
            $this->assertFalse($items->has($legacyKey));
            $this->assertArrayNotHasKey($legacyKey, $res->json('data.compatible_accounts'));
        }

        $this->assertFalse($items->get('accounts_receivable')['required']);
        $this->assertFalse($items->get('accounts_payable')['required']);

        $activeReceivable = Account::query()->where('code', '1201')->firstOrFail();
        $activePayable = Account::query()->where('code', '2101')->firstOrFail();

        $recCompatibleIds = collect($res->json('data.compatible_accounts.accounts_receivable'))->pluck('id')->all();
        $this->assertSame([$activeReceivable->id], $recCompatibleIds);
        $this->assertNotContains($inactiveReceivable->id, $recCompatibleIds);

        $payCompatibleIds = collect($res->json('data.compatible_accounts.accounts_payable'))->pluck('id')->all();
        $this->assertSame([$activePayable->id], $payCompatibleIds);
        $this->assertNotContains($inactivePayable->id, $payCompatibleIds);
    }

    public function test_preserves_legacy_seven_keys_and_unrelated_json_keys_when_updating(): void
    {
        $receivable = Account::query()->where('code', '1201')->firstOrFail();
        $payable = Account::query()->where('code', '2101')->firstOrFail();

        Setting::query()->create([
            'type' => AccountingSettingRegistry::SETTING_TYPE,
            'data' => [
                'inventory' => 10,
                'capital' => 20,
                'owner_current' => null,
                'sales_revenue' => 30,
                'sales_returns' => 40,
                'cost_of_goods_sold' => 50,
                'operating_expenses' => 60,
                'custom_preserved_key' => 'keep_me',
                'cash' => 999,
                'bank' => 888,
            ],
        ]);

        // Update only accounts_receivable
        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'accounts_receivable' => $receivable->id,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.data.accounts_receivable', $receivable->id)
            ->assertJsonPath('data.data.inventory', 10)
            ->assertJsonPath('data.data.capital', 20)
            ->assertJsonPath('data.data.sales_revenue', 30)
            ->assertJsonPath('data.data.custom_preserved_key', 'keep_me');

        // Update only accounts_payable; accounts_receivable & legacy keys must remain intact
        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'accounts_payable' => $payable->id,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.data.accounts_receivable', $receivable->id)
            ->assertJsonPath('data.data.accounts_payable', $payable->id)
            ->assertJsonPath('data.data.inventory', 10)
            ->assertJsonPath('data.data.operating_expenses', 60)
            ->assertJsonPath('data.data.custom_preserved_key', 'keep_me');

        $freshData = Setting::query()->where('type', AccountingSettingRegistry::SETTING_TYPE)->firstOrFail()->data;
        $this->assertArrayNotHasKey('cash', $freshData);
        $this->assertArrayNotHasKey('bank', $freshData);

        // Clear both back to null
        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'accounts_receivable' => null,
                    'accounts_payable' => null,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.data.accounts_receivable', null)
            ->assertJsonPath('data.data.accounts_payable', null)
            ->assertJsonPath('data.data.inventory', 10);
    }

    public function test_rejects_invalid_inactive_or_wrong_type_accounts(): void
    {
        $receivableType = AccountType::query()->where('code', AccountTypeCode::Receivable->value)->firstOrFail();
        $inactiveReceivable = Account::query()->create([
            'account_type_id' => $receivableType->id,
            'code' => '1299',
            'name' => 'عملاء معطل',
            'is_active' => false,
        ]);

        $activeReceivable = Account::query()->where('code', '1201')->firstOrFail();
        $activePayable = Account::query()->where('code', '2101')->firstOrFail();

        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => ['accounts_receivable' => 999999],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.accounts_receivable']);

        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => ['accounts_receivable' => $inactiveReceivable->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.accounts_receivable']);

        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => ['accounts_receivable' => $activePayable->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.accounts_receivable']);

        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => ['accounts_payable' => $activeReceivable->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.accounts_payable']);

        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => ['default_stock_input_account_id' => $activePayable->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.default_stock_input_account_id']);

        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => ['default_stock_input_account_id' => $inactiveReceivable->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.default_stock_input_account_id']);
    }

    public function test_unauthorized_user_cannot_view_or_update_accounting_settings(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/settings/accounting')->assertForbidden();
        $this->putJson('/api/settings/accounting', ['settings' => ['accounts_receivable' => null]])->assertForbidden();

        $viewOnlyUser = User::factory()->create();
        $viewOnlyUser->givePermissionTo('accounting.settings.view');

        $this->actingAs($viewOnlyUser)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'pos_sales_journal_id' => null,
                    'pos_sales_revenue_account_id' => null,
                    'pos_cash_shortage_account_id' => null,
                ],
            ])
            ->assertForbidden();
    }

    public function test_pos_settings_and_compatible_options_are_loaded_correctly(): void
    {
        $incomeType = AccountType::query()->where('code', AccountTypeCode::Income->value)->firstOrFail();
        $otherIncomeType = AccountType::query()->where('code', AccountTypeCode::OtherIncome->value)->firstOrFail();
        $expensesType = AccountType::query()->where('code', AccountTypeCode::Expenses->value)->firstOrFail();
        $costOfRevenueType = AccountType::query()->where('code', AccountTypeCode::CostOfRevenue->value)->firstOrFail();

        $inactiveIncome = Account::query()->create([
            'account_type_id' => $incomeType->id,
            'code' => '4199',
            'name' => 'إيراد معطل',
            'is_active' => false,
        ]);

        $inactiveExpense = Account::query()->create([
            'account_type_id' => $expensesType->id,
            'code' => '5299',
            'name' => 'مصروف معطل',
            'is_active' => false,
        ]);

        $inactiveSalesJournal = Journal::query()->create([
            'code' => 'SAL-OFF',
            'name' => 'دفتر مبيعات معطل',
            'type' => JournalType::Sales,
            'is_active' => false,
        ]);

        $activeSalesJournal = Journal::query()->where('code', 'SAL')->firstOrFail();
        $purchaseJournal = Journal::query()->where('code', 'PUR')->firstOrFail();
        $salesRevenueAccount = Account::query()->where('code', '4101')->firstOrFail();
        $otherIncomeAccount = Account::query()->where('account_type_id', $otherIncomeType->id)->firstOrFail();
        $operatingExpensesAccount = Account::query()->where('code', '5210')->firstOrFail();
        $cogsAccount = Account::query()->where('account_type_id', $costOfRevenueType->id)->firstOrFail();

        $res = $this->actingAs($this->user)
            ->getJson('/api/settings/accounting')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pos_sales_journal_id', null);

        $posItems = collect($res->json('data.pos_items'))->keyBy('key');
        $this->assertSame([
            'pos_sales_revenue_account_id',
            'pos_cash_shortage_account_id',
            'pos_cash_overage_account_id',
        ], $posItems->keys()->all());
        $this->assertNull($posItems->get('pos_sales_revenue_account_id')['account_id']);
        $this->assertNull($posItems->get('pos_cash_shortage_account_id')['account_id']);
        $this->assertNull($posItems->get('pos_cash_overage_account_id')['account_id']);
        $this->assertFalse($posItems->get('pos_sales_revenue_account_id')['required']);
        $this->assertFalse($posItems->get('pos_cash_shortage_account_id')['required']);
        $this->assertFalse($posItems->get('pos_cash_overage_account_id')['required']);

        $salesJournalIds = collect($res->json('data.sales_journals'))->pluck('id')->all();
        $this->assertContains($activeSalesJournal->id, $salesJournalIds);
        $this->assertNotContains($inactiveSalesJournal->id, $salesJournalIds);
        $this->assertNotContains($purchaseJournal->id, $salesJournalIds);

        $revenueCompatibleIds = collect($res->json('data.compatible_accounts.pos_sales_revenue_account_id'))->pluck('id')->all();
        $this->assertContains($salesRevenueAccount->id, $revenueCompatibleIds);
        $this->assertNotContains($inactiveIncome->id, $revenueCompatibleIds);
        $this->assertNotContains($otherIncomeAccount->id, $revenueCompatibleIds);
        $this->assertNotContains($operatingExpensesAccount->id, $revenueCompatibleIds);

        $shortageCompatibleIds = collect($res->json('data.compatible_accounts.pos_cash_shortage_account_id'))->pluck('id')->all();
        $this->assertContains($operatingExpensesAccount->id, $shortageCompatibleIds);
        $this->assertNotContains($inactiveExpense->id, $shortageCompatibleIds);
        $this->assertNotContains($cogsAccount->id, $shortageCompatibleIds);
        $this->assertNotContains($salesRevenueAccount->id, $shortageCompatibleIds);
    }

    public function test_can_save_load_and_clear_pos_settings_without_affecting_other_settings(): void
    {
        $salesJournal = Journal::query()->where('code', 'SAL')->firstOrFail();
        $purchaseJournal = Journal::query()->where('code', 'PUR')->firstOrFail();
        $receivable = Account::query()->where('code', '1201')->firstOrFail();
        $salesRevenue = Account::query()->where('code', '4101')->firstOrFail();
        $shortageExpense = Account::query()->where('code', '5210')->firstOrFail();

        // Seed existing general accounting settings
        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'accounts_receivable' => $receivable->id,
                    'default_purchase_journal_id' => $purchaseJournal->id,
                ],
            ])
            ->assertOk();

        // Save POS settings
        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'pos_sales_journal_id' => $salesJournal->id,
                    'pos_sales_revenue_account_id' => $salesRevenue->id,
                    'pos_cash_shortage_account_id' => $shortageExpense->id,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.pos_sales_journal_id', $salesJournal->id)
            ->assertJsonPath('data.data.pos_sales_journal_id', $salesJournal->id)
            ->assertJsonPath('data.data.pos_sales_revenue_account_id', $salesRevenue->id)
            ->assertJsonPath('data.data.pos_cash_shortage_account_id', $shortageExpense->id)
            ->assertJsonPath('data.data.accounts_receivable', $receivable->id)
            ->assertJsonPath('data.data.default_purchase_journal_id', $purchaseJournal->id);

        // Reload via GET
        $reload = $this->actingAs($this->user)
            ->getJson('/api/settings/accounting')
            ->assertOk()
            ->assertJsonPath('data.pos_sales_journal_id', $salesJournal->id)
            ->assertJsonPath('data.data.accounts_receivable', $receivable->id);

        $posItems = collect($reload->json('data.pos_items'))->keyBy('key');
        $this->assertSame($salesRevenue->id, $posItems->get('pos_sales_revenue_account_id')['account_id']);
        $this->assertSame($shortageExpense->id, $posItems->get('pos_cash_shortage_account_id')['account_id']);

        // Clear POS settings back to null
        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'pos_sales_journal_id' => null,
                    'pos_sales_revenue_account_id' => null,
                    'pos_cash_shortage_account_id' => null,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.pos_sales_journal_id', null)
            ->assertJsonPath('data.data.pos_sales_journal_id', null)
            ->assertJsonPath('data.data.pos_sales_revenue_account_id', null)
            ->assertJsonPath('data.data.pos_cash_shortage_account_id', null)
            ->assertJsonPath('data.data.accounts_receivable', $receivable->id)
            ->assertJsonPath('data.data.default_purchase_journal_id', $purchaseJournal->id);
    }

    public function test_rejects_invalid_inactive_or_wrong_type_pos_settings(): void
    {
        $incomeType = AccountType::query()->where('code', AccountTypeCode::Income->value)->firstOrFail();
        $otherIncomeType = AccountType::query()->where('code', AccountTypeCode::OtherIncome->value)->firstOrFail();
        $expensesType = AccountType::query()->where('code', AccountTypeCode::Expenses->value)->firstOrFail();
        $costOfRevenueType = AccountType::query()->where('code', AccountTypeCode::CostOfRevenue->value)->firstOrFail();

        $inactiveIncome = Account::query()->create([
            'account_type_id' => $incomeType->id,
            'code' => '4199',
            'name' => 'إيراد معطل',
            'is_active' => false,
        ]);

        $inactiveExpense = Account::query()->create([
            'account_type_id' => $expensesType->id,
            'code' => '5299',
            'name' => 'مصروف معطل',
            'is_active' => false,
        ]);

        $inactiveSalesJournal = Journal::query()->create([
            'code' => 'SAL-OFF',
            'name' => 'دفتر مبيعات معطل',
            'type' => JournalType::Sales,
            'is_active' => false,
        ]);

        $purchaseJournal = Journal::query()->where('code', 'PUR')->firstOrFail();
        $cashJournal = Journal::query()->where('code', 'CSH')->firstOrFail();
        $salesRevenue = Account::query()->where('code', '4101')->firstOrFail();
        $otherIncome = Account::query()->where('account_type_id', $otherIncomeType->id)->firstOrFail();
        $operatingExpense = Account::query()->where('code', '5210')->firstOrFail();
        $cogsAccount = Account::query()->where('account_type_id', $costOfRevenueType->id)->firstOrFail();

        // Non-existent IDs
        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'pos_sales_journal_id' => 999999,
                    'pos_sales_revenue_account_id' => 999999,
                    'pos_cash_shortage_account_id' => 999999,
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'settings.pos_sales_journal_id',
                'settings.pos_sales_revenue_account_id',
                'settings.pos_cash_shortage_account_id',
            ]);

        // Inactive records
        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'pos_sales_journal_id' => $inactiveSalesJournal->id,
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.pos_sales_journal_id']);

        $this->actingAs($this->user)
            ->putJson('/api/settings/accounting', [
                'settings' => [
                    'pos_sales_revenue_account_id' => $inactiveIncome->id,
                    'pos_cash_shortage_account_id' => $inactiveExpense->id,
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'settings.pos_sales_revenue_account_id',
                'settings.pos_cash_shortage_account_id',
            ]);

        // Wrong journal types
        foreach ([$purchaseJournal->id, $cashJournal->id] as $wrongJournalId) {
            $this->actingAs($this->user)
                ->putJson('/api/settings/accounting', [
                    'settings' => ['pos_sales_journal_id' => $wrongJournalId],
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['settings.pos_sales_journal_id']);
        }

        // Wrong account types for revenue (expenses, other_income)
        foreach ([$operatingExpense->id, $otherIncome->id] as $wrongRevenueId) {
            $this->actingAs($this->user)
                ->putJson('/api/settings/accounting', [
                    'settings' => ['pos_sales_revenue_account_id' => $wrongRevenueId],
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['settings.pos_sales_revenue_account_id']);
        }

        // Wrong account types for cash shortage (income, cost_of_revenue)
        foreach ([$salesRevenue->id, $cogsAccount->id] as $wrongShortageId) {
            $this->actingAs($this->user)
                ->putJson('/api/settings/accounting', [
                    'settings' => ['pos_cash_shortage_account_id' => $wrongShortageId],
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['settings.pos_cash_shortage_account_id']);
        }
    }
}
