<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\JournalType;
use App\Enums\Accounting\NormalBalance;
use App\Models\Account;
use App\Models\AccountType;
use App\Models\Journal;
use App\Models\Setting;
use App\Services\Accounting\AccountingSettingRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ShippingAccountingSeeder extends Seeder
{
    /**
     * Seed default shipping accounting accounts and link them into accounting settings idempotently.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $typesByCode = AccountType::query()
                ->get()
                ->keyBy('code');

            $shippingReceivables = $this->findOrCreateAccount(
                typesByCode: $typesByCode,
                code: '1202',
                name: 'مستحقات شركات الشحن',
                typeCode: AccountTypeCode::Receivable->value,
                normalBalance: NormalBalance::Debit->value,
                reconcile: true,
                systemKey: 'shipping_receivables',
            );

            $shippingRevenue = $this->findOrCreateAccount(
                typesByCode: $typesByCode,
                code: '4103',
                name: 'إيرادات الشحن',
                typeCode: AccountTypeCode::Income->value,
                normalBalance: NormalBalance::Credit->value,
                reconcile: false,
                systemKey: 'shipping_revenue',
            );

            $shippingCommissionExpense = $this->findOrCreateAccount(
                typesByCode: $typesByCode,
                code: '5211',
                name: 'عمولات ومصاريف شركات الشحن',
                typeCode: AccountTypeCode::Expenses->value,
                normalBalance: NormalBalance::Debit->value,
                reconcile: false,
                systemKey: 'shipping_commission_expense',
            );

            $salesRevenue = Account::query()->where('system_key', 'sales_revenue')->first()
                ?? Account::query()->where('code', '4101')->first();

            $salesReturns = Account::query()->where('system_key', 'sales_returns')->first()
                ?? Account::query()->where('code', '4102')->first();

            $salesJournal = Journal::query()
                ->where('type', JournalType::Sales->value)
                ->where('is_active', true)
                ->orderByRaw("CASE WHEN code = 'SAL' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->first();

            $collectionJournal = Journal::query()
                ->where('type', JournalType::Miscellaneous->value)
                ->where('is_active', true)
                ->orderByRaw("CASE WHEN code = 'MSC' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->first();

            $setting = Setting::query()
                ->where('type', AccountingSettingRegistry::SETTING_TYPE)
                ->lockForUpdate()
                ->first();

            $data = is_array($setting?->data) ? $setting->data : [];

            $defaults = [
                'shipping_receivables_account_id' => $shippingReceivables->id,
                'store_sales_revenue_account_id' => $salesRevenue?->id,
                'shipping_revenue_account_id' => $shippingRevenue->id,
                'shipping_commission_expense_account_id' => $shippingCommissionExpense->id,
                'store_sales_returns_account_id' => $salesReturns?->id,
                'store_sales_journal_id' => $salesJournal?->id,
                'shipping_collection_journal_id' => $collectionJournal?->id,
            ];

            foreach ($defaults as $key => $value) {
                if (empty($data[$key]) && $value !== null) {
                    $data[$key] = $value;
                }
            }

            if ($setting) {
                $setting->update(['data' => $data]);
            } else {
                Setting::query()->create([
                    'type' => AccountingSettingRegistry::SETTING_TYPE,
                    'data' => $data,
                ]);
            }
        });
    }

    /**
     * @param  Collection<string, AccountType>  $typesByCode
     */
    private function findOrCreateAccount(
        $typesByCode,
        string $code,
        string $name,
        string $typeCode,
        string $normalBalance,
        bool $reconcile,
        string $systemKey,
    ): Account {
        /** @var AccountType|null $accountType */
        $accountType = $typesByCode->get($typeCode);
        if (! $accountType) {
            throw new RuntimeException(
                "AccountType [{$typeCode}] not found for account [{$code}]. Run AccountingSeeder first."
            );
        }

        $existing = Account::query()
            ->where('system_key', $systemKey)
            ->orWhere('code', $code)
            ->first();

        if ($existing) {
            return $existing;
        }

        return Account::query()->create([
            'account_type_id' => $accountType->id,
            'code' => $code,
            'name' => $name,
            'normal_balance_override' => $normalBalance,
            'reconcile' => $reconcile,
            'is_active' => true,
            'is_system' => true,
            'system_key' => $systemKey,
        ]);
    }
}
