<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\ExpenseStatus;
use App\Enums\Payment\PaymentStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PurchaseInvoice;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

class PaymentAllocationService
{
    public function __construct(
        protected PaymentContextResolver $contextResolver,
    ) {}

    /**
     * @param  array<int, mixed>  $rawAllocations
     */
    public function isExpenseOnlyPayload(array $rawAllocations): bool
    {
        if ($rawAllocations === []) {
            return false;
        }

        $hasExpense = false;
        foreach ($rawAllocations as $row) {
            if (! is_array($row)) {
                return false;
            }
            if (! empty($row['purchase_invoice_id'])) {
                return false;
            }
            if (! empty($row['expense_id'])) {
                $hasExpense = true;
            }
        }

        return $hasExpense;
    }

    /**
     * Validate allocation rows, lock target Purchase Invoices / Expenses in ascending ID order, and verify balances.
     *
     * @param  array<int, mixed>  $rawAllocations
     * @return list<array{allocatable_type: string, allocatable_id: int, allocated_amount: string}>
     */
    public function validateAndPrepare(
        array $rawAllocations,
        ?int $supplierId,
        string $paymentAmount,
        ?int $ignorePaymentId = null,
    ): array {
        if ($rawAllocations === []) {
            return [];
        }

        $invoiceIds = [];
        $expenseIds = [];
        $invoiceRows = [];
        $expenseRows = [];

        foreach (array_values($rawAllocations) as $index => $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages([
                    "allocations.{$index}" => [(string) __('payments.errors.allocation_target_conflict')],
                ]);
            }

            $invoiceId = (int) ($row['purchase_invoice_id'] ?? 0);
            $expenseId = (int) ($row['expense_id'] ?? 0);

            if (($invoiceId > 0 && $expenseId > 0) || ($invoiceId <= 0 && $expenseId <= 0)) {
                throw ValidationException::withMessages([
                    "allocations.{$index}" => [(string) __('payments.errors.allocation_target_conflict')],
                ]);
            }

            $allocatedAmount = $this->contextResolver->parsePositiveAmount(
                $row['allocated_amount'] ?? 0,
                "allocations.{$index}.allocated_amount",
                'payments.errors.allocated_amount_must_be_positive',
            );

            if ($invoiceId > 0) {
                if (in_array($invoiceId, $invoiceIds, true)) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.purchase_invoice_id" => [(string) __('payments.errors.duplicate_invoice_allocation')],
                    ]);
                }

                $invoiceIds[] = $invoiceId;
                $invoiceRows[] = [
                    'index' => $index,
                    'invoice_id' => $invoiceId,
                    'allocated_amount' => $allocatedAmount,
                ];
            } else {
                if (in_array($expenseId, $expenseIds, true)) {
                    throw ValidationException::withMessages([
                        "allocations.{$index}.expense_id" => [(string) __('payments.errors.duplicate_expense_allocation')],
                    ]);
                }

                $expenseIds[] = $expenseId;
                $expenseRows[] = [
                    'index' => $index,
                    'expense_id' => $expenseId,
                    'allocated_amount' => $allocatedAmount,
                ];
            }
        }

        $allocationsTotal = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $prepared = [];

        if ($invoiceRows !== []) {
            $prepared = array_merge(
                $prepared,
                $this->prepareInvoiceAllocations($invoiceIds, $invoiceRows, $supplierId, $ignorePaymentId, $allocationsTotal),
            );
        }

        if ($expenseRows !== []) {
            $prepared = array_merge(
                $prepared,
                $this->prepareExpenseAllocations($expenseIds, $expenseRows, $supplierId, $ignorePaymentId, $allocationsTotal),
            );
        }

        if (Decimal::comp($allocationsTotal, $paymentAmount, Decimal::MONEY_SCALE) !== 0) {
            throw ValidationException::withMessages([
                'allocations' => [(string) __('payments.errors.allocations_total_mismatch')],
            ]);
        }

        return $prepared;
    }

    /**
     * @param  list<array{allocatable_type: string, allocatable_id: int, allocated_amount: string}>  $allocations
     */
    public function insertAllocations(Payment $payment, array $allocations): void
    {
        if ($allocations === []) {
            return;
        }

        $now = now();
        $rows = array_map(static fn (array $row): array => [
            'payment_id' => $payment->id,
            'allocatable_type' => $row['allocatable_type'],
            'allocatable_id' => $row['allocatable_id'],
            'allocated_amount' => $row['allocated_amount'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $allocations);

        PaymentAllocation::query()->insert($rows);
    }

    /**
     * @param  list<int>  $invoiceIds
     * @param  list<array{index: int, invoice_id: int, allocated_amount: string}>  $invoiceRows
     * @return list<array{allocatable_type: string, allocatable_id: int, allocated_amount: string}>
     */
    private function prepareInvoiceAllocations(
        array $invoiceIds,
        array $invoiceRows,
        ?int $supplierId,
        ?int $ignorePaymentId,
        string &$allocationsTotal,
    ): array {
        $sortedIds = $invoiceIds;
        sort($sortedIds, SORT_NUMERIC);

        $invoices = PurchaseInvoice::query()
            ->whereIn('id', $sortedIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $invoiceMorph = (new PurchaseInvoice)->getMorphClass();
        $paidByInvoice = $this->sumLockedAllocations($invoiceMorph, $sortedIds, $ignorePaymentId);
        $prepared = [];

        foreach ($invoiceRows as $row) {
            $idx = $row['index'];
            $invoiceId = $row['invoice_id'];
            /** @var PurchaseInvoice|null $invoice */
            $invoice = $invoices->get($invoiceId);

            if (! $invoice) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.purchase_invoice_id" => [(string) __('payments.errors.invoice_not_found')],
                ]);
            }

            if ($invoice->status !== PurchaseInvoiceStatus::POSTED) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.purchase_invoice_id" => [(string) __('payments.errors.invoice_not_posted')],
                ]);
            }

            if ($supplierId === null || (int) $invoice->supplier_id !== $supplierId) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.purchase_invoice_id" => [(string) __('payments.errors.invoice_supplier_mismatch')],
                ]);
            }

            $invoiceTotal = Decimal::fromNumeric($invoice->total, Decimal::MONEY_SCALE);
            $alreadyPaid = $paidByInvoice[$invoiceId] ?? Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
            $outstanding = Decimal::sub($invoiceTotal, $alreadyPaid, Decimal::MONEY_SCALE);

            if (Decimal::comp($row['allocated_amount'], $outstanding, Decimal::MONEY_SCALE) > 0) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.allocated_amount" => [(string) __('payments.errors.allocation_exceeds_outstanding')],
                ]);
            }

            $allocationsTotal = Decimal::add($allocationsTotal, $row['allocated_amount'], Decimal::MONEY_SCALE);

            $prepared[] = [
                'allocatable_type' => $invoiceMorph,
                'allocatable_id' => $invoiceId,
                'allocated_amount' => $row['allocated_amount'],
            ];
        }

        return $prepared;
    }

    /**
     * @param  list<int>  $expenseIds
     * @param  list<array{index: int, expense_id: int, allocated_amount: string}>  $expenseRows
     * @return list<array{allocatable_type: string, allocatable_id: int, allocated_amount: string}>
     */
    private function prepareExpenseAllocations(
        array $expenseIds,
        array $expenseRows,
        ?int $supplierId,
        ?int $ignorePaymentId,
        string &$allocationsTotal,
    ): array {
        $sortedExpenseIds = $expenseIds;
        sort($sortedExpenseIds, SORT_NUMERIC);

        $expenses = Expense::query()
            ->whereIn('id', $sortedExpenseIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $expenseMorph = (new Expense)->getMorphClass();
        $paidByExpense = $this->sumLockedAllocations($expenseMorph, $sortedExpenseIds, $ignorePaymentId);
        $prepared = [];

        foreach ($expenseRows as $row) {
            $idx = $row['index'];
            $expenseId = $row['expense_id'];
            /** @var Expense|null $expense */
            $expense = $expenses->get($expenseId);

            if (! $expense) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.expense_id" => [(string) __('payments.errors.expense_not_found')],
                ]);
            }

            if ($expense->status !== ExpenseStatus::POSTED) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.expense_id" => [(string) __('payments.errors.expense_not_posted')],
                ]);
            }

            if ($expense->contact_id !== null && (int) $expense->contact_id !== $supplierId) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.expense_id" => [(string) __('payments.errors.expense_supplier_mismatch')],
                ]);
            }

            $expenseTotal = Decimal::fromNumeric($expense->total, Decimal::MONEY_SCALE);
            $alreadyPaid = $paidByExpense[$expenseId] ?? Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
            $outstanding = Decimal::sub($expenseTotal, $alreadyPaid, Decimal::MONEY_SCALE);

            if (Decimal::comp($row['allocated_amount'], $outstanding, Decimal::MONEY_SCALE) > 0) {
                throw ValidationException::withMessages([
                    "allocations.{$idx}.allocated_amount" => [(string) __('payments.errors.allocation_exceeds_outstanding')],
                ]);
            }

            $allocationsTotal = Decimal::add($allocationsTotal, $row['allocated_amount'], Decimal::MONEY_SCALE);

            $prepared[] = [
                'allocatable_type' => $expenseMorph,
                'allocatable_id' => $expenseId,
                'allocated_amount' => $row['allocated_amount'],
            ];
        }

        return $prepared;
    }

    /**
     * Lock and sum active (Draft + Posted) allocations for a given morph target.
     *
     * @param  list<int>  $sortedIds
     * @return array<int, string>
     */
    private function sumLockedAllocations(string $morphType, array $sortedIds, ?int $ignorePaymentId = null): array
    {
        $allocationQuery = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.allocatable_type', $morphType)
            ->whereIn('payment_allocations.allocatable_id', $sortedIds)
            ->whereIn('payments.status', [PaymentStatus::DRAFT->value, PaymentStatus::POSTED->value]);

        if ($ignorePaymentId !== null) {
            $allocationQuery->where('payments.id', '!=', $ignorePaymentId);
        }

        $rows = $allocationQuery
            ->orderBy('payment_allocations.id')
            ->lockForUpdate()
            ->get(['payment_allocations.allocatable_id', 'payment_allocations.allocated_amount']);

        $paidById = [];
        foreach ($rows as $allocRow) {
            $targetId = (int) $allocRow->allocatable_id;
            $currentSum = $paidById[$targetId] ?? Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
            $paidById[$targetId] = Decimal::add(
                $currentSum,
                Decimal::fromNumeric($allocRow->allocated_amount, Decimal::MONEY_SCALE),
                Decimal::MONEY_SCALE,
            );
        }

        return $paidById;
    }
}
