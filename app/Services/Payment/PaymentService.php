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
use App\Models\Payment;
use App\Models\User;
use App\Services\Support\DocumentSequenceGenerator;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public const TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        protected SupplierPaymentService $supplierPaymentService,
        protected DocumentSequenceGenerator $sequenceGenerator,
        protected PaymentQueryService $queryService,
        protected PaymentContextResolver $contextResolver,
    ) {}

    /**
     * Paginate all payment types with server-side filters and safe sorting.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->queryService->paginateAll($filters, $perPage);
    }

    /**
     * Load a single payment with all related details.
     */
    public function getDetails(Payment $payment): Payment
    {
        return $this->queryService->loadPaymentRelations($payment->id);
    }

    /**
     * Create a Draft Payment (Send, Receive, or Transfer) and its linked Draft Journal Entry atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): Payment
    {
        if ($this->isSupplierSendPayload($data)) {
            $created = $this->supplierPaymentService->create($data, $user);

            return $this->queryService->loadPaymentRelations($created->id);
        }

        return DB::transaction(function () use ($data, $user): Payment {
            $classification = $this->resolveClassification($data);

            $contact = null;
            $account = null;
            $paymentMethod = $this->contextResolver->resolveActivePaymentMethod((int) ($data['payment_method_id'] ?? 0));
            $journal = $this->contextResolver->resolveActivePaymentJournal((int) ($data['journal_id'] ?? 0));

            if ($classification['payment_type'] === PaymentType::RECEIVE) {
                $contact = $this->contextResolver->resolveActiveCustomer((int) ($data['contact_id'] ?? 0));
                $this->assertEmptyAllocations($data['allocations'] ?? [], 'payments.errors.customer_allocations_not_supported');
            } else {
                $account = $this->contextResolver->resolveActiveTransferDestinationAccount((int) ($data['account_id'] ?? 0), $paymentMethod);
                $this->assertEmptyAllocations($data['allocations'] ?? [], 'payments.errors.transfer_allocations_not_supported');
            }

            $paymentDate = Carbon::parse((string) $data['payment_date'])->toDateString();
            $amount = $this->contextResolver->parsePositiveAmount($data['amount'] ?? 0);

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
                'payment_type' => $classification['payment_type'],
                'related_type' => $classification['related_type'],
                'contact_id' => $contact?->id,
                'account_id' => $account?->id,
                'payment_method_id' => $paymentMethod->id,
                'journal_id' => $journal->id,
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'reference' => $this->contextResolver->normalizeOptionalText($data['reference'] ?? null),
                'description' => $this->contextResolver->normalizeOptionalText($data['description'] ?? null),
                'status' => PaymentStatus::DRAFT,
                'created_by' => $user->id,
            ]);

            if ($contact !== null) {
                $payment->setRelation('contact', $contact);
            }
            if ($account !== null) {
                $payment->setRelation('account', $account);
            }
            $payment->setRelation('paymentMethod', $paymentMethod);
            $payment->setRelation('journal', $journal);

            PaymentCreated::dispatch($payment, $user);

            return $this->queryService->loadPaymentRelations($payment->id);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Update a Draft Payment (including payment_type changes) and synchronize its linked Draft Journal Entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Payment $payment, array $data, User $user): Payment
    {
        if ($this->isSupplierSendPayload($data)) {
            $updated = $this->supplierPaymentService->update($payment, $data, $user);

            return $this->queryService->loadPaymentRelations($updated->id);
        }

        return DB::transaction(function () use ($payment, $data, $user): Payment {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== PaymentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => [(string) __('payments.errors.only_draft_can_be_updated')],
                ]);
            }

            $classification = $this->resolveClassification($data);

            $contact = null;
            $account = null;
            $paymentMethod = $this->contextResolver->resolveActivePaymentMethod((int) ($data['payment_method_id'] ?? 0));
            $journal = $this->contextResolver->resolveActivePaymentJournal((int) ($data['journal_id'] ?? 0));

            if ($classification['payment_type'] === PaymentType::RECEIVE) {
                $contact = $this->contextResolver->resolveActiveCustomer((int) ($data['contact_id'] ?? 0));
                $this->assertEmptyAllocations($data['allocations'] ?? [], 'payments.errors.customer_allocations_not_supported');
            } else {
                $account = $this->contextResolver->resolveActiveTransferDestinationAccount((int) ($data['account_id'] ?? 0), $paymentMethod);
                $this->assertEmptyAllocations($data['allocations'] ?? [], 'payments.errors.transfer_allocations_not_supported');
            }

            $paymentDate = Carbon::parse((string) $data['payment_date'])->toDateString();
            $amount = $this->contextResolver->parsePositiveAmount($data['amount'] ?? 0);

            $lockedPayment->update([
                'payment_type' => $classification['payment_type'],
                'related_type' => $classification['related_type'],
                'contact_id' => $contact?->id,
                'account_id' => $account?->id,
                'payment_method_id' => $paymentMethod->id,
                'journal_id' => $journal->id,
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'reference' => $this->contextResolver->normalizeOptionalText($data['reference'] ?? null),
                'description' => $this->contextResolver->normalizeOptionalText($data['description'] ?? null),
            ]);

            // Clear any prior supplier invoice allocations when switching away from Send + Supplier.
            $lockedPayment->allocations()->delete();

            if ($contact !== null) {
                $lockedPayment->setRelation('contact', $contact);
            } else {
                $lockedPayment->unsetRelation('contact');
            }
            if ($account !== null) {
                $lockedPayment->setRelation('account', $account);
            } else {
                $lockedPayment->unsetRelation('account');
            }
            $lockedPayment->setRelation('paymentMethod', $paymentMethod);
            $lockedPayment->setRelation('journal', $journal);

            PaymentUpdated::dispatch($lockedPayment, $user);

            return $this->queryService->loadPaymentRelations($lockedPayment->id);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Post a Draft Payment and post its linked Journal Entry atomically.
     */
    public function post(Payment $payment, User $user): Payment
    {
        if ($payment->payment_type === PaymentType::SEND && $payment->related_type === PaymentRelatedType::SUPPLIER) {
            $posted = $this->supplierPaymentService->post($payment, $user);

            return $this->queryService->loadPaymentRelations($posted->id);
        }

        return DB::transaction(function () use ($payment, $user): Payment {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($lockedPayment->status !== PaymentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => [(string) __('payments.errors.only_draft_can_be_posted')],
                ]);
            }

            $classification = $this->resolveClassification([
                'payment_type' => $lockedPayment->payment_type?->value,
                'related_type' => $lockedPayment->related_type?->value,
                'contact_id' => $lockedPayment->contact_id,
                'account_id' => $lockedPayment->account_id,
            ]);

            $paymentMethod = $this->contextResolver->resolveActivePaymentMethod((int) ($lockedPayment->payment_method_id ?? 0));
            $journal = $this->contextResolver->resolveActivePaymentJournal((int) ($lockedPayment->journal_id ?? 0));
            $this->contextResolver->parsePositiveAmount($lockedPayment->amount);

            if ($classification['payment_type'] === PaymentType::RECEIVE) {
                $contact = $this->contextResolver->resolveActiveCustomer((int) ($lockedPayment->contact_id ?? 0));
                $lockedPayment->setRelation('contact', $contact);
            } elseif ($classification['payment_type'] === PaymentType::TRANSFER) {
                $account = $this->contextResolver->resolveActiveTransferDestinationAccount((int) ($lockedPayment->account_id ?? 0), $paymentMethod);
                $lockedPayment->setRelation('account', $account);
            } else {
                // In case a Draft was mutated to send+supplier externally before post()
                return $this->queryService->loadPaymentRelations($this->supplierPaymentService->post($lockedPayment, $user)->id);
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
     * Cancel a Draft Payment, delete its linked Draft Journal Entry, and preserve allocation history.
     */
    public function cancel(Payment $payment, User $user): Payment
    {
        return DB::transaction(function () use ($payment, $user): Payment {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            $this->resolveClassification([
                'payment_type' => $lockedPayment->payment_type?->value,
                'related_type' => $lockedPayment->related_type?->value,
                'contact_id' => $lockedPayment->contact_id,
                'account_id' => $lockedPayment->account_id,
            ]);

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
     * Delete a Draft Payment, its allocations, and its linked Draft Journal Entry atomically.
     */
    public function delete(Payment $payment): bool
    {
        return DB::transaction(function () use ($payment): bool {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            $this->resolveClassification([
                'payment_type' => $lockedPayment->payment_type?->value,
                'related_type' => $lockedPayment->related_type?->value,
                'contact_id' => $lockedPayment->contact_id,
                'account_id' => $lockedPayment->account_id,
            ]);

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
     * @param  array<string, mixed>  $data
     */
    private function isSupplierSendPayload(array $data): bool
    {
        return ($data['payment_type'] ?? null) === PaymentType::SEND->value
            && ($data['related_type'] ?? null) === PaymentRelatedType::SUPPLIER->value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{payment_type: PaymentType, related_type: ?PaymentRelatedType}
     */
    private function resolveClassification(array $data): array
    {
        $paymentType = PaymentType::tryFrom((string) ($data['payment_type'] ?? ''));
        $rawRelated = $data['related_type'] ?? null;
        $relatedType = $rawRelated !== null && $rawRelated !== ''
            ? PaymentRelatedType::tryFrom((string) $rawRelated)
            : null;

        if ($paymentType === PaymentType::SEND && $relatedType === PaymentRelatedType::SUPPLIER) {
            if (! empty($data['account_id'])) {
                throw ValidationException::withMessages([
                    'account_id' => [(string) __('payments.errors.account_id_must_be_null')],
                ]);
            }

            return ['payment_type' => $paymentType, 'related_type' => $relatedType];
        }

        if ($paymentType === PaymentType::RECEIVE && $relatedType === PaymentRelatedType::CUSTOMER) {
            if (! empty($data['account_id'])) {
                throw ValidationException::withMessages([
                    'account_id' => [(string) __('payments.errors.account_id_must_be_null')],
                ]);
            }

            return ['payment_type' => $paymentType, 'related_type' => $relatedType];
        }

        if ($paymentType === PaymentType::TRANSFER && $relatedType === null) {
            if (! empty($data['contact_id'])) {
                throw ValidationException::withMessages([
                    'contact_id' => [(string) __('payments.errors.transfer_related_must_be_null')],
                ]);
            }

            return ['payment_type' => $paymentType, 'related_type' => null];
        }

        throw ValidationException::withMessages([
            'payment_type' => [(string) __('payments.errors.unsupported_payment_classification')],
        ]);
    }

    private function assertEmptyAllocations(mixed $allocations, string $errorKey): void
    {
        if (is_array($allocations) && $allocations !== []) {
            throw ValidationException::withMessages([
                'allocations' => [(string) __($errorKey)],
            ]);
        }
    }
}
