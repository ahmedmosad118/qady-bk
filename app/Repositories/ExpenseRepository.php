<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ExpenseStatus;
use App\Enums\Payment\PaymentStatus;
use App\Enums\PurchaseInvoicePaymentStatus;
use App\Models\Expense;
use App\Models\PaymentAllocation;
use App\Support\Decimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ExpenseRepository
{
    /**
     * Paginate expenses with filtering, sorting, and eager loading.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Expense::query()
            ->with([
                'contact:id,name,phone,mobile',
                'journal:id,code,name,type',
                'creator:id,name',
                'postedBy:id,name',
                'items.category:id,name',
                'items.account:id,code,name',
            ])
            ->withCount('items');

        if (! empty($filters['search'])) {
            $query->search((string) $filters['search']);
        }

        if (! empty($filters['expense_category_id'])) {
            $categoryId = (int) $filters['expense_category_id'];
            $query->whereHas('items', static function (Builder $itemQuery) use ($categoryId): void {
                $itemQuery->where('expense_category_id', $categoryId);
            });
        }

        if (! empty($filters['contact_id'])) {
            $query->where('contact_id', (int) $filters['contact_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['expense_date_from'])) {
            $query->whereDate('expense_date', '>=', (string) $filters['expense_date_from']);
        }

        if (! empty($filters['expense_date_to'])) {
            $query->whereDate('expense_date', '<=', (string) $filters['expense_date_to']);
        }

        $sortBy = $filters['sort_by'] ?? 'id';
        $sortOrder = strtolower((string) ($filters['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['id', 'expense_number', 'expense_date', 'subtotal', 'total', 'status', 'created_at'];
        if (! in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'id';
        }

        $limit = min(max($perPage, 1), 100);

        $paginator = $query->orderBy($sortBy, $sortOrder)->paginate($limit);
        $this->attachPaymentSummary($paginator->getCollection());

        return $paginator;
    }

    /**
     * Find a single expense with full header, items, and attachments.
     */
    public function findWithRelations(int $id): Expense
    {
        $expense = Expense::query()
            ->with([
                'contact:id,name,type,phone,mobile,email',
                'journal:id,code,name,type',
                'items' => static fn ($q) => $q->orderBy('id'),
                'items.category:id,name,description',
                'items.account:id,code,name',
                'items.attachments' => static fn ($q) => $q->with('creator:id,name')->orderBy('id'),
                'creator:id,name,email',
                'postedBy:id,name,email',
                'journalEntry:id,entry_number,entry_date,status,reference,description,source_type,source_id,posted_at',
                'journalEntry.lines' => static fn ($q) => $q->orderBy('line_number'),
                'journalEntry.lines.account:id,code,name',
                'paymentAllocations' => static fn ($q) => $q->orderByDesc('id'),
                'paymentAllocations.payment:id,payment_number,payment_date,amount,status,payment_method_id,journal_id',
                'paymentAllocations.payment.paymentMethod:id,name,type',
                'paymentAllocations.payment.journal:id,code,name',
            ])
            ->findOrFail($id);

        $this->attachPaymentSummary(collect([$expense]));

        return $expense;
    }

    /**
     * Attach paid_amount and outstanding_amount from Draft + Posted payment allocations in one grouped query.
     *
     * @param  Collection<int, Expense>  $expenses
     */
    private function attachPaymentSummary(Collection $expenses): void
    {
        if ($expenses->isEmpty()) {
            return;
        }

        $expenseIds = $expenses->pluck('id')->all();
        $morphType = (new Expense)->getMorphClass();

        $paidByExpense = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.allocatable_type', $morphType)
            ->whereIn('payment_allocations.allocatable_id', $expenseIds)
            ->whereIn('payments.status', [PaymentStatus::DRAFT->value, PaymentStatus::POSTED->value])
            ->groupBy('payment_allocations.allocatable_id')
            ->selectRaw('payment_allocations.allocatable_id, COALESCE(SUM(payment_allocations.allocated_amount), 0) as paid_total')
            ->pluck('paid_total', 'allocatable_id');

        foreach ($expenses as $expense) {
            $total = Decimal::fromNumeric($expense->total ?? 0, Decimal::MONEY_SCALE);
            $paid = Decimal::fromNumeric($paidByExpense->get($expense->id, 0), Decimal::MONEY_SCALE);
            $outstanding = Decimal::sub($total, $paid, Decimal::MONEY_SCALE);

            $expense->setAttribute('paid_amount', $paid);
            $expense->setAttribute('outstanding_amount', $outstanding);
            $expense->setAttribute('payment_status', $this->resolvePaymentStatus($expense, $paid, $outstanding)?->value);
        }
    }

    private function resolvePaymentStatus(
        Expense $expense,
        string $paid,
        string $outstanding,
    ): ?PurchaseInvoicePaymentStatus {
        if ($expense->status !== ExpenseStatus::POSTED) {
            return null;
        }

        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);

        if (Decimal::comp($outstanding, $zero, Decimal::MONEY_SCALE) <= 0) {
            return PurchaseInvoicePaymentStatus::PAID;
        }

        if (Decimal::comp($paid, $zero, Decimal::MONEY_SCALE) > 0) {
            return PurchaseInvoicePaymentStatus::PARTIALLY_PAID;
        }

        return PurchaseInvoicePaymentStatus::UNPAID;
    }
}
