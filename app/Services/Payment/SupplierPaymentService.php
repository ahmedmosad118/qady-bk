<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\Payment\PaymentRelatedType;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\PaymentType;
use App\Events\Payment\PaymentCancelled;
use App\Events\Payment\PaymentCreated;
use App\Events\Payment\PaymentDeleted;
use App\Events\Payment\PaymentPosted;
use App\Events\Payment\PaymentUpdated;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Services\Support\DocumentSequenceGenerator;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierPaymentService
{
    public const TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        protected DocumentSequenceGenerator $sequenceGenerator,
        protected PaymentQueryService $queryService,
        protected PaymentContextResolver $contextResolver,
        protected PaymentAllocationService $allocationService,
    ) {}

    /**
     * Paginate supplier payments with server-side filters and safe sorting.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->queryService->paginateSupplierPayments($filters, $perPage);
    }

    /**
     * Load a single supplier payment with all related details.
     */
    public function getDetails(Payment $payment): Payment
    {
        return $this->queryService->loadPaymentRelations($payment->id);
    }

    /**
     * List posted Purchase Invoices with positive outstanding balances for an active supplier.
     *
     * @return list<array<string, mixed>>
     */
    public function getOutstandingInvoicesForSupplier(int $supplierId): array
    {
        $supplier = $this->contextResolver->resolveActiveSupplier($supplierId);

        return $this->queryService->getOutstandingInvoicesForSupplier($supplier);
    }

    /**
     * Create a Draft Supplier Payment, its allocations, and its linked Draft Journal Entry atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): Payment
    {
        return DB::transaction(function () use ($data, $user): Payment {
            $this->assertSupplierPaymentClassification($data);

            $rawAllocations = is_array($data['allocations'] ?? null) ? $data['allocations'] : [];
            $isExpenseOnly = $this->allocationService->isExpenseOnlyPayload($rawAllocations);
            $supplier = ($isExpenseOnly && empty($data['contact_id']))
                ? null
                : $this->contextResolver->resolveActiveSupplier((int) ($data['contact_id'] ?? 0));
            $paymentMethod = $this->contextResolver->resolveActivePaymentMethod((int) ($data['payment_method_id'] ?? 0));
            $journal = $this->contextResolver->resolveActivePaymentJournal((int) ($data['journal_id'] ?? 0));

            $paymentDate = Carbon::parse((string) $data['payment_date'])->toDateString();
            $amount = $this->contextResolver->parsePositiveAmount($data['amount'] ?? 0);

            $preparedAllocations = $this->allocationService->validateAndPrepare(
                $rawAllocations,
                $supplier?->id,
                $amount,
            );

            $year = Carbon::parse($paymentDate)->format('Y');
            $paymentNumber = $this->sequenceGenerator->next(
                Payment::class,
                'payment_number',
                "PAY-{$year}-",
                5,
            );

            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'payment_number' => $paymentNumber,
                'payment_type' => PaymentType::SEND,
                'related_type' => PaymentRelatedType::SUPPLIER,
                'contact_id' => $supplier?->id,
                'account_id' => null,
                'payment_method_id' => $paymentMethod->id,
                'journal_id' => $journal->id,
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'reference' => $this->contextResolver->normalizeOptionalText($data['reference'] ?? null),
                'description' => $this->contextResolver->normalizeOptionalText($data['description'] ?? null),
                'status' => PaymentStatus::DRAFT,
                'created_by' => $user->id,
            ]);

            $this->allocationService->insertAllocations($payment, $preparedAllocations);

            if ($supplier !== null) {
                $payment->setRelation('contact', $supplier);
            }
            $payment->setRelation('paymentMethod', $paymentMethod);
            $payment->setRelation('journal', $journal);

            PaymentCreated::dispatch($payment, $user);

            return $this->queryService->loadPaymentRelations($payment->id);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Update a Draft Supplier Payment, replace its allocations, and synchronize the linked Draft Journal Entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Payment $payment, array $data, User $user): Payment
    {
        return DB::transaction(function () use ($payment, $data, $user): Payment {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== PaymentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => [(string) __('payments.errors.only_draft_can_be_updated')],
                ]);
            }

            $this->assertSupplierPaymentClassification($data);

            $rawAllocations = is_array($data['allocations'] ?? null) ? $data['allocations'] : [];
            $isExpenseOnly = $this->allocationService->isExpenseOnlyPayload($rawAllocations);
            $supplier = ($isExpenseOnly && empty($data['contact_id']))
                ? null
                : $this->contextResolver->resolveActiveSupplier((int) ($data['contact_id'] ?? 0));
            $paymentMethod = $this->contextResolver->resolveActivePaymentMethod((int) ($data['payment_method_id'] ?? 0));
            $journal = $this->contextResolver->resolveActivePaymentJournal((int) ($data['journal_id'] ?? 0));

            $paymentDate = Carbon::parse((string) $data['payment_date'])->toDateString();
            $amount = $this->contextResolver->parsePositiveAmount($data['amount'] ?? 0);

            $preparedAllocations = $this->allocationService->validateAndPrepare(
                $rawAllocations,
                $supplier?->id,
                $amount,
                $lockedPayment->id,
            );

            $lockedPayment->update([
                'payment_type' => PaymentType::SEND,
                'related_type' => PaymentRelatedType::SUPPLIER,
                'contact_id' => $supplier?->id,
                'account_id' => null,
                'payment_method_id' => $paymentMethod->id,
                'journal_id' => $journal->id,
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'reference' => $this->contextResolver->normalizeOptionalText($data['reference'] ?? null),
                'description' => $this->contextResolver->normalizeOptionalText($data['description'] ?? null),
            ]);

            $lockedPayment->allocations()->delete();
            $this->allocationService->insertAllocations($lockedPayment, $preparedAllocations);

            if ($supplier !== null) {
                $lockedPayment->setRelation('contact', $supplier);
            } else {
                $lockedPayment->unsetRelation('contact');
            }
            $lockedPayment->setRelation('paymentMethod', $paymentMethod);
            $lockedPayment->setRelation('journal', $journal);

            PaymentUpdated::dispatch($lockedPayment, $user);

            return $this->queryService->loadPaymentRelations($lockedPayment->id);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Post a Draft Supplier Payment after locking and revalidating target invoice outstanding balances.
     */
    public function post(Payment $payment, User $user): Payment
    {
        return DB::transaction(function () use ($payment, $user): Payment {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()
                ->with(['allocations' => static fn ($q) => $q->orderBy('allocatable_id')])
                ->lockForUpdate()
                ->findOrFail($payment->id);

            if ($lockedPayment->status !== PaymentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => [(string) __('payments.errors.only_draft_can_be_posted')],
                ]);
            }

            $this->assertSupplierPaymentClassification([
                'payment_type' => $lockedPayment->payment_type?->value,
                'related_type' => $lockedPayment->related_type?->value,
                'account_id' => $lockedPayment->account_id,
            ]);

            $expenseMorph = (new Expense)->getMorphClass();
            $rawAllocations = $lockedPayment->allocations->map(static function (PaymentAllocation $allocation) use ($expenseMorph): array {
                if ($allocation->allocatable_type === $expenseMorph) {
                    return [
                        'expense_id' => $allocation->allocatable_id,
                        'allocated_amount' => $allocation->allocated_amount,
                    ];
                }

                return [
                    'purchase_invoice_id' => $allocation->allocatable_id,
                    'allocated_amount' => $allocation->allocated_amount,
                ];
            })->all();

            $isExpenseOnly = $this->allocationService->isExpenseOnlyPayload($rawAllocations);
            $supplier = ($isExpenseOnly && $lockedPayment->contact_id === null)
                ? null
                : $this->contextResolver->resolveActiveSupplier((int) ($lockedPayment->contact_id ?? 0));
            $paymentMethod = $this->contextResolver->resolveActivePaymentMethod((int) ($lockedPayment->payment_method_id ?? 0));
            $journal = $this->contextResolver->resolveActivePaymentJournal((int) ($lockedPayment->journal_id ?? 0));
            $amount = $this->contextResolver->parsePositiveAmount($lockedPayment->amount);

            $this->allocationService->validateAndPrepare($rawAllocations, $supplier?->id, $amount, $lockedPayment->id);

            if ($supplier !== null) {
                $lockedPayment->setRelation('contact', $supplier);
            } else {
                $lockedPayment->unsetRelation('contact');
            }
            $lockedPayment->setRelation('paymentMethod', $paymentMethod);
            $lockedPayment->setRelation('journal', $journal);

            PaymentPosted::dispatch($lockedPayment, $user);

            $lockedPayment->update([
                'status' => PaymentStatus::POSTED,
                'posted_by' => $user->id,
                'posted_at' => now(),
            ]);

            return $this->queryService->loadPaymentRelations($lockedPayment->id);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Cancel a Draft Supplier Payment, delete its linked Draft Journal Entry, and preserve allocation history.
     */
    public function cancel(Payment $payment, User $user): Payment
    {
        return DB::transaction(function () use ($payment, $user): Payment {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== PaymentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => [(string) __('payments.errors.only_draft_can_be_cancelled')],
                ]);
            }

            $lockedPayment->update([
                'status' => PaymentStatus::CANCELLED,
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
            ]);

            PaymentCancelled::dispatch($lockedPayment, $user);

            return $this->queryService->loadPaymentRelations($lockedPayment->id);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Delete a Draft Supplier Payment, its allocations, and its linked Draft Journal Entry atomically.
     */
    public function delete(Payment $payment): bool
    {
        return DB::transaction(function () use ($payment): bool {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== PaymentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => [(string) __('payments.errors.only_draft_can_be_deleted')],
                ]);
            }

            PaymentDeleted::dispatch($lockedPayment);

            $lockedPayment->allocations()->delete();

            return (bool) $lockedPayment->delete();
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Calculate a Purchase Invoice's remaining payable balance from draft and posted payment allocations.
     */
    public function calculateInvoiceOutstandingAmount(PurchaseInvoice $invoice): string
    {
        return $this->queryService->calculateInvoiceOutstandingAmount($invoice);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertSupplierPaymentClassification(array $data): void
    {
        if (($data['payment_type'] ?? null) !== PaymentType::SEND->value) {
            throw ValidationException::withMessages([
                'payment_type' => [(string) __('payments.errors.invalid_payment_type')],
            ]);
        }

        if (($data['related_type'] ?? null) !== PaymentRelatedType::SUPPLIER->value) {
            throw ValidationException::withMessages([
                'related_type' => [(string) __('payments.errors.invalid_related_type')],
            ]);
        }

        if (array_key_exists('account_id', $data) && $data['account_id'] !== null && $data['account_id'] !== '') {
            throw ValidationException::withMessages([
                'account_id' => [(string) __('payments.errors.account_id_must_be_null')],
            ]);
        }
    }
}
