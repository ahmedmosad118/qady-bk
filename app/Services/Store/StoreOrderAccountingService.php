<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Accounting\JournalType;
use App\Enums\PaymentMethodType;
use App\Models\Account;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\PaymentMethod;
use App\Models\ShippingCompany;
use App\Models\ShippingRemittance;
use App\Models\ShippingRemittanceDeduction;
use App\Models\StoreOrder;
use App\Models\User;
use App\Services\Accounting\AccountingSettingService;
use App\Services\Accounting\JournalEntryContextService;
use App\Services\Accounting\JournalEntryService;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class StoreOrderAccountingService
{
    public function __construct(
        private readonly AccountingSettingService $accountingSettingService,
        private readonly JournalEntryContextService $contextService,
        private readonly JournalEntryService $journalEntryService,
    ) {}

    /**
     * Resolve and validate the receivable account for a shipping company (or default setting).
     */
    public function resolveCompanyReceivableAccountId(?ShippingCompany $company): int
    {
        $accountId = $company?->receivable_account_id
            ?? $this->accountingSettingService->resolveAccountId('shipping_receivables_account_id');

        if ($accountId === null) {
            throw ValidationException::withMessages([
                'shipping_company_id' => [(string) __('store.errors.shipping_receivable_account_missing')],
            ]);
        }

        $account = Account::query()->find($accountId, ['id', 'is_active']);
        if (! $account || ! $account->is_active) {
            throw ValidationException::withMessages([
                'shipping_company_id' => [(string) __('store.errors.shipping_receivable_account_invalid')],
            ]);
        }

        return $account->id;
    }

    /**
     * Post the COD sales & shipping receivable entry once when a COD order is delivered.
     */
    public function postCodDeliveryEntry(StoreOrder $order, ?User $user = null): ?JournalEntry
    {
        if ($order->payment_method !== 'cash') {
            return null;
        }

        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $total = Decimal::fromNumeric($order->total, Decimal::MONEY_SCALE);

        if (Decimal::comp($total, $zero, Decimal::MONEY_SCALE) <= 0) {
            return null;
        }

        $order->loadMissing('shippingCompany');
        $receivableAccountId = $this->resolveCompanyReceivableAccountId($order->shippingCompany);
        $salesRevenueAccountId = $this->requireSettingAccountId(
            'store_sales_revenue_account_id',
            'store.errors.store_sales_revenue_account_missing'
        );
        $shippingRevenueAccountId = $this->requireSettingAccountId(
            'shipping_revenue_account_id',
            'store.errors.shipping_revenue_account_missing'
        );

        $entryDate = ($order->delivered_at ?? Carbon::now())->toDateString();
        $context = $this->resolveStoreSalesContext($entryDate);

        [$netGoods, $shippingFee] = $this->splitGoodsAndShipping($order, $total);

        $lines = [
            [
                'account_id' => $receivableAccountId,
                'debit' => $total,
                'credit' => $zero,
                'label' => "مستحقات طلب متجر {$order->order_number}",
            ],
        ];

        if (Decimal::comp($netGoods, $zero, Decimal::MONEY_SCALE) > 0) {
            $lines[] = [
                'account_id' => $salesRevenueAccountId,
                'debit' => $zero,
                'credit' => $netGoods,
                'label' => "إيراد مبيعات طلب {$order->order_number}",
            ];
        }

        if (Decimal::comp($shippingFee, $zero, Decimal::MONEY_SCALE) > 0) {
            $lines[] = [
                'account_id' => $shippingRevenueAccountId,
                'debit' => $zero,
                'credit' => $shippingFee,
                'label' => "إيراد شحن طلب {$order->order_number}",
            ];
        }

        return $this->journalEntryService->createFromSource(
            data: [
                'journal_id' => $context['journal_id'],
                'fiscal_year_id' => $context['fiscal_year_id'],
                'accounting_period_id' => $context['accounting_period_id'],
                'contact_id' => $order->customer_id,
                'entry_date' => $entryDate,
                'reference' => $order->order_number,
                'description' => "إثبات مبيعات وشحن طلب COD رقم {$order->order_number}",
                'lines' => $lines,
            ],
            source: $order,
            user: $user,
            sourceSubType: 'cod_delivery',
        );
    }

    /**
     * Post a reversing sales/shipping return entry when a delivered COD order is returned.
     */
    public function postCodReturnEntry(StoreOrder $order, ?User $user = null): ?JournalEntry
    {
        if ($order->payment_method !== 'cash') {
            return null;
        }

        $deliveryEntry = JournalEntry::query()
            ->where('source_type', $order->getMorphClass())
            ->where('source_id', $order->id)
            ->where('source_sub_type', 'cod_delivery')
            ->first();

        if ($deliveryEntry === null) {
            return null;
        }

        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $total = Decimal::fromNumeric($order->total, Decimal::MONEY_SCALE);

        if (Decimal::comp($total, $zero, Decimal::MONEY_SCALE) <= 0) {
            return null;
        }

        $order->loadMissing('shippingCompany');
        $receivableAccountId = $this->resolveCompanyReceivableAccountId($order->shippingCompany);
        $salesReturnsAccountId = $this->requireSettingAccountId(
            'store_sales_returns_account_id',
            'store.errors.store_sales_returns_account_missing'
        );
        $shippingRevenueAccountId = $this->requireSettingAccountId(
            'shipping_revenue_account_id',
            'store.errors.shipping_revenue_account_missing'
        );

        $entryDate = ($order->returned_at ?? Carbon::now())->toDateString();
        $context = $this->resolveStoreSalesContext($entryDate);

        [$netGoods, $shippingFee] = $this->splitGoodsAndShipping($order, $total);

        $lines = [];
        if (Decimal::comp($netGoods, $zero, Decimal::MONEY_SCALE) > 0) {
            $lines[] = [
                'account_id' => $salesReturnsAccountId,
                'debit' => $netGoods,
                'credit' => $zero,
                'label' => "مردودات مبيعات طلب {$order->order_number}",
            ];
        }

        if (Decimal::comp($shippingFee, $zero, Decimal::MONEY_SCALE) > 0) {
            $lines[] = [
                'account_id' => $shippingRevenueAccountId,
                'debit' => $shippingFee,
                'credit' => $zero,
                'label' => "عكس إيراد شحن طلب {$order->order_number}",
            ];
        }

        $lines[] = [
            'account_id' => $receivableAccountId,
            'debit' => $zero,
            'credit' => $total,
            'label' => "تخفيض مستحقات شركة الشحن - مرتجع {$order->order_number}",
        ];

        return $this->journalEntryService->createFromSource(
            data: [
                'journal_id' => $context['journal_id'],
                'fiscal_year_id' => $context['fiscal_year_id'],
                'accounting_period_id' => $context['accounting_period_id'],
                'contact_id' => $order->customer_id,
                'entry_date' => $entryDate,
                'reference' => $order->order_number,
                'description' => "عكس مبيعات طلب COD مرتجع رقم {$order->order_number}",
                'lines' => $lines,
            ],
            source: $order,
            user: $user,
            sourceSubType: 'cod_return',
        );
    }

    /**
     * Post the remittance collection & approved deductions entry for a shipping company remittance.
     */
    public function postRemittanceEntry(ShippingRemittance $remittance, ?User $user = null): JournalEntry
    {
        $remittance->loadMissing(['shippingCompany', 'paymentMethod', 'deductions']);

        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $netReceived = Decimal::fromNumeric($remittance->net_received_amount, Decimal::MONEY_SCALE);
        $grossSettled = Decimal::fromNumeric($remittance->gross_settled_amount, Decimal::MONEY_SCALE);

        /** @var PaymentMethod|null $paymentMethod */
        $paymentMethod = $remittance->paymentMethod;
        if (! $paymentMethod || ! $paymentMethod->is_active || ! $paymentMethod->account_id) {
            throw ValidationException::withMessages([
                'payment_method_id' => [(string) __('store.errors.payment_method_invalid_or_inactive')],
            ]);
        }

        $receivableAccountId = $this->resolveCompanyReceivableAccountId($remittance->shippingCompany);
        $entryDate = $remittance->remittance_date->toDateString();
        $context = $this->resolveRemittanceContext($paymentMethod, $entryDate);

        $lines = [];

        if (Decimal::comp($netReceived, $zero, Decimal::MONEY_SCALE) > 0) {
            $lines[] = [
                'account_id' => $paymentMethod->account_id,
                'debit' => $netReceived,
                'credit' => $zero,
                'label' => "تحصيل تحويل شركة شحن {$remittance->remittance_number}",
            ];
        }

        $deductionTotalsByAccount = [];
        foreach ($remittance->deductions as $deduction) {
            /** @var ShippingRemittanceDeduction $deduction */
            if (! $deduction->is_approved) {
                continue;
            }
            $amount = Decimal::fromNumeric($deduction->amount, Decimal::MONEY_SCALE);
            if (Decimal::comp($amount, $zero, Decimal::MONEY_SCALE) <= 0) {
                continue;
            }

            $expenseAccountId = $deduction->expense_account_id
                ?? $this->requireSettingAccountId(
                    'shipping_commission_expense_account_id',
                    'store.errors.shipping_commission_account_missing'
                );

            $deductionTotalsByAccount[$expenseAccountId] = Decimal::add(
                $deductionTotalsByAccount[$expenseAccountId] ?? $zero,
                $amount,
                Decimal::MONEY_SCALE
            );
        }

        foreach ($deductionTotalsByAccount as $accountId => $amount) {
            $lines[] = [
                'account_id' => (int) $accountId,
                'debit' => $amount,
                'credit' => $zero,
                'label' => "عمولات/خصومات تحويل {$remittance->remittance_number}",
            ];
        }

        $lines[] = [
            'account_id' => $receivableAccountId,
            'debit' => $zero,
            'credit' => $grossSettled,
            'label' => "تسوية مستحقات {$remittance->shippingCompany?->name} - {$remittance->remittance_number}",
        ];

        return $this->journalEntryService->createFromSource(
            data: [
                'journal_id' => $context['journal_id'],
                'fiscal_year_id' => $context['fiscal_year_id'],
                'accounting_period_id' => $context['accounting_period_id'],
                'entry_date' => $entryDate,
                'reference' => $remittance->reference_number ?: $remittance->remittance_number,
                'description' => "تحويل شركة شحن رقم {$remittance->remittance_number}",
                'lines' => $lines,
            ],
            source: $remittance,
            user: $user,
            sourceSubType: 'remittance',
        );
    }

    /**
     * Post an immutable reversing journal entry for a reversed shipping remittance.
     */
    public function postRemittanceReversalEntry(ShippingRemittance $remittance, ?User $user = null): JournalEntry
    {
        $original = JournalEntry::query()
            ->with('lines')
            ->where('source_type', $remittance->getMorphClass())
            ->where('source_id', $remittance->id)
            ->where('source_sub_type', 'remittance')
            ->first();

        if ($original === null) {
            throw ValidationException::withMessages([
                'remittance' => [(string) __('store.errors.remittance_original_entry_missing')],
            ]);
        }

        $remittance->loadMissing('paymentMethod');
        $entryDate = Carbon::now()->toDateString();
        $context = $this->resolveRemittanceContext($remittance->paymentMethod, $entryDate);

        $reversedLines = $original->lines
            ->map(static fn (JournalEntryLine $line): array => [
                'account_id' => $line->account_id,
                'debit' => Decimal::fromNumeric($line->credit, Decimal::MONEY_SCALE),
                'credit' => Decimal::fromNumeric($line->debit, Decimal::MONEY_SCALE),
                'label' => "عكس: {$line->label}",
            ])
            ->all();

        return $this->journalEntryService->createFromSource(
            data: [
                'journal_id' => $context['journal_id'],
                'fiscal_year_id' => $context['fiscal_year_id'],
                'accounting_period_id' => $context['accounting_period_id'],
                'entry_date' => $entryDate,
                'reference' => $remittance->remittance_number,
                'description' => "عكس تحويل شركة شحن رقم {$remittance->remittance_number}",
                'lines' => $reversedLines,
            ],
            source: $remittance,
            user: $user,
            sourceSubType: 'remittance_reversal',
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitGoodsAndShipping(StoreOrder $order, string $total): array
    {
        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $subtotal = Decimal::fromNumeric($order->subtotal, Decimal::MONEY_SCALE);
        $discount = Decimal::fromNumeric($order->discount_amount, Decimal::MONEY_SCALE);
        $rawGoods = Decimal::sub($subtotal, $discount, Decimal::MONEY_SCALE);
        $netGoods = Decimal::comp($rawGoods, $zero, Decimal::MONEY_SCALE) > 0 ? $rawGoods : $zero;

        if (Decimal::comp($netGoods, $total, Decimal::MONEY_SCALE) >= 0) {
            return [$total, $zero];
        }

        $shippingFee = Decimal::sub($total, $netGoods, Decimal::MONEY_SCALE);

        return [$netGoods, $shippingFee];
    }

    private function requireSettingAccountId(string $key, string $errorKey): int
    {
        $accountId = $this->accountingSettingService->resolveAccountId($key);
        if ($accountId === null) {
            throw ValidationException::withMessages([
                $key => [(string) __($errorKey)],
            ]);
        }

        return $accountId;
    }

    /**
     * @return array{journal_id: int, fiscal_year_id: int, accounting_period_id: int}
     */
    private function resolveStoreSalesContext(string $entryDate): array
    {
        $journalId = $this->accountingSettingService->resolveStoreSalesJournalId();

        if ($journalId === null) {
            $fallback = Journal::query()
                ->where('type', JournalType::Sales->value)
                ->where('is_active', true)
                ->orderBy('id')
                ->value('id');
            $journalId = $fallback !== null ? (int) $fallback : null;
        }

        if ($journalId === null) {
            throw ValidationException::withMessages([
                'store_sales_journal_id' => [(string) __('store.errors.store_sales_journal_missing')],
            ]);
        }

        return $this->contextService->resolveContext($journalId, JournalType::Sales, $entryDate);
    }

    /**
     * @return array{journal_id: int, fiscal_year_id: int, accounting_period_id: int}
     */
    private function resolveRemittanceContext(?PaymentMethod $paymentMethod, string $entryDate): array
    {
        $configuredId = $this->accountingSettingService->resolveShippingCollectionJournalId();
        if ($configuredId !== null) {
            return $this->contextService->resolveContext($configuredId, JournalType::Miscellaneous, $entryDate);
        }

        $preferredType = match ($paymentMethod?->type) {
            PaymentMethodType::CASH => JournalType::Cash,
            PaymentMethodType::VISA, PaymentMethodType::BANK_TRANSFER => JournalType::Bank,
            default => JournalType::Miscellaneous,
        };

        $journal = Journal::query()
            ->where('type', $preferredType->value)
            ->where('is_active', true)
            ->orderBy('id')
            ->first()
            ?? Journal::query()
                ->where('type', JournalType::Miscellaneous->value)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

        if (! $journal) {
            throw ValidationException::withMessages([
                'shipping_collection_journal_id' => [(string) __('store.errors.shipping_collection_journal_missing')],
            ]);
        }

        return $this->contextService->resolveContext($journal->id, $journal->type, $entryDate);
    }
}
