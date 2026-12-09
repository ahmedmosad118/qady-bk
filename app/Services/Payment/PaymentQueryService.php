<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\Payment\PaymentRelatedType;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\PaymentType;
use App\Enums\PurchaseInvoiceStatus;
use App\Models\Contact;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PurchaseInvoice;
use App\Support\Decimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class PaymentQueryService
{
    /** @var list<string> */
    private const ALLOWED_SORT_COLUMNS = [
        'id',
        'payment_number',
        'payment_type',
        'related_type',
        'payment_date',
        'amount',
        'status',
        'created_at',
    ];

    /**
     * Paginate all payment types with server-side filters and safe sorting.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateAll(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $perPage = min(max($perPage, 1), 100);

        $query = Payment::query()
            ->with([
                'contact:id,name,is_supplier,is_customer',
                'account:id,code,name',
                'paymentMethod:id,name,type,account_id',
                'paymentMethod.account:id,code,name',
                'journal:id,code,name,type',
                'creator:id,name',
                'postedBy:id,name',
                'cancelledBy:id,name',
                'journalEntry:id,entry_number,status,source_type,source_id,entry_date,posted_at',
            ])
            ->withCount('allocations');

        $this->applyFilters($query, $filters);
        $this->applySorting($query, $filters);

        return $query->paginate($perPage);
    }

    /**
     * Paginate supplier payments with server-side filters and safe sorting.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateSupplierPayments(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $perPage = min(max($perPage, 1), 100);

        $query = Payment::query()
            ->where('payment_type', PaymentType::SEND->value)
            ->where('related_type', PaymentRelatedType::SUPPLIER->value)
            ->with([
                'contact:id,name',
                'paymentMethod:id,name,type',
                'journal:id,code,name,type',
                'creator:id,name',
                'postedBy:id,name',
                'cancelledBy:id,name',
                'journalEntry:id,entry_number,status,source_type,source_id,entry_date,posted_at',
            ])
            ->withCount('allocations');

        $this->applyFilters($query, $filters);
        $this->applySorting($query, $filters);

        return $query->paginate($perPage);
    }

    /**
     * Load a payment with all full detail relations.
     */
    public function loadPaymentRelations(int $paymentId): Payment
    {
        return Payment::query()
            ->with([
                'contact:id,name,is_supplier,is_customer,payable_account_id,receivable_account_id',
                'account:id,code,name,account_type_id,is_active',
                'paymentMethod:id,name,type,account_id',
                'paymentMethod.account:id,code,name',
                'journal:id,code,name,type',
                'creator:id,name',
                'postedBy:id,name',
                'cancelledBy:id,name',
                'allocations.allocatable',
                'journalEntry.lines.account:id,code,name',
            ])
            ->withCount('allocations')
            ->findOrFail($paymentId);
    }

    /**
     * List posted Purchase Invoices with positive outstanding balances for a supplier.
     *
     * @return list<array<string, mixed>>
     */
    public function getOutstandingInvoicesForSupplier(Contact $supplier): array
    {
        $invoices = PurchaseInvoice::query()
            ->where('supplier_id', $supplier->id)
            ->where('status', PurchaseInvoiceStatus::POSTED->value)
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get(['id', 'invoice_number', 'invoice_date', 'due_date', 'total']);

        if ($invoices->isEmpty()) {
            return [];
        }

        $invoiceIds = $invoices->pluck('id')->all();
        $morphType = (new PurchaseInvoice)->getMorphClass();

        // Include both DRAFT and POSTED allocations so drafts immediately reserve remaining balance.
        $reservedByInvoice = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.allocatable_type', $morphType)
            ->whereIn('payment_allocations.allocatable_id', $invoiceIds)
            ->whereIn('payments.status', [PaymentStatus::DRAFT->value, PaymentStatus::POSTED->value])
            ->groupBy('payment_allocations.allocatable_id')
            ->selectRaw('payment_allocations.allocatable_id, COALESCE(SUM(payment_allocations.allocated_amount), 0) as paid_total')
            ->pluck('paid_total', 'allocatable_id');

        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $result = [];

        foreach ($invoices as $invoice) {
            $total = Decimal::fromNumeric($invoice->total, Decimal::MONEY_SCALE);
            $paid = Decimal::fromNumeric($reservedByInvoice->get($invoice->id, 0), Decimal::MONEY_SCALE);
            $outstanding = Decimal::sub($total, $paid, Decimal::MONEY_SCALE);

            if (Decimal::comp($outstanding, $zero, Decimal::MONEY_SCALE) <= 0) {
                continue;
            }

            $result[] = [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'invoice_date' => $invoice->invoice_date?->toDateString(),
                'due_date' => $invoice->due_date?->toDateString(),
                'total' => $total,
                'paid_amount' => $paid,
                'outstanding_amount' => $outstanding,
            ];
        }

        return $result;
    }

    /**
     * Calculate a Purchase Invoice's remaining payable balance from draft and posted allocations.
     */
    public function calculateInvoiceOutstandingAmount(PurchaseInvoice $invoice): string
    {
        $paid = PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payment_allocations.allocatable_type', $invoice->getMorphClass())
            ->where('payment_allocations.allocatable_id', $invoice->id)
            ->whereIn('payments.status', [PaymentStatus::DRAFT->value, PaymentStatus::POSTED->value])
            ->sum('payment_allocations.allocated_amount');

        $totalStr = Decimal::fromNumeric($invoice->total, Decimal::MONEY_SCALE);
        $paidStr = Decimal::fromNumeric($paid ?? 0, Decimal::MONEY_SCALE);

        return Decimal::sub($totalStr, $paidStr, Decimal::MONEY_SCALE);
    }

    /**
     * @param  Builder<Payment>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(static function (Builder $q) use ($search): void {
                $q->where('payment_number', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('contact', static function (Builder $contactQuery) use ($search): void {
                        $contactQuery->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('account', static function (Builder $accountQuery) use ($search): void {
                        $accountQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
            });
        }

        if (! empty($filters['payment_number'])) {
            $number = trim((string) $filters['payment_number']);
            $query->where('payment_number', 'like', "%{$number}%");
        }

        if (! empty($filters['payment_type'])) {
            $query->where('payment_type', (string) $filters['payment_type']);
        }

        if (! empty($filters['related_type'])) {
            $query->where('related_type', (string) $filters['related_type']);
        }

        $contactId = $filters['contact_id'] ?? $filters['supplier_id'] ?? null;
        if (! empty($contactId)) {
            $query->where('contact_id', (int) $contactId);
        }

        if (! empty($filters['account_id'])) {
            $query->where('account_id', (int) $filters['account_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        if (! empty($filters['payment_date'])) {
            $query->whereDate('payment_date', (string) $filters['payment_date']);
        }

        if (! empty($filters['payment_date_from'])) {
            $query->whereDate('payment_date', '>=', (string) $filters['payment_date_from']);
        }

        if (! empty($filters['payment_date_to'])) {
            $query->whereDate('payment_date', '<=', (string) $filters['payment_date_to']);
        }

        if (! empty($filters['payment_method_id'])) {
            $query->where('payment_method_id', (int) $filters['payment_method_id']);
        }

        if (! empty($filters['journal_id'])) {
            $query->where('journal_id', (int) $filters['journal_id']);
        }

        if (! empty($filters['purchase_invoice_id'])) {
            $invoiceId = (int) $filters['purchase_invoice_id'];
            $morphType = (new PurchaseInvoice)->getMorphClass();

            $query->whereHas('allocations', static function (Builder $allocQuery) use ($morphType, $invoiceId): void {
                $allocQuery->where('allocatable_type', $morphType)
                    ->where('allocatable_id', $invoiceId);
            });
        }
    }

    /**
     * @param  Builder<Payment>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applySorting(Builder $query, array $filters): void
    {
        $sortBy = (string) ($filters['sort_by'] ?? '');
        $sortOrder = strtolower((string) ($filters['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        if (in_array($sortBy, self::ALLOWED_SORT_COLUMNS, true)) {
            $query->orderBy($sortBy, $sortOrder);
            if ($sortBy !== 'id') {
                $query->orderBy('id', $sortOrder);
            }

            return;
        }

        $query->orderByDesc('payment_date')
            ->orderByDesc('id');
    }
}
