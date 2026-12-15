<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Store\ShippingCollectionStatus;
use App\Enums\Store\ShippingDeductionReason;
use App\Enums\Store\ShippingRemittanceStatus;
use App\Enums\Store\StoreOrderStatus;
use App\Models\PaymentMethod;
use App\Models\ShippingCompany;
use App\Models\ShippingRemittance;
use App\Models\ShippingRemittanceDeduction;
use App\Models\ShippingRemittanceItem;
use App\Models\StoreOrder;
use App\Models\User;
use App\Services\Support\DocumentSequenceGenerator;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShippingRemittanceService
{
    public function __construct(
        private readonly DocumentSequenceGenerator $sequenceGenerator,
        private readonly StoreOrderAccountingService $accountingService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $companyId = ! empty($filters['shipping_company_id']) ? (int) $filters['shipping_company_id'] : null;
        $status = trim((string) ($filters['status'] ?? ''));
        $dateFrom = ! empty($filters['date_from']) ? Carbon::parse((string) $filters['date_from'])->toDateString() : null;
        $dateTo = ! empty($filters['date_to']) ? Carbon::parse((string) $filters['date_to'])->toDateString() : null;

        return ShippingRemittance::query()
            ->with([
                'shippingCompany:id,name,code',
                'paymentMethod:id,name,type',
                'createdBy:id,name',
            ])
            ->withCount('items')
            ->when($search !== '', fn ($q) => $q->search($search))
            ->when($companyId !== null, fn ($q) => $q->where('shipping_company_id', $companyId))
            ->when($status !== '' && in_array($status, ShippingRemittanceStatus::values(), true), fn ($q) => $q->where('status', $status))
            ->when($dateFrom !== null, fn ($q) => $q->whereDate('remittance_date', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($q) => $q->whereDate('remittance_date', '<=', $dateTo))
            ->latest('id')
            ->paginate(min(max($perPage, 1), 100));
    }

    public function getDetails(ShippingRemittance $remittance): ShippingRemittance
    {
        return $remittance->load([
            'shippingCompany:id,name,code,receivable_account_id',
            'paymentMethod:id,name,type,account_id',
            'items.order:id,order_number,customer_name,total,cod_due_amount,remitted_amount,deducted_amount,collection_status,status',
            'deductions.order:id,order_number',
            'deductions.expenseAccount:id,code,name',
            'createdBy:id,name',
            'reversedBy:id,name',
            'journalEntries:id,entry_number,entry_date,source_type,source_id,source_sub_type,status',
        ]);
    }

    /**
     * List delivered COD orders eligible for settlement with a given shipping company.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function eligibleOrders(int $shippingCompanyId, string $search = ''): Collection
    {
        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);

        return StoreOrder::query()
            ->where('shipping_company_id', $shippingCompanyId)
            ->where('payment_method', 'cash')
            ->where('status', StoreOrderStatus::Delivered->value)
            ->whereIn('collection_status', [
                ShippingCollectionStatus::PendingCollection->value,
                ShippingCollectionStatus::PartiallyRemitted->value,
                ShippingCollectionStatus::ReconciliationRequired->value,
            ])
            ->when(trim($search) !== '', fn ($q) => $q->search($search))
            ->orderBy('delivered_at')
            ->orderBy('id')
            ->get()
            ->map(function (StoreOrder $order) use ($zero): ?array {
                $due = Decimal::fromNumeric($order->cod_due_amount, Decimal::MONEY_SCALE);
                $settled = Decimal::add(
                    Decimal::fromNumeric($order->remitted_amount, Decimal::MONEY_SCALE),
                    Decimal::fromNumeric($order->deducted_amount, Decimal::MONEY_SCALE),
                    Decimal::MONEY_SCALE
                );
                $remaining = Decimal::sub($due, $settled, Decimal::MONEY_SCALE);

                if (Decimal::comp($remaining, $zero, Decimal::MONEY_SCALE) <= 0) {
                    return null;
                }

                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'customer_name' => $order->customer_name,
                    'tracking_number' => $order->tracking_number,
                    'delivered_at' => $order->delivered_at?->toIso8601String(),
                    'total' => (float) $order->total,
                    'cod_due_amount' => (float) $due,
                    'remitted_amount' => (float) $order->remitted_amount,
                    'deducted_amount' => (float) $order->deducted_amount,
                    'remaining_balance' => (float) $remaining,
                    'collection_status' => $order->collection_status instanceof ShippingCollectionStatus
                        ? $order->collection_status->value
                        : $order->collection_status,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * Record a remittance from a shipping company covering one or multiple COD orders,
     * validate remaining balances with row locking, and post the balanced journal entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user): ShippingRemittance
    {
        return DB::transaction(function () use ($data, $user): ShippingRemittance {
            $idempotencyKey = ! empty($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;
            if ($idempotencyKey !== null) {
                $existing = ShippingRemittance::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();
                if ($existing !== null) {
                    return $this->getDetails($existing);
                }
            }

            /** @var ShippingCompany $company */
            $company = ShippingCompany::query()->lockForUpdate()->findOrFail((int) $data['shipping_company_id']);
            if (! $company->is_active) {
                throw ValidationException::withMessages([
                    'shipping_company_id' => [(string) __('store.errors.shipping_company_inactive')],
                ]);
            }

            /** @var PaymentMethod|null $paymentMethod */
            $paymentMethod = PaymentMethod::query()->find((int) $data['payment_method_id']);
            if (! $paymentMethod || ! $paymentMethod->is_active || ! $paymentMethod->account_id) {
                throw ValidationException::withMessages([
                    'payment_method_id' => [(string) __('store.errors.payment_method_invalid_or_inactive')],
                ]);
            }

            $rawItems = collect($data['items']);
            $orderIds = $rawItems->pluck('store_order_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();

            /** @var Collection<int, StoreOrder> $orders */
            $orders = StoreOrder::query()
                ->whereIn('id', $orderIds->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
            $totalReceived = $zero;
            $totalDeducted = $zero;
            $totalSettled = $zero;
            $preparedItems = [];

            foreach ($rawItems as $index => $row) {
                $orderId = (int) $row['store_order_id'];
                /** @var StoreOrder|null $order */
                $order = $orders->get($orderId);

                if (! $order) {
                    throw ValidationException::withMessages([
                        "items.{$index}.store_order_id" => [(string) __('store.errors.order_not_eligible_for_remittance', ['order' => (string) $orderId])],
                    ]);
                }

                if ((int) $order->shipping_company_id !== $company->id) {
                    throw ValidationException::withMessages([
                        "items.{$index}.store_order_id" => [(string) __('store.errors.order_wrong_shipping_company', ['order' => $order->order_number])],
                    ]);
                }

                $collectionStatus = $order->collection_status instanceof ShippingCollectionStatus
                    ? $order->collection_status
                    : ShippingCollectionStatus::from((string) $order->collection_status);

                if (
                    $order->payment_method !== 'cash'
                    || $order->status !== StoreOrderStatus::Delivered->value
                    || ! $collectionStatus->isEligibleForRemittance()
                ) {
                    throw ValidationException::withMessages([
                        "items.{$index}.store_order_id" => [(string) __('store.errors.order_not_eligible_for_remittance', ['order' => $order->order_number])],
                    ]);
                }

                $received = Decimal::fromNumeric($row['received_amount'] ?? 0, Decimal::MONEY_SCALE);
                $deducted = Decimal::fromNumeric($row['deducted_amount'] ?? 0, Decimal::MONEY_SCALE);
                $settled = Decimal::add($received, $deducted, Decimal::MONEY_SCALE);

                if (Decimal::comp($settled, $zero, Decimal::MONEY_SCALE) <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.received_amount" => [(string) __('store.errors.remittance_total_must_be_positive')],
                    ]);
                }

                $due = Decimal::fromNumeric($order->cod_due_amount, Decimal::MONEY_SCALE);
                $alreadySettled = Decimal::add(
                    Decimal::fromNumeric($order->remitted_amount, Decimal::MONEY_SCALE),
                    Decimal::fromNumeric($order->deducted_amount, Decimal::MONEY_SCALE),
                    Decimal::MONEY_SCALE
                );
                $remaining = Decimal::sub($due, $alreadySettled, Decimal::MONEY_SCALE);

                if (Decimal::comp($settled, $remaining, Decimal::MONEY_SCALE) > 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.received_amount" => [(string) __('store.errors.remittance_exceeds_due_balance', [
                            'order' => $order->order_number,
                            'remaining' => $remaining,
                        ])],
                    ]);
                }

                $totalReceived = Decimal::add($totalReceived, $received, Decimal::MONEY_SCALE);
                $totalDeducted = Decimal::add($totalDeducted, $deducted, Decimal::MONEY_SCALE);
                $totalSettled = Decimal::add($totalSettled, $settled, Decimal::MONEY_SCALE);

                $preparedItems[] = [
                    'order' => $order,
                    'received_amount' => $received,
                    'deducted_amount' => $deducted,
                    'settled_amount' => $settled,
                    'new_remaining' => Decimal::sub($remaining, $settled, Decimal::MONEY_SCALE),
                    'flag_reconciliation' => (bool) ($row['flag_reconciliation'] ?? false),
                    'notes' => isset($row['notes']) && $row['notes'] !== '' ? trim((string) $row['notes']) : null,
                ];
            }

            if (Decimal::comp($totalSettled, $zero, Decimal::MONEY_SCALE) <= 0) {
                throw ValidationException::withMessages([
                    'items' => [(string) __('store.errors.remittance_total_must_be_positive')],
                ]);
            }

            $preparedDeductions = $this->validateAndPrepareDeductions($data['deductions'] ?? [], $totalDeducted);

            $remittanceDate = Carbon::parse((string) $data['remittance_date'])->toDateString();
            $year = Carbon::parse($remittanceDate)->format('Y');
            $remittanceNumber = $this->sequenceGenerator->next(
                ShippingRemittance::class,
                'remittance_number',
                "REM-{$year}-",
                4
            );

            $remittance = ShippingRemittance::query()->create([
                'remittance_number' => $remittanceNumber,
                'shipping_company_id' => $company->id,
                'payment_method_id' => $paymentMethod->id,
                'remittance_date' => $remittanceDate,
                'reference_number' => ! empty($data['reference_number']) ? trim((string) $data['reference_number']) : null,
                'gross_settled_amount' => $totalSettled,
                'net_received_amount' => $totalReceived,
                'total_deductions_amount' => $totalDeducted,
                'status' => ShippingRemittanceStatus::Posted->value,
                'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $user->id,
            ]);

            $now = Carbon::now();

            ShippingRemittanceItem::query()->insert(array_map(static fn (array $item): array => [
                'shipping_remittance_id' => $remittance->id,
                'store_order_id' => $item['order']->id,
                'received_amount' => $item['received_amount'],
                'deducted_amount' => $item['deducted_amount'],
                'settled_amount' => $item['settled_amount'],
                'flag_reconciliation' => $item['flag_reconciliation'],
                'notes' => $item['notes'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $preparedItems));

            if ($preparedDeductions !== []) {
                ShippingRemittanceDeduction::query()->insert(array_map(static fn (array $deduction): array => [
                    'shipping_remittance_id' => $remittance->id,
                    'store_order_id' => $deduction['store_order_id'],
                    'reason' => $deduction['reason'],
                    'amount' => $deduction['amount'],
                    'expense_account_id' => $deduction['expense_account_id'],
                    'description' => $deduction['description'],
                    'is_approved' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $preparedDeductions));
            }

            foreach ($preparedItems as $item) {
                /** @var StoreOrder $order */
                $order = $item['order'];
                $newRemitted = Decimal::add(Decimal::fromNumeric($order->remitted_amount, Decimal::MONEY_SCALE), $item['received_amount'], Decimal::MONEY_SCALE);
                $newDeducted = Decimal::add(Decimal::fromNumeric($order->deducted_amount, Decimal::MONEY_SCALE), $item['deducted_amount'], Decimal::MONEY_SCALE);

                $newStatus = $this->resolveCollectionStatus(
                    due: Decimal::fromNumeric($order->cod_due_amount, Decimal::MONEY_SCALE),
                    remitted: $newRemitted,
                    deducted: $newDeducted,
                    forceReconciliation: $item['flag_reconciliation'],
                );

                $order->update([
                    'remitted_amount' => $newRemitted,
                    'deducted_amount' => $newDeducted,
                    'collection_status' => $newStatus->value,
                ]);
            }

            $this->accountingService->postRemittanceEntry($remittance, $user);

            return $this->getDetails($remittance);
        });
    }

    /**
     * Reverse a posted remittance, post a reversing journal entry, and restore order balances.
     */
    public function reverse(ShippingRemittance $remittance, ?string $reason, User $user): ShippingRemittance
    {
        return DB::transaction(function () use ($remittance, $reason, $user): ShippingRemittance {
            /** @var ShippingRemittance $locked */
            $locked = ShippingRemittance::query()->lockForUpdate()->findOrFail($remittance->id);

            if ($locked->status === ShippingRemittanceStatus::Reversed) {
                throw ValidationException::withMessages([
                    'status' => [(string) __('store.errors.remittance_already_reversed')],
                ]);
            }

            $items = $locked->items()->orderBy('store_order_id')->get();
            $orderIds = $items->pluck('store_order_id')->all();

            /** @var Collection<int, StoreOrder> $orders */
            $orders = StoreOrder::query()
                ->whereIn('id', $orderIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);

            foreach ($items as $item) {
                /** @var StoreOrder|null $order */
                $order = $orders->get($item->store_order_id);
                if (! $order) {
                    continue;
                }

                $newRemitted = Decimal::sub(
                    Decimal::fromNumeric($order->remitted_amount, Decimal::MONEY_SCALE),
                    Decimal::fromNumeric($item->received_amount, Decimal::MONEY_SCALE),
                    Decimal::MONEY_SCALE
                );
                $newDeducted = Decimal::sub(
                    Decimal::fromNumeric($order->deducted_amount, Decimal::MONEY_SCALE),
                    Decimal::fromNumeric($item->deducted_amount, Decimal::MONEY_SCALE),
                    Decimal::MONEY_SCALE
                );

                if (Decimal::comp($newRemitted, $zero, Decimal::MONEY_SCALE) < 0) {
                    $newRemitted = $zero;
                }
                if (Decimal::comp($newDeducted, $zero, Decimal::MONEY_SCALE) < 0) {
                    $newDeducted = $zero;
                }

                $newStatus = $order->status === StoreOrderStatus::Returned->value
                    ? (Decimal::comp(Decimal::add($newRemitted, $newDeducted, Decimal::MONEY_SCALE), $zero, Decimal::MONEY_SCALE) > 0
                        ? ShippingCollectionStatus::ReconciliationRequired
                        : ShippingCollectionStatus::NotApplicable)
                    : $this->resolveCollectionStatus(
                        due: Decimal::fromNumeric($order->cod_due_amount, Decimal::MONEY_SCALE),
                        remitted: $newRemitted,
                        deducted: $newDeducted,
                        forceReconciliation: false,
                    );

                $order->update([
                    'remitted_amount' => $newRemitted,
                    'deducted_amount' => $newDeducted,
                    'collection_status' => $newStatus->value,
                ]);
            }

            $locked->update([
                'status' => ShippingRemittanceStatus::Reversed->value,
                'reversed_by' => $user->id,
                'reversed_at' => Carbon::now(),
                'reversal_reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            ]);

            $this->accountingService->postRemittanceReversalEntry($locked, $user);

            return $this->getDetails($locked);
        });
    }

    /**
     * @param  array<int, mixed>  $rawDeductions
     * @return list<array{store_order_id: ?int, reason: string, amount: string, expense_account_id: ?int, description: ?string}>
     */
    private function validateAndPrepareDeductions(array $rawDeductions, string $expectedTotal): array
    {
        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $sum = $zero;
        $prepared = [];

        foreach ($rawDeductions as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $isApproved = array_key_exists('is_approved', $row) ? (bool) $row['is_approved'] : true;
            if (! $isApproved) {
                throw ValidationException::withMessages([
                    "deductions.{$index}.is_approved" => [(string) __('store.errors.unapproved_deduction_cannot_post')],
                ]);
            }

            $amount = Decimal::fromNumeric($row['amount'] ?? 0, Decimal::MONEY_SCALE);
            if (Decimal::comp($amount, $zero, Decimal::MONEY_SCALE) <= 0) {
                continue;
            }

            $reason = ShippingDeductionReason::from((string) $row['reason']);
            $sum = Decimal::add($sum, $amount, Decimal::MONEY_SCALE);

            $prepared[] = [
                'store_order_id' => ! empty($row['store_order_id']) ? (int) $row['store_order_id'] : null,
                'reason' => $reason->value,
                'amount' => $amount,
                'expense_account_id' => ! empty($row['expense_account_id']) ? (int) $row['expense_account_id'] : null,
                'description' => isset($row['description']) && $row['description'] !== '' ? trim((string) $row['description']) : null,
            ];
        }

        if (Decimal::comp($sum, $expectedTotal, Decimal::MONEY_SCALE) !== 0) {
            throw ValidationException::withMessages([
                'deductions' => [(string) __('store.errors.remittance_deduction_mismatch')],
            ]);
        }

        return $prepared;
    }

    private function resolveCollectionStatus(
        string $due,
        string $remitted,
        string $deducted,
        bool $forceReconciliation,
    ): ShippingCollectionStatus {
        if ($forceReconciliation) {
            return ShippingCollectionStatus::ReconciliationRequired;
        }

        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $settled = Decimal::add($remitted, $deducted, Decimal::MONEY_SCALE);
        $remaining = Decimal::sub($due, $settled, Decimal::MONEY_SCALE);

        if (Decimal::comp($remaining, $zero, Decimal::MONEY_SCALE) <= 0) {
            return ShippingCollectionStatus::FullyRemitted;
        }

        if (Decimal::comp($settled, $zero, Decimal::MONEY_SCALE) > 0) {
            return ShippingCollectionStatus::PartiallyRemitted;
        }

        return ShippingCollectionStatus::PendingCollection;
    }
}
