<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryDocumentType;
use App\Enums\InventoryReturnDirection;
use App\Models\InventoryDocument;
use App\Models\InventoryDocumentItem;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\User;
use App\Services\Inventory\DefaultWarehouseResolver;
use App\Services\InventoryDocumentWorkflowService;
use App\Support\Decimal;
use Carbon\Carbon;

/**
 * Posts an automatic Goods Delivery inventory document for a newly placed storefront order,
 * mirroring the POS sale stock deduction flow.
 */
class StoreOrderInventoryService
{
    public function __construct(
        protected DefaultWarehouseResolver $warehouseResolver,
        protected InventoryDocumentWorkflowService $invWorkflowService,
    ) {}

    /**
     * Create an approved goods-delivery document for the store order and post it immediately
     * (locking warehouse stock, recording outbound movements, and deducting balances).
     *
     * @param  array<int, array{product_id: int, qty: int|string}>  $items
     */
    public function postDeliveryDocument(StoreOrder $order, array $items): InventoryDocument
    {
        $warehouse = $this->warehouseResolver->resolveOrFail('store.default_warehouse_missing', true);
        $now = Carbon::now();

        $document = InventoryDocument::query()->create([
            'document_type' => InventoryDocumentType::GOODS_DELIVERY,
            'referenceable_type' => 'store_order',
            'referenceable_id' => $order->id,
            'source_warehouse_id' => $warehouse->id,
            'destination_warehouse_id' => null,
            'adjustment_direction' => null,
            'return_direction' => null,
            'status' => InventoryDocumentStatus::APPROVED,
            'document_date' => $now->toDateString(),
            'notes' => __('store.auto_goods_delivery_notes', ['order_number' => $order->order_number]),
            'created_by' => null,
            'approved_by' => null,
            'approved_at' => $now,
        ]);

        InventoryDocumentItem::query()->insert(array_map(static fn (array $item): array => [
            'inventory_document_id' => $document->id,
            'product_id' => (int) $item['product_id'],
            'quantity' => Decimal::fromNumeric($item['qty'], Decimal::QUANTITY_SCALE),
            'notes' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $items));

        return $this->invWorkflowService->post($document, null, false);
    }

    /**
     * Create and post an inbound Inventory Return document for a cancelled/returned store order (idempotent).
     */
    public function postReturnDocument(StoreOrder $order, ?User $user = null): ?InventoryDocument
    {
        $existingReturn = InventoryDocument::query()
            ->where('referenceable_type', 'store_order')
            ->where('referenceable_id', $order->id)
            ->where('document_type', InventoryDocumentType::INVENTORY_RETURN)
            ->where('status', InventoryDocumentStatus::POSTED)
            ->first();

        if ($existingReturn !== null) {
            return $existingReturn;
        }

        $deliveryDoc = InventoryDocument::query()
            ->where('referenceable_type', 'store_order')
            ->where('referenceable_id', $order->id)
            ->where('document_type', InventoryDocumentType::GOODS_DELIVERY)
            ->where('status', InventoryDocumentStatus::POSTED)
            ->first();

        if ($deliveryDoc === null) {
            return null;
        }

        $order->loadMissing('items');
        $validItems = $order->items
            ->filter(static fn (StoreOrderItem $item): bool => $item->product_id !== null && $item->qty > 0)
            ->values();

        if ($validItems->isEmpty()) {
            return null;
        }

        $warehouseId = $deliveryDoc->source_warehouse_id
            ?? $this->warehouseResolver->resolveOrFail('store.default_warehouse_missing', true)->id;

        $now = Carbon::now();

        $document = InventoryDocument::query()->create([
            'document_type' => InventoryDocumentType::INVENTORY_RETURN,
            'referenceable_type' => 'store_order',
            'referenceable_id' => $order->id,
            'source_warehouse_id' => null,
            'destination_warehouse_id' => $warehouseId,
            'adjustment_direction' => null,
            'return_direction' => InventoryReturnDirection::INBOUND,
            'status' => InventoryDocumentStatus::APPROVED,
            'document_date' => $now->toDateString(),
            'notes' => __('store.auto_goods_return_notes', ['order_number' => $order->order_number]),
            'created_by' => $user?->id,
            'approved_by' => $user?->id,
            'approved_at' => $now,
        ]);

        InventoryDocumentItem::query()->insert($validItems->map(static fn (StoreOrderItem $item): array => [
            'inventory_document_id' => $document->id,
            'product_id' => (int) $item->product_id,
            'quantity' => Decimal::fromNumeric($item->qty, Decimal::QUANTITY_SCALE),
            'notes' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());

        return $this->invWorkflowService->post($document, $user, false);
    }
}
