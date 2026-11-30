<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\JournalEntryStatus;
use App\Enums\ExpenseStatus;
use App\Enums\InventoryDocumentStatus;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\PaymentType;
use App\Enums\PurchaseInvoiceStatus;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\InventoryDocument;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PosReturn;
use App\Models\PosSale;
use App\Models\PurchaseInvoice;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardFinancialService
{
    /**
     * Build financial overview from posted accounting entries, purchases, expenses, and payments.
     *
     * @param  array{from: Carbon, to: Carbon, prev_from: Carbon, prev_to: Carbon}  $range
     * @return array<string, mixed>
     */
    public function getFinancialOverview(array $range): array
    {
        $cashBank = $this->getCashAndBankBalances();
        $arAp = $this->getReceivableAndPayableBalances();
        $purchases = $this->getPurchasesSummary($range['from'], $range['to'], $range['prev_from'], $range['prev_to']);
        $supplierPayables = $this->getOutstandingSupplierInvoicesSummary();
        $expenses = $this->getExpensesSummary($range['from'], $range['to'], $range['prev_from'], $range['prev_to']);
        $cashFlow = $this->getCashFlowSummary($range['from'], $range['to']);
        $pending = $this->getPendingAndIntegrityCounts();

        return [
            'cash_and_bank' => $cashBank,
            'accounts_receivable' => $arAp['receivable'],
            'accounts_payable' => $arAp['payable'],
            'purchases' => $purchases,
            'supplier_payables' => $supplierPayables,
            'expenses' => $expenses,
            'cash_flow' => $cashFlow,
            'pending_documents' => $pending,
            'net_profit' => [
                'available' => false,
                'value' => null,
                'reason' => 'pos_sales_not_posted_to_gl',
            ],
        ];
    }

    /**
     * @return array{total: string, accounts: array<int, array<string, mixed>>}
     */
    private function getCashAndBankBalances(): array
    {
        $rows = Account::query()
            ->join('account_types', 'account_types.id', '=', 'accounts.account_type_id')
            ->leftJoin('journal_entry_lines', 'journal_entry_lines.account_id', '=', 'accounts.id')
            ->leftJoin('journal_entries', function ($join): void {
                $join->on('journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                    ->where('journal_entries.status', '=', JournalEntryStatus::Posted->value);
            })
            ->where('account_types.code', AccountTypeCode::BankCash->value)
            ->where('accounts.is_active', true)
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name')
            ->orderBy('accounts.code')
            ->selectRaw(
                'accounts.id, accounts.code, accounts.name, '.
                'COALESCE(SUM(CASE WHEN journal_entries.id IS NOT NULL THEN journal_entry_lines.debit - journal_entry_lines.credit ELSE 0 END), 0) as balance'
            )
            ->get();

        $total = '0.00';
        $accounts = [];
        foreach ($rows as $row) {
            $bal = Decimal::fromNumeric($row->balance ?? 0, Decimal::MONEY_SCALE);
            $total = Decimal::add($total, $bal, Decimal::MONEY_SCALE);
            $accounts[] = [
                'id' => (int) $row->id,
                'code' => $row->code,
                'name' => $row->name,
                'balance' => $bal,
            ];
        }

        return [
            'total' => $total,
            'accounts' => $accounts,
        ];
    }

    /**
     * @return array{receivable: string, payable: string}
     */
    private function getReceivableAndPayableBalances(): array
    {
        $rows = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_entry_lines.account_id')
            ->join('account_types', 'account_types.id', '=', 'accounts.account_type_id')
            ->where('journal_entries.status', JournalEntryStatus::Posted->value)
            ->whereIn('account_types.code', [
                AccountTypeCode::Receivable->value,
                AccountTypeCode::Payable->value,
            ])
            ->groupBy('account_types.code')
            ->selectRaw(
                'account_types.code as type_code, '.
                'COALESCE(SUM(journal_entry_lines.debit), 0) as total_debit, '.
                'COALESCE(SUM(journal_entry_lines.credit), 0) as total_credit'
            )
            ->get()
            ->keyBy('type_code');

        $arRow = $rows->get(AccountTypeCode::Receivable->value);
        $apRow = $rows->get(AccountTypeCode::Payable->value);

        $receivable = $arRow
            ? Decimal::sub(
                Decimal::fromNumeric($arRow->total_debit, Decimal::MONEY_SCALE),
                Decimal::fromNumeric($arRow->total_credit, Decimal::MONEY_SCALE),
                Decimal::MONEY_SCALE
            )
            : '0.00';

        $payable = $apRow
            ? Decimal::sub(
                Decimal::fromNumeric($apRow->total_credit, Decimal::MONEY_SCALE),
                Decimal::fromNumeric($apRow->total_debit, Decimal::MONEY_SCALE),
                Decimal::MONEY_SCALE
            )
            : '0.00';

        return [
            'receivable' => $receivable,
            'payable' => $payable,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getPurchasesSummary(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $current = PurchaseInvoice::query()
            ->where('status', PurchaseInvoiceStatus::POSTED->value)
            ->whereBetween('invoice_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('COUNT(id) as invoice_count, COALESCE(SUM(total), 0) as total_amount')
            ->toBase()
            ->first();

        $previous = PurchaseInvoice::query()
            ->where('status', PurchaseInvoiceStatus::POSTED->value)
            ->whereBetween('invoice_date', [$prevFrom->toDateString(), $prevTo->toDateString()])
            ->selectRaw('COALESCE(SUM(total), 0) as total_amount')
            ->value('total_amount');

        return [
            'posted_total' => Decimal::fromNumeric($current->total_amount ?? 0, Decimal::MONEY_SCALE),
            'posted_count' => (int) ($current->invoice_count ?? 0),
            'prev_posted_total' => Decimal::fromNumeric($previous ?? 0, Decimal::MONEY_SCALE),
        ];
    }

    /**
     * Compute outstanding balances across all posted purchase invoices (matches SupplierPaymentService rules).
     *
     * @return array{outstanding_total: string, unpaid_count: int, overdue_count: int, overdue_total: string}
     */
    private function getOutstandingSupplierInvoicesSummary(): array
    {
        $morphType = (new PurchaseInvoice)->getMorphClass();

        $allocationsSub = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.allocatable_type', $morphType)
            ->whereIn('payments.status', [PaymentStatus::DRAFT->value, PaymentStatus::POSTED->value])
            ->groupBy('payment_allocations.allocatable_id')
            ->selectRaw('payment_allocations.allocatable_id, COALESCE(SUM(payment_allocations.allocated_amount), 0) as allocated_total');

        $today = Carbon::today()->toDateString();

        $summary = PurchaseInvoice::query()
            ->leftJoinSub($allocationsSub, 'pa', 'pa.allocatable_id', '=', 'purchase_invoices.id')
            ->where('purchase_invoices.status', PurchaseInvoiceStatus::POSTED->value)
            ->whereRaw('(purchase_invoices.total - COALESCE(pa.allocated_total, 0)) > 0.009')
            ->selectRaw(
                'COUNT(purchase_invoices.id) as unpaid_count, '.
                'COALESCE(SUM(purchase_invoices.total - COALESCE(pa.allocated_total, 0)), 0) as outstanding_total, '.
                'COALESCE(SUM(CASE WHEN purchase_invoices.due_date IS NOT NULL AND purchase_invoices.due_date < ? THEN 1 ELSE 0 END), 0) as overdue_count, '.
                'COALESCE(SUM(CASE WHEN purchase_invoices.due_date IS NOT NULL AND purchase_invoices.due_date < ? THEN (purchase_invoices.total - COALESCE(pa.allocated_total, 0)) ELSE 0 END), 0) as overdue_total',
                [$today, $today]
            )
            ->toBase()
            ->first();

        return [
            'outstanding_total' => Decimal::fromNumeric($summary->outstanding_total ?? 0, Decimal::MONEY_SCALE),
            'unpaid_count' => (int) ($summary->unpaid_count ?? 0),
            'overdue_count' => (int) ($summary->overdue_count ?? 0),
            'overdue_total' => Decimal::fromNumeric($summary->overdue_total ?? 0, Decimal::MONEY_SCALE),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getExpensesSummary(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $current = Expense::query()
            ->where('status', ExpenseStatus::POSTED->value)
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('COUNT(id) as expense_count, COALESCE(SUM(total), 0) as total_amount')
            ->toBase()
            ->first();

        $previous = Expense::query()
            ->where('status', ExpenseStatus::POSTED->value)
            ->whereBetween('expense_date', [$prevFrom->toDateString(), $prevTo->toDateString()])
            ->selectRaw('COALESCE(SUM(total), 0) as total_amount')
            ->value('total_amount');

        $distribution = ExpenseItem::query()
            ->join('expenses', 'expenses.id', '=', 'expense_items.expense_id')
            ->leftJoin('expense_categories', 'expense_categories.id', '=', 'expense_items.expense_category_id')
            ->where('expenses.status', ExpenseStatus::POSTED->value)
            ->whereBetween('expenses.expense_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('expense_items.expense_category_id', 'expense_categories.name')
            ->orderByDesc(DB::raw('COALESCE(SUM(expense_items.amount), 0)'))
            ->limit(6)
            ->selectRaw(
                'expense_items.expense_category_id as category_id, '.
                'expense_categories.name as category_name, '.
                'COALESCE(SUM(expense_items.amount), 0) as total_amount'
            )
            ->get()
            ->map(static fn ($row): array => [
                'category_id' => $row->category_id ? (int) $row->category_id : null,
                'category_name' => $row->category_name,
                'amount' => Decimal::fromNumeric($row->total_amount ?? 0, Decimal::MONEY_SCALE),
            ])
            ->all();

        return [
            'posted_total' => Decimal::fromNumeric($current->total_amount ?? 0, Decimal::MONEY_SCALE),
            'posted_count' => (int) ($current->expense_count ?? 0),
            'prev_posted_total' => Decimal::fromNumeric($previous ?? 0, Decimal::MONEY_SCALE),
            'distribution' => $distribution,
        ];
    }

    /**
     * Summarize period cash inflows and outflows from posted Payments + POS net collections.
     *
     * @return array<string, string>
     */
    private function getCashFlowSummary(Carbon $from, Carbon $to): array
    {
        $paymentRows = Payment::query()
            ->where('status', PaymentStatus::POSTED->value)
            ->whereBetween('payment_date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('payment_type', [PaymentType::RECEIVE->value, PaymentType::SEND->value])
            ->groupBy('payment_type')
            ->selectRaw('payment_type, COALESCE(SUM(amount), 0) as total_amount')
            ->get()
            ->keyBy(fn (Payment $p): string => $p->payment_type instanceof PaymentType ? $p->payment_type->value : (string) $p->payment_type);

        $posGross = Decimal::fromNumeric(
            PosSale::query()->whereBetween('sold_at', [$from, $to])->sum('grand_total') ?? 0,
            Decimal::MONEY_SCALE
        );
        $posReturns = Decimal::fromNumeric(
            PosReturn::query()->whereBetween('returned_at', [$from, $to])->sum('total_returned') ?? 0,
            Decimal::MONEY_SCALE
        );
        $posNet = Decimal::sub($posGross, $posReturns, Decimal::MONEY_SCALE);

        $paymentInflows = Decimal::fromNumeric($paymentRows->get(PaymentType::RECEIVE->value)->total_amount ?? 0, Decimal::MONEY_SCALE);
        $paymentOutflows = Decimal::fromNumeric($paymentRows->get(PaymentType::SEND->value)->total_amount ?? 0, Decimal::MONEY_SCALE);

        $totalInflows = Decimal::add($paymentInflows, $posNet, Decimal::MONEY_SCALE);
        $netCashFlow = Decimal::sub($totalInflows, $paymentOutflows, Decimal::MONEY_SCALE);

        return [
            'pos_net_collections' => $posNet,
            'payment_inflows' => $paymentInflows,
            'payment_outflows' => $paymentOutflows,
            'total_inflows' => $totalInflows,
            'total_outflows' => $paymentOutflows,
            'net_cash_flow' => $netCashFlow,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function getPendingAndIntegrityCounts(): array
    {
        $unbalancedSub = DB::table('journal_entries')
            ->join('journal_entry_lines', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
            ->select('journal_entries.id')
            ->groupBy('journal_entries.id')
            ->havingRaw('ABS(COALESCE(SUM(journal_entry_lines.debit), 0) - COALESCE(SUM(journal_entry_lines.credit), 0)) > 0.01');

        $unbalancedCount = DB::query()->fromSub($unbalancedSub, 'unbalanced_entries')->count();

        return [
            'draft_journal_entries' => JournalEntry::query()->where('status', JournalEntryStatus::Draft->value)->count(),
            'draft_purchase_invoices' => PurchaseInvoice::query()->draft()->count(),
            'draft_expenses' => Expense::query()->where('status', ExpenseStatus::DRAFT->value)->count(),
            'draft_payments' => Payment::query()->where('status', PaymentStatus::DRAFT->value)->count(),
            'pending_inventory_documents' => InventoryDocument::query()
                ->whereIn('status', [
                    InventoryDocumentStatus::DRAFT->value,
                    InventoryDocumentStatus::PENDING_APPROVAL->value,
                    InventoryDocumentStatus::APPROVED->value,
                ])
                ->count(),
            'unbalanced_journal_entries' => $unbalancedCount,
        ];
    }
}
