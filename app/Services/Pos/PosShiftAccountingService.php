<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\JournalType;
use App\Enums\Accounting\PosShiftJournalEntryType;
use App\Enums\PaymentMethodType;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\PaymentMethod;
use App\Models\PaymentSalesPayment;
use App\Models\PosReturn;
use App\Models\PosReturnItem;
use App\Models\PosSaleItem;
use App\Models\PosShift;
use App\Models\User;
use App\Services\Accounting\AccountingSettingService;
use App\Services\Accounting\JournalEntryContextService;
use App\Services\Accounting\JournalEntryService;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PosShiftAccountingService
{
    public function __construct(
        protected AccountingSettingService $accountingSettingService,
        protected JournalEntryContextService $contextService,
        protected JournalEntryService $journalEntryService,
    ) {}

    /**
     * Post all required accounting entries when closing a POS shift.
     * Must be called inside the shift-closing DB::transaction.
     *
     * @return array<int, JournalEntry>
     */
    public function postShiftClosingEntries(
        PosShift $shift,
        User $user,
        string $difference,
        Carbon $closedAt
    ): array {
        $existingEntries = JournalEntry::query()
            ->where('source_type', $shift->getMorphClass())
            ->where('source_id', $shift->id)
            ->lockForUpdate()
            ->orderBy('id')
            ->get();

        if ($existingEntries->isNotEmpty()) {
            return $existingEntries->all();
        }

        $salesByCategoryAccount = $this->aggregateSalesRevenueByAccountKey($shift->id);
        $collectionByMethodId = $this->aggregateCollectionByMethod($shift->id);
        $returnsByCategoryAccount = $this->aggregateReturnRevenueByAccountKey($shift->id);
        $refundsByMethodId = $this->aggregateRefundsByMethod($shift->id);

        $diffCmp = Decimal::comp($difference, '0.00', Decimal::MONEY_SCALE);
        $hasShortage = $diffCmp < 0;
        $hasOverage = $diffCmp > 0;

        if (
            $salesByCategoryAccount === []
            && $collectionByMethodId === []
            && $returnsByCategoryAccount === []
            && $refundsByMethodId === []
            && $diffCmp === 0
        ) {
            return [];
        }

        $journalId = $this->requireSettingId(
            $this->accountingSettingService->resolvePosSalesJournalId(),
            'pos_sales_journal_id',
            __('pos.errors.pos_sales_journal_missing')
        );

        $context = $this->contextService->resolveContext(
            $journalId,
            JournalType::Sales,
            $closedAt->toDateString()
        );

        $defaultRevenueAccountId = $this->requireSettingId(
            $this->accountingSettingService->resolveAccountId('pos_sales_revenue_account_id'),
            'pos_sales_revenue_account_id',
            __('pos.errors.pos_sales_revenue_account_missing')
        );

        $shortageAccountId = $hasShortage
            ? $this->requireSettingId(
                $this->accountingSettingService->resolveAccountId('pos_cash_shortage_account_id'),
                'pos_cash_shortage_account_id',
                __('pos.errors.pos_cash_shortage_account_missing')
            )
            : null;

        $overageAccountId = $hasOverage
            ? $this->requireSettingId(
                $this->accountingSettingService->resolveAccountId('pos_cash_overage_account_id'),
                'pos_cash_overage_account_id',
                __('pos.errors.pos_cash_overage_account_missing')
            )
            : null;

        $this->validateRequiredSettingAccounts($defaultRevenueAccountId, $shortageAccountId, $overageAccountId);

        $categoryAccountIds = $this->collectDistinctAccountIds($salesByCategoryAccount, $returnsByCategoryAccount);
        $this->validateIncomeAccounts($categoryAccountIds);

        $allMethodIds = array_values(array_unique(array_merge(
            array_keys($collectionByMethodId),
            array_keys($refundsByMethodId)
        )));

        $methodsById = $this->loadAndValidatePaymentMethods($allMethodIds);

        $cashMethod = ($hasShortage || $hasOverage)
            ? $this->resolveShiftCashPaymentMethod($methodsById, $allMethodIds)
            : null;

        $entryDate = $closedAt->toDateString();
        $createdEntries = [];

        if ($salesByCategoryAccount !== []) {
            $createdEntries[] = $this->postSalesRevenueEntry(
                $shift,
                $user,
                $context,
                $entryDate,
                $defaultRevenueAccountId,
                $salesByCategoryAccount
            );
        }

        if ($collectionByMethodId !== []) {
            $createdEntries[] = $this->postSalesCollectionEntry(
                $shift,
                $user,
                $context,
                $entryDate,
                $defaultRevenueAccountId,
                $collectionByMethodId,
                $methodsById
            );
        }

        if ($cashMethod !== null && ($hasShortage || $hasOverage)) {
            $createdEntries[] = $this->postCashAdjustmentEntry(
                $shift,
                $user,
                $context,
                $entryDate,
                $difference,
                $hasShortage,
                $cashMethod,
                $shortageAccountId,
                $overageAccountId
            );
        }

        if ($returnsByCategoryAccount !== []) {
            $createdEntries[] = $this->postReturnRevenueEntry(
                $shift,
                $user,
                $context,
                $entryDate,
                $defaultRevenueAccountId,
                $returnsByCategoryAccount
            );
        }

        if ($refundsByMethodId !== []) {
            $createdEntries[] = $this->postReturnRefundEntry(
                $shift,
                $user,
                $context,
                $entryDate,
                $defaultRevenueAccountId,
                $refundsByMethodId,
                $methodsById
            );
        }

        return $createdEntries;
    }

    /**
     * @return array<int|string, string>
     */
    private function aggregateSalesRevenueByAccountKey(int $shiftId): array
    {
        $rows = PosSaleItem::query()
            ->join('pos_sales', 'pos_sale_items.sale_id', '=', 'pos_sales.id')
            ->leftJoin('products', 'pos_sale_items.product_id', '=', 'products.id')
            ->leftJoin('product_categories', 'products.category_id', '=', 'product_categories.id')
            ->where('pos_sales.shift_id', $shiftId)
            ->select([
                'pos_sale_items.total',
                'pos_sale_items.allocated_invoice_discount',
                'product_categories.income_account_id',
            ])
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $netAmount = Decimal::sub(
                Decimal::fromNumeric($row->total, Decimal::MONEY_SCALE),
                Decimal::fromNumeric($row->allocated_invoice_discount ?? 0, Decimal::MONEY_SCALE),
                Decimal::MONEY_SCALE
            );

            if (! Decimal::isPositive($netAmount, Decimal::MONEY_SCALE)) {
                continue;
            }

            $key = $row->income_account_id !== null ? (int) $row->income_account_id : 'default';
            $totals[$key] = isset($totals[$key])
                ? Decimal::add($totals[$key], $netAmount, Decimal::MONEY_SCALE)
                : $netAmount;
        }

        return $totals;
    }

    /**
     * @return array<int, string>
     */
    private function aggregateCollectionByMethod(int $shiftId): array
    {
        $rows = PaymentSalesPayment::query()
            ->join('pos_sales', 'payment_sales_payment.pos_sale_id', '=', 'pos_sales.id')
            ->where('pos_sales.shift_id', $shiftId)
            ->selectRaw('payment_sales_payment.payment_method_id, COALESCE(SUM(payment_sales_payment.amount), 0) as total_amount')
            ->groupBy('payment_sales_payment.payment_method_id')
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $amount = Decimal::fromNumeric($row->total_amount, Decimal::MONEY_SCALE);
            if (! Decimal::isPositive($amount, Decimal::MONEY_SCALE)) {
                continue;
            }

            $totals[(int) $row->payment_method_id] = $amount;
        }

        return $totals;
    }

    /**
     * @return array<int|string, string>
     */
    private function aggregateReturnRevenueByAccountKey(int $shiftId): array
    {
        $rows = PosReturnItem::query()
            ->join('pos_returns', 'pos_return_items.pos_return_id', '=', 'pos_returns.id')
            ->leftJoin('products', 'pos_return_items.product_id', '=', 'products.id')
            ->leftJoin('product_categories', 'products.category_id', '=', 'product_categories.id')
            ->where('pos_returns.shift_id', $shiftId)
            ->select([
                'pos_return_items.refund_amount',
                'product_categories.income_account_id',
            ])
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $amount = Decimal::fromNumeric($row->refund_amount, Decimal::MONEY_SCALE);
            if (! Decimal::isPositive($amount, Decimal::MONEY_SCALE)) {
                continue;
            }

            $key = $row->income_account_id !== null ? (int) $row->income_account_id : 'default';
            $totals[$key] = isset($totals[$key])
                ? Decimal::add($totals[$key], $amount, Decimal::MONEY_SCALE)
                : $amount;
        }

        return $totals;
    }

    /**
     * @return array<int, string>
     */
    private function aggregateRefundsByMethod(int $shiftId): array
    {
        $rows = PosReturn::query()
            ->where('shift_id', $shiftId)
            ->selectRaw('payment_method_id, COALESCE(SUM(total_returned), 0) as total_amount')
            ->groupBy('payment_method_id')
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            if ($row->payment_method_id === null) {
                throw ValidationException::withMessages([
                    'accounting' => [__('pos.errors.return_payment_method_missing')],
                ]);
            }

            $amount = Decimal::fromNumeric($row->total_amount, Decimal::MONEY_SCALE);
            if (! Decimal::isPositive($amount, Decimal::MONEY_SCALE)) {
                continue;
            }

            $totals[(int) $row->payment_method_id] = $amount;
        }

        return $totals;
    }

    private function requireSettingId(?int $value, string $field, string $message): int
    {
        if ($value === null || $value <= 0) {
            throw ValidationException::withMessages([
                $field => [$message],
            ]);
        }

        return $value;
    }

    private function validateRequiredSettingAccounts(
        int $defaultRevenueAccountId,
        ?int $shortageAccountId,
        ?int $overageAccountId
    ): void {
        $ids = array_values(array_filter([$defaultRevenueAccountId, $shortageAccountId, $overageAccountId]));
        $accounts = Account::query()
            ->with('accountType:id,code')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $this->assertAccountValid(
            $accounts->get($defaultRevenueAccountId),
            AccountTypeCode::Income,
            'pos_sales_revenue_account_id',
            __('pos.errors.pos_sales_revenue_account_invalid')
        );

        if ($shortageAccountId !== null) {
            $this->assertAccountValid(
                $accounts->get($shortageAccountId),
                AccountTypeCode::Expenses,
                'pos_cash_shortage_account_id',
                __('pos.errors.pos_cash_shortage_account_invalid')
            );
        }

        if ($overageAccountId !== null) {
            $this->assertAccountValid(
                $accounts->get($overageAccountId),
                AccountTypeCode::OtherIncome,
                'pos_cash_overage_account_id',
                __('pos.errors.pos_cash_overage_account_invalid')
            );
        }
    }

    private function assertAccountValid(
        ?Account $account,
        AccountTypeCode $expectedType,
        string $field,
        string $message
    ): void {
        if (! $account || ! $account->is_active || $account->accountType?->code !== $expectedType->value) {
            throw ValidationException::withMessages([
                $field => [$message],
            ]);
        }
    }

    /**
     * @param  array<int|string, string>  $sales
     * @param  array<int|string, string>  $returns
     * @return array<int, int>
     */
    private function collectDistinctAccountIds(array $sales, array $returns): array
    {
        $ids = [];
        foreach (array_merge(array_keys($sales), array_keys($returns)) as $key) {
            if (is_int($key) && $key > 0) {
                $ids[] = $key;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<int, int>  $accountIds
     */
    private function validateIncomeAccounts(array $accountIds): void
    {
        if ($accountIds === []) {
            return;
        }

        $accounts = Account::query()
            ->with('accountType:id,code')
            ->whereIn('id', $accountIds)
            ->get()
            ->keyBy('id');

        foreach ($accountIds as $accountId) {
            /** @var Account|null $account */
            $account = $accounts->get($accountId);
            if (! $account || ! $account->is_active || $account->accountType?->code !== AccountTypeCode::Income->value) {
                throw ValidationException::withMessages([
                    'accounting' => [__('pos.errors.category_income_account_invalid')],
                ]);
            }
        }
    }

    /**
     * @param  array<int, int>  $methodIds
     * @return Collection<int, PaymentMethod>
     */
    private function loadAndValidatePaymentMethods(array $methodIds): Collection
    {
        if ($methodIds === []) {
            return new Collection;
        }

        $methods = PaymentMethod::query()
            ->with('account:id,code,name,is_active')
            ->whereIn('id', $methodIds)
            ->get()
            ->keyBy('id');

        foreach ($methodIds as $methodId) {
            /** @var PaymentMethod|null $method */
            $method = $methods->get($methodId);
            if (! $method || ! $method->is_active || ! $method->account || ! $method->account->is_active) {
                throw ValidationException::withMessages([
                    'payment_method_id' => [__('pos.errors.payment_method_account_invalid', [
                        'name' => $method?->name ?? (string) $methodId,
                    ])],
                ]);
            }
        }

        return $methods;
    }

    /**
     * @param  Collection<int, PaymentMethod>  $methodsById
     * @param  array<int, int>  $shiftMethodIds
     */
    private function resolveShiftCashPaymentMethod(Collection $methodsById, array $shiftMethodIds): PaymentMethod
    {
        $shiftCashMethods = $methodsById
            ->filter(static fn (PaymentMethod $m): bool => $m->isCash())
            ->values();

        if ($shiftCashMethods->count() > 1) {
            throw ValidationException::withMessages([
                'shift' => [__('pos.errors.multiple_cash_methods_in_shift')],
            ]);
        }

        if ($shiftCashMethods->count() === 1) {
            /** @var PaymentMethod $method */
            $method = $shiftCashMethods->first();

            return $method;
        }

        // Shift had no cash sales/returns (e.g., only opening balance or cash_in/cash_out)
        $activeCashMethods = PaymentMethod::query()
            ->where('type', PaymentMethodType::CASH->value)
            ->where('is_active', true)
            ->with('account:id,code,name,is_active')
            ->get();

        if ($activeCashMethods->count() !== 1) {
            throw ValidationException::withMessages([
                'shift' => [__('pos.errors.cash_payment_method_ambiguous')],
            ]);
        }

        /** @var PaymentMethod $cashMethod */
        $cashMethod = $activeCashMethods->first();
        if (! $cashMethod->account || ! $cashMethod->account->is_active) {
            throw ValidationException::withMessages([
                'payment_method_id' => [__('pos.errors.payment_method_account_invalid', [
                    'name' => $cashMethod->name,
                ])],
            ]);
        }

        return $cashMethod;
    }

    /**
     * @param  array{journal_id: int, fiscal_year_id: int, accounting_period_id: int}  $context
     * @param  array<int|string, string>  $byAccountKey
     */
    private function postSalesRevenueEntry(
        PosShift $shift,
        User $user,
        array $context,
        string $entryDate,
        int $defaultRevenueAccountId,
        array $byAccountKey
    ): JournalEntry {
        $groupedCredits = $this->resolveGroupedByAccountId($byAccountKey, $defaultRevenueAccountId);
        $total = $this->sumAmounts($groupedCredits);

        $lines = [[
            'account_id' => $defaultRevenueAccountId,
            'debit' => $total,
            'credit' => '0.00',
            'description' => __('pos.accounting.lines.sales_revenue_clearing', ['number' => $shift->shift_number]),
        ]];

        foreach ($groupedCredits as $accountId => $amount) {
            $lines[] = [
                'account_id' => $accountId,
                'debit' => '0.00',
                'credit' => $amount,
                'description' => __('pos.accounting.lines.sales_revenue_category', ['number' => $shift->shift_number]),
            ];
        }

        return $this->createShiftEntry(
            $shift,
            $user,
            $context,
            $entryDate,
            PosShiftJournalEntryType::SalesRevenue,
            __('pos.accounting.descriptions.sales_revenue', ['number' => $shift->shift_number]),
            $lines
        );
    }

    /**
     * @param  array{journal_id: int, fiscal_year_id: int, accounting_period_id: int}  $context
     * @param  array<int, string>  $collectionByMethodId
     * @param  Collection<int, PaymentMethod>  $methodsById
     */
    private function postSalesCollectionEntry(
        PosShift $shift,
        User $user,
        array $context,
        string $entryDate,
        int $defaultRevenueAccountId,
        array $collectionByMethodId,
        Collection $methodsById
    ): JournalEntry {
        $groupedByAccount = [];
        foreach ($collectionByMethodId as $methodId => $amount) {
            /** @var PaymentMethod $method */
            $method = $methodsById->get($methodId);
            $accountId = (int) $method->account_id;
            $groupedByAccount[$accountId] = isset($groupedByAccount[$accountId])
                ? Decimal::add($groupedByAccount[$accountId], $amount, Decimal::MONEY_SCALE)
                : $amount;
        }

        $total = $this->sumAmounts($groupedByAccount);
        $lines = [];
        foreach ($groupedByAccount as $accountId => $amount) {
            $lines[] = [
                'account_id' => $accountId,
                'debit' => $amount,
                'credit' => '0.00',
                'description' => __('pos.accounting.lines.sales_collection_method', ['number' => $shift->shift_number]),
            ];
        }

        $lines[] = [
            'account_id' => $defaultRevenueAccountId,
            'debit' => '0.00',
            'credit' => $total,
            'description' => __('pos.accounting.lines.sales_collection_clearing', ['number' => $shift->shift_number]),
        ];

        return $this->createShiftEntry(
            $shift,
            $user,
            $context,
            $entryDate,
            PosShiftJournalEntryType::SalesCollection,
            __('pos.accounting.descriptions.sales_collection', ['number' => $shift->shift_number]),
            $lines
        );
    }

    /**
     * @param  array{journal_id: int, fiscal_year_id: int, accounting_period_id: int}  $context
     */
    private function postCashAdjustmentEntry(
        PosShift $shift,
        User $user,
        array $context,
        string $entryDate,
        string $difference,
        bool $hasShortage,
        PaymentMethod $cashMethod,
        ?int $shortageAccountId,
        ?int $overageAccountId
    ): JournalEntry {
        $absDiff = $hasShortage
            ? Decimal::sub('0.00', Decimal::fromNumeric($difference, Decimal::MONEY_SCALE), Decimal::MONEY_SCALE)
            : Decimal::fromNumeric($difference, Decimal::MONEY_SCALE);

        $cashAccountId = (int) $cashMethod->account_id;

        if ($hasShortage) {
            $lines = [
                [
                    'account_id' => (int) $shortageAccountId,
                    'debit' => $absDiff,
                    'credit' => '0.00',
                    'description' => __('pos.accounting.lines.cash_shortage', ['number' => $shift->shift_number]),
                ],
                [
                    'account_id' => $cashAccountId,
                    'debit' => '0.00',
                    'credit' => $absDiff,
                    'description' => __('pos.accounting.lines.cash_shortage_drawer', ['number' => $shift->shift_number]),
                ],
            ];
            $desc = __('pos.accounting.descriptions.cash_shortage', ['number' => $shift->shift_number]);
        } else {
            $lines = [
                [
                    'account_id' => $cashAccountId,
                    'debit' => $absDiff,
                    'credit' => '0.00',
                    'description' => __('pos.accounting.lines.cash_overage_drawer', ['number' => $shift->shift_number]),
                ],
                [
                    'account_id' => (int) $overageAccountId,
                    'debit' => '0.00',
                    'credit' => $absDiff,
                    'description' => __('pos.accounting.lines.cash_overage', ['number' => $shift->shift_number]),
                ],
            ];
            $desc = __('pos.accounting.descriptions.cash_overage', ['number' => $shift->shift_number]);
        }

        return $this->createShiftEntry(
            $shift,
            $user,
            $context,
            $entryDate,
            PosShiftJournalEntryType::CashAdjustment,
            $desc,
            $lines
        );
    }

    /**
     * @param  array{journal_id: int, fiscal_year_id: int, accounting_period_id: int}  $context
     * @param  array<int|string, string>  $byAccountKey
     */
    private function postReturnRevenueEntry(
        PosShift $shift,
        User $user,
        array $context,
        string $entryDate,
        int $defaultRevenueAccountId,
        array $byAccountKey
    ): JournalEntry {
        $groupedDebits = $this->resolveGroupedByAccountId($byAccountKey, $defaultRevenueAccountId);
        $total = $this->sumAmounts($groupedDebits);

        $lines = [];
        foreach ($groupedDebits as $accountId => $amount) {
            $lines[] = [
                'account_id' => $accountId,
                'debit' => $amount,
                'credit' => '0.00',
                'description' => __('pos.accounting.lines.return_revenue_category', ['number' => $shift->shift_number]),
            ];
        }

        $lines[] = [
            'account_id' => $defaultRevenueAccountId,
            'debit' => '0.00',
            'credit' => $total,
            'description' => __('pos.accounting.lines.return_revenue_clearing', ['number' => $shift->shift_number]),
        ];

        return $this->createShiftEntry(
            $shift,
            $user,
            $context,
            $entryDate,
            PosShiftJournalEntryType::ReturnRevenue,
            __('pos.accounting.descriptions.return_revenue', ['number' => $shift->shift_number]),
            $lines
        );
    }

    /**
     * @param  array{journal_id: int, fiscal_year_id: int, accounting_period_id: int}  $context
     * @param  array<int, string>  $refundsByMethodId
     * @param  Collection<int, PaymentMethod>  $methodsById
     */
    private function postReturnRefundEntry(
        PosShift $shift,
        User $user,
        array $context,
        string $entryDate,
        int $defaultRevenueAccountId,
        array $refundsByMethodId,
        Collection $methodsById
    ): JournalEntry {
        $groupedByAccount = [];
        foreach ($refundsByMethodId as $methodId => $amount) {
            /** @var PaymentMethod $method */
            $method = $methodsById->get($methodId);
            $accountId = (int) $method->account_id;
            $groupedByAccount[$accountId] = isset($groupedByAccount[$accountId])
                ? Decimal::add($groupedByAccount[$accountId], $amount, Decimal::MONEY_SCALE)
                : $amount;
        }

        $total = $this->sumAmounts($groupedByAccount);
        $lines = [[
            'account_id' => $defaultRevenueAccountId,
            'debit' => $total,
            'credit' => '0.00',
            'description' => __('pos.accounting.lines.return_refund_clearing', ['number' => $shift->shift_number]),
        ]];

        foreach ($groupedByAccount as $accountId => $amount) {
            $lines[] = [
                'account_id' => $accountId,
                'debit' => '0.00',
                'credit' => $amount,
                'description' => __('pos.accounting.lines.return_refund_method', ['number' => $shift->shift_number]),
            ];
        }

        return $this->createShiftEntry(
            $shift,
            $user,
            $context,
            $entryDate,
            PosShiftJournalEntryType::ReturnRefund,
            __('pos.accounting.descriptions.return_refund', ['number' => $shift->shift_number]),
            $lines
        );
    }

    /**
     * @param  array{journal_id: int, fiscal_year_id: int, accounting_period_id: int}  $context
     * @param  array<int, array{account_id: int, debit: string, credit: string, description: string}>  $lines
     */
    private function createShiftEntry(
        PosShift $shift,
        User $user,
        array $context,
        string $entryDate,
        PosShiftJournalEntryType $entryType,
        string $description,
        array $lines
    ): JournalEntry {
        return $this->journalEntryService->createFromSource(
            data: [
                'journal_id' => $context['journal_id'],
                'fiscal_year_id' => $context['fiscal_year_id'],
                'accounting_period_id' => $context['accounting_period_id'],
                'entry_date' => $entryDate,
                'reference' => $shift->shift_number,
                'description' => $description,
                'lines' => $lines,
            ],
            source: $shift,
            user: $user,
            sourceSubType: $entryType->value,
        );
    }

    /**
     * @param  array<int|string, string>  $byAccountKey
     * @return array<int, string>
     */
    private function resolveGroupedByAccountId(array $byAccountKey, int $defaultAccountId): array
    {
        $grouped = [];
        foreach ($byAccountKey as $key => $amount) {
            $accountId = $key === 'default' ? $defaultAccountId : (int) $key;
            $grouped[$accountId] = isset($grouped[$accountId])
                ? Decimal::add($grouped[$accountId], $amount, Decimal::MONEY_SCALE)
                : $amount;
        }

        ksort($grouped);

        return $grouped;
    }

    /**
     * @param  array<int, string>  $amounts
     */
    private function sumAmounts(array $amounts): string
    {
        $total = '0.00';
        foreach ($amounts as $amount) {
            $total = Decimal::add($total, $amount, Decimal::MONEY_SCALE);
        }

        return $total;
    }
}
