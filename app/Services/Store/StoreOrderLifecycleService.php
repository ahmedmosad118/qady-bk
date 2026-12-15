<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Store\ShippingCollectionStatus;
use App\Enums\Store\StoreOrderStatus;
use App\Models\ShippingCompany;
use App\Models\StoreOrder;
use App\Models\User;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreOrderLifecycleService
{
    public function __construct(
        private readonly StoreOrderInventoryService $inventoryService,
        private readonly StoreOrderAccountingService $accountingService,
    ) {}

    /**
     * Update shipping assignment, tracking number, and actual shipping cost for a store order.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateShippingDetails(StoreOrder $order, array $data): StoreOrder
    {
        return DB::transaction(function () use ($order, $data): StoreOrder {
            /** @var StoreOrder $locked */
            $locked = StoreOrder::query()->lockForUpdate()->findOrFail($order->id);

            $hasPostedRemittances = Decimal::comp($locked->remitted_amount ?? 0, '0.00', Decimal::MONEY_SCALE) > 0
                || Decimal::comp($locked->deducted_amount ?? 0, '0.00', Decimal::MONEY_SCALE) > 0;

            if (
                array_key_exists('shipping_company_id', $data)
                && (int) ($data['shipping_company_id'] ?? 0) !== (int) ($locked->shipping_company_id ?? 0)
                && $hasPostedRemittances
            ) {
                throw ValidationException::withMessages([
                    'shipping_company_id' => [(string) __('store.errors.shipping_company_locked_by_remittance')],
                ]);
            }

            if (! empty($data['shipping_company_id'])) {
                $company = ShippingCompany::query()->find((int) $data['shipping_company_id']);
                if (! $company || ! $company->is_active) {
                    throw ValidationException::withMessages([
                        'shipping_company_id' => [(string) __('store.errors.shipping_company_inactive')],
                    ]);
                }
            }

            $locked->update([
                'shipping_company_id' => array_key_exists('shipping_company_id', $data)
                    ? ($data['shipping_company_id'] ? (int) $data['shipping_company_id'] : null)
                    : $locked->shipping_company_id,
                'tracking_number' => array_key_exists('tracking_number', $data)
                    ? ($data['tracking_number'] !== null ? trim((string) $data['tracking_number']) : null)
                    : $locked->tracking_number,
                'actual_shipping_cost' => array_key_exists('actual_shipping_cost', $data)
                    ? ($data['actual_shipping_cost'] !== null ? Decimal::fromNumeric($data['actual_shipping_cost'], Decimal::MONEY_SCALE) : null)
                    : $locked->actual_shipping_cost,
            ]);

            return $locked->fresh([
                'items',
                'governorate',
                'customer',
                'shippingCompany',
                'remittanceItems.remittance',
                'journalEntries',
            ]);
        });
    }

    /**
     * Transition a store order status with inventory and accounting lifecycle enforcement.
     *
     * @param  array<string, mixed>  $data
     */
    public function transitionStatus(StoreOrder $order, array $data, ?User $user = null): StoreOrder
    {
        return DB::transaction(function () use ($order, $data, $user): StoreOrder {
            /** @var StoreOrder $locked */
            $locked = StoreOrder::query()->lockForUpdate()->findOrFail($order->id);

            $targetStatus = StoreOrderStatus::from((string) $data['status']);
            $currentStatus = StoreOrderStatus::from((string) $locked->status);
            $notes = array_key_exists('notes', $data) ? $data['notes'] : $locked->notes;

            if (array_key_exists('shipping_company_id', $data) && $data['shipping_company_id']) {
                $company = ShippingCompany::query()->find((int) $data['shipping_company_id']);
                if (! $company || ! $company->is_active) {
                    throw ValidationException::withMessages([
                        'shipping_company_id' => [(string) __('store.errors.shipping_company_inactive')],
                    ]);
                }
                $locked->shipping_company_id = $company->id;
            }

            if (array_key_exists('tracking_number', $data) && $data['tracking_number'] !== null) {
                $locked->tracking_number = trim((string) $data['tracking_number']);
            }

            if ($currentStatus === $targetStatus) {
                $locked->notes = $notes;
                $locked->save();

                return $locked->fresh([
                    'items',
                    'governorate',
                    'customer',
                    'shippingCompany',
                    'remittanceItems.remittance',
                    'journalEntries',
                ]);
            }

            $this->assertValidTransition($currentStatus, $targetStatus);

            if ($targetStatus === StoreOrderStatus::Delivered) {
                $this->handleDelivered($locked, $notes, $user);
            } elseif ($targetStatus === StoreOrderStatus::Cancelled) {
                $this->handleCancelled($locked, $notes, $user);
            } elseif ($targetStatus === StoreOrderStatus::Returned) {
                $this->handleReturned($locked, $notes, $user);
            } else {
                $locked->status = $targetStatus->value;
                $locked->notes = $notes;
                $locked->save();
            }

            return $locked->fresh([
                'items',
                'governorate',
                'customer',
                'shippingCompany',
                'remittanceItems.remittance',
                'journalEntries',
            ]);
        });
    }

    private function assertValidTransition(StoreOrderStatus $from, StoreOrderStatus $to): void
    {
        if ($from === StoreOrderStatus::Cancelled || $from === StoreOrderStatus::Returned) {
            throw ValidationException::withMessages([
                'status' => [(string) __('store.errors.invalid_status_transition', ['from' => $from->value, 'to' => $to->value])],
            ]);
        }

        if ($from === StoreOrderStatus::Delivered && $to === StoreOrderStatus::Cancelled) {
            throw ValidationException::withMessages([
                'status' => [(string) __('store.errors.cannot_cancel_delivered_order')],
            ]);
        }

        if ($from === StoreOrderStatus::Delivered && $to !== StoreOrderStatus::Returned) {
            throw ValidationException::withMessages([
                'status' => [(string) __('store.errors.invalid_status_transition', ['from' => $from->value, 'to' => $to->value])],
            ]);
        }

        if ($to === StoreOrderStatus::Returned && $from !== StoreOrderStatus::Delivered) {
            throw ValidationException::withMessages([
                'status' => [(string) __('store.errors.return_only_after_delivery')],
            ]);
        }
    }

    private function handleDelivered(StoreOrder $order, ?string $notes, ?User $user): void
    {
        $isCod = $order->payment_method === 'cash';

        if ($isCod && ! $order->shipping_company_id) {
            throw ValidationException::withMessages([
                'shipping_company_id' => [(string) __('store.errors.shipping_company_required_for_cod_delivery')],
            ]);
        }

        $order->status = StoreOrderStatus::Delivered->value;
        $order->notes = $notes;
        $order->delivered_at = $order->delivered_at ?? Carbon::now();

        if ($isCod) {
            $order->cod_due_amount = Decimal::fromNumeric($order->total, Decimal::MONEY_SCALE);
            $order->collection_status = ShippingCollectionStatus::PendingCollection;
            $order->save();

            $this->accountingService->postCodDeliveryEntry($order, $user);

            return;
        }

        $order->cod_due_amount = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $order->collection_status = ShippingCollectionStatus::NotApplicable;
        $order->save();
    }

    private function handleCancelled(StoreOrder $order, ?string $notes, ?User $user): void
    {
        $order->status = StoreOrderStatus::Cancelled->value;
        $order->notes = $notes;
        $order->cod_due_amount = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
        $order->collection_status = ShippingCollectionStatus::NotApplicable;
        $order->save();

        $this->inventoryService->postReturnDocument($order, $user);
    }

    private function handleReturned(StoreOrder $order, ?string $notes, ?User $user): void
    {
        $order->status = StoreOrderStatus::Returned->value;
        $order->notes = $notes;
        $order->returned_at = $order->returned_at ?? Carbon::now();

        $alreadySettled = Decimal::comp($order->remitted_amount ?? 0, '0.00', Decimal::MONEY_SCALE) > 0
            || Decimal::comp($order->deducted_amount ?? 0, '0.00', Decimal::MONEY_SCALE) > 0;

        if ($order->payment_method === 'cash') {
            $order->cod_due_amount = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
            $order->collection_status = $alreadySettled
                ? ShippingCollectionStatus::ReconciliationRequired
                : ShippingCollectionStatus::NotApplicable;
            $order->save();

            $this->accountingService->postCodReturnEntry($order, $user);
        } else {
            $order->cod_due_amount = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);
            $order->collection_status = ShippingCollectionStatus::NotApplicable;
            $order->save();
        }

        $this->inventoryService->postReturnDocument($order, $user);
    }
}
