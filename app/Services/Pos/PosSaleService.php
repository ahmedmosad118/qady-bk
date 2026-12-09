<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryDocumentType;
use App\Models\Contact;
use App\Models\InventoryDocument;
use App\Models\InventoryDocumentItem;
use App\Models\PaymentMethod;
use App\Models\PaymentSalesPayment;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Models\PosShift;
use App\Models\PosShiftTransaction;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryDocumentNumberService;
use App\Services\InventoryDocumentWorkflowService;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Unified POS Sales domain service.
 *
 * Orchestrates internal sub-services:
 *   - PosSaleCalculator: pure BCMath invoice calculations & discount allocations
 *   - PosSaleQueryService: sales pagination, invoice lookup & detail loading
 *   - PosProductCatalogService: POS product catalog & barcode lookup
 *   - PosDefaultWarehouseResolver: default warehouse resolution
 *   - PosSaleIdempotencyGuard: client_uuid lookup & payload matching
 *   - PosSalePaymentResolver: split/single payment validation & normalization
 */
class PosSaleService
{
    /**
     * Relations returned with a sale (store response, idempotent replays, sync).
     *
     * @var array<int, string>
     */
    public const SALE_RELATIONS = [
        'items.product',
        'paymentMethod',
        'payments.paymentMethod',
        'customer',
        'shift',
        'creator',
        'inventoryDocuments',
    ];

    protected const CLIENT_UUID_LOCK_SECONDS = 15;

    public function __construct(
        protected PosSaleCalculator $calculator,
        protected PosSaleQueryService $queryService,
        protected PosProductCatalogService $catalogService,
        protected PosDefaultWarehouseResolver $warehouseResolver,
        protected PosNumberService $numberService,
        protected InventoryDocumentNumberService $invDocNumberService,
        protected InventoryDocumentWorkflowService $invWorkflowService,
        protected PosShiftService $shiftService,
        protected PosSaleIdempotencyGuard $idempotencyGuard,
        protected PosSalePaymentResolver $paymentResolver,
    ) {}

    /**
     * Create a sale. Idempotent on client_uuid: retries / concurrent duplicates return the original sale.
     *
     * @param  array<string, mixed>  $data  validated payload (StorePosSaleRequest / offline sync)
     */
    public function createSale(array $data, User $user): PosSale
    {
        $clientUuid = trim((string) ($data['client_uuid'] ?? '')) ?: null;

        if ($clientUuid === null) {
            return $this->executeSaleCreation($data, $user, null);
        }

        if ($existing = $this->idempotencyGuard->findByClientUuid($clientUuid)) {
            $this->idempotencyGuard->assertPayloadMatches($existing, $data);

            return $existing;
        }

        return Cache::lock('pos_sale_uuid_'.$clientUuid, self::CLIENT_UUID_LOCK_SECONDS)
            ->block(self::CLIENT_UUID_LOCK_SECONDS, function () use ($data, $user, $clientUuid): PosSale {
                if ($existing = $this->idempotencyGuard->findByClientUuid($clientUuid)) {
                    $this->idempotencyGuard->assertPayloadMatches($existing, $data);

                    return $existing;
                }

                return $this->executeSaleCreation($data, $user, $clientUuid);
            });
    }

    /**
     * Bulk load products in one query, keyed by id.
     *
     * @param  array<int, int>  $productIds
     * @return Collection<int, Product>
     */
    public function loadProducts(array $productIds): Collection
    {
        return Product::query()
            ->whereIn('id', array_values(array_unique($productIds)))
            ->get()
            ->keyBy('id');
    }

    /**
     * Enforce POS selling, discount, and price-override permissions against server-side product data.
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Product>  $products
     *
     * @throws AuthorizationException
     */
    public function authorizeSalePayload(array $data, Collection $products, User $user): void
    {
        $gate = Gate::forUser($user);

        if (! $gate->allows('pos.sell')) {
            throw new AuthorizationException(__('This action is unauthorized.'));
        }

        $invDiscVal = Decimal::parse($data['invoice_discount_value'] ?? null);
        if ($invDiscVal !== null && Decimal::isPositive($invDiscVal)) {
            if (! $gate->allows('pos.apply_invoice_discount')) {
                throw new AuthorizationException(__('This action is unauthorized.'));
            }
        }

        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $itemDiscVal = Decimal::parse($item['discount_value'] ?? null);
            if ($itemDiscVal !== null && Decimal::isPositive($itemDiscVal)) {
                if (! $gate->allows('pos.apply_item_discount')) {
                    throw new AuthorizationException(__('This action is unauthorized.'));
                }
            }

            if (isset($item['unit_price']) && Decimal::parse($item['unit_price']) !== null && ! empty($item['product_id'])) {
                /** @var Product|null $product */
                $product = $products->get((int) $item['product_id']);
                if ($product !== null) {
                    $requestedPrice = Decimal::fromNumeric($item['unit_price'], Decimal::MONEY_SCALE);
                    $catalogPrice = Decimal::fromNumeric($product->selling_price, Decimal::MONEY_SCALE);

                    if (Decimal::comp($requestedPrice, $catalogPrice, Decimal::MONEY_SCALE) !== 0) {
                        if (! $gate->allows('pos.override_price')) {
                            throw new AuthorizationException(__('This action is unauthorized.'));
                        }
                    }
                }
            }
        }
    }

    /**
     * Paginate POS sales invoices with filters via PosSaleQueryService.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateSales(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->queryService->paginateSales($filters, $perPage);
    }

    /**
     * Get sale by invoice number via PosSaleQueryService.
     */
    public function getSaleByInvoiceNumber(string $invoiceNumber): PosSale
    {
        return $this->queryService->getSaleByInvoiceNumber($invoiceNumber);
    }

    /**
     * Get sale details by model via PosSaleQueryService.
     */
    public function getSaleDetails(PosSale $sale): PosSale
    {
        return $this->queryService->getSaleDetails($sale);
    }

    /**
     * Paginate POS catalog products via PosProductCatalogService.
     */
    public function paginateProducts(
        string $query = '',
        ?int $warehouseId = null,
        ?int $categoryId = null,
        int $perPage = PosProductCatalogService::DEFAULT_PER_PAGE
    ): LengthAwarePaginator {
        return $this->catalogService->paginateProducts($query, $categoryId, $perPage);
    }

    /**
     * Lookup product by exact barcode via PosProductCatalogService.
     */
    public function lookupBarcode(string $barcode, ?int $warehouseId = null): ?Product
    {
        return $this->catalogService->lookupBarcode($barcode);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function executeSaleCreation(array $data, User $user, ?string $clientUuid): PosSale
    {
        try {
            return DB::transaction(function () use ($data, $user, $clientUuid): PosSale {
                $shift = $this->lockOpenShift((int) ($data['shift_id'] ?? 0), $user);
                $customer = $this->resolveCustomer($data['customer_id'] ?? null);
                $warehouse = $this->warehouseResolver->resolve();

                $lines = $this->calculator->consolidateItems($data['items'] ?? []);
                $products = $this->loadProducts(array_keys($lines));

                $this->authorizeSalePayload($data, $products, $user);

                $invoice = $this->calculator->calculate(
                    $lines,
                    $products,
                    $data['invoice_discount_type'] ?? null,
                    $data['invoice_discount_value'] ?? null
                );

                $paymentSummary = $this->paymentResolver->resolveAndValidate($data, $invoice['grand_total']);
                $primaryPaymentMethod = $paymentSummary['primary_payment_method'];

                $sale = $this->insertSale($shift, $primaryPaymentMethod, $customer, $invoice, $data['notes'] ?? null, $user, $clientUuid);
                $this->insertSaleItems($sale, $invoice['items']);
                $this->insertSalePayments($sale, $paymentSummary['payments']);

                $cashAllocatedMoney = Decimal::round($paymentSummary['cash_allocated_total'], Decimal::MONEY_SCALE);
                if (Decimal::isPositive($cashAllocatedMoney, Decimal::MONEY_SCALE)) {
                    $this->recordCashSale($shift, $sale, $cashAllocatedMoney, $user);
                }

                $document = $this->postDeliveryDocument($sale, $warehouse, $invoice['items'], $user);

                return $this->hydrateSale($sale, $shift, $primaryPaymentMethod, $customer, $user, $products, $document);
            });
        } catch (QueryException $e) {
            if ($clientUuid !== null && str_contains($e->getMessage(), 'client_uuid')) {
                $existing = $this->idempotencyGuard->findByClientUuid($clientUuid);
                if ($existing !== null) {
                    $this->idempotencyGuard->assertPayloadMatches($existing, $data);

                    return $existing;
                }
            }

            throw $e;
        }
    }

    /**
     * Row-lock the shift for the whole transaction (serializes expected_cash updates per shift).
     */
    protected function lockOpenShift(int $shiftId, User $user): PosShift
    {
        /** @var PosShift|null $shift */
        $shift = PosShift::query()->lockForUpdate()->find($shiftId);

        if ($shift === null) {
            throw ValidationException::withMessages(['shift_id' => [__('pos.errors.shift_not_found')]]);
        }

        if ((int) $shift->opened_by !== (int) $user->id) {
            throw ValidationException::withMessages(['shift_id' => [__('pos.errors.shift_belongs_to_another_user')]]);
        }

        if ($shift->isClosed()) {
            throw ValidationException::withMessages(['shift_id' => [__('pos.errors.shift_closed')]]);
        }

        return $shift;
    }

    /**
     * One INSERT for all payment allocations regardless of payment line count.
     *
     * @param  list<array<string, mixed>>  $payments
     */
    protected function insertSalePayments(PosSale $sale, array $payments): void
    {
        $now = Carbon::now();

        PaymentSalesPayment::query()->insert(array_map(static fn (array $p): array => [
            'pos_sale_id' => $sale->id,
            'payment_method_id' => $p['payment_method_id'],
            'amount' => $p['amount'],
            'tendered_amount' => $p['tendered_amount'],
            'change_amount' => $p['change_amount'],
            'reference' => $p['reference'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $payments));
    }

    /**
     * Fetch (not just check) the customer so the model can be reused as the response relation.
     */
    protected function resolveCustomer(mixed $customerId): ?Contact
    {
        if ($customerId === null || $customerId === '') {
            return null;
        }

        if (! is_numeric($customerId) || (int) $customerId <= 0) {
            throw ValidationException::withMessages([
                'customer_id' => [__('pos.errors.customer_not_found')],
            ]);
        }

        return Contact::query()->find((int) $customerId)
            ?? throw ValidationException::withMessages([
                'customer_id' => [__('pos.errors.customer_not_found')],
            ]);
    }

    /**
     * @param  array<string, mixed>  $invoice  output of PosSaleCalculator::calculate()
     */
    protected function insertSale(
        PosShift $shift,
        PaymentMethod $paymentMethod,
        ?Contact $customer,
        array $invoice,
        ?string $notes,
        User $user,
        ?string $clientUuid
    ): PosSale {
        return PosSale::query()->create([
            'shift_id' => $shift->id,
            'customer_id' => $customer?->id,
            'payment_method_id' => $paymentMethod->id,
            'subtotal' => $invoice['subtotal'],
            'items_discount_total' => $invoice['items_discount_total'],
            'invoice_discount_type' => $invoice['invoice_discount_type'],
            'invoice_discount_value' => $invoice['invoice_discount_value'],
            'invoice_discount_amount' => $invoice['invoice_discount_amount'],
            'grand_total' => $invoice['grand_total'],
            'notes' => $notes,
            'created_by' => $user->id,
            'sold_at' => Carbon::now(),
            'client_uuid' => $clientUuid,
        ]);
    }

    /**
     * One INSERT for all lines regardless of item count.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function insertSaleItems(PosSale $sale, array $items): void
    {
        $now = Carbon::now();

        PosSaleItem::query()->insert(array_map(static fn (array $item): array => [
            'sale_id' => $sale->id,
            'product_id' => $item['product_id'],
            'product_snapshot' => json_encode($item['product_snapshot'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'quantity' => $item['quantity'],
            'original_unit_price' => $item['original_unit_price'],
            'unit_price' => $item['unit_price'],
            'discount_type' => $item['discount_type'],
            'discount_value' => $item['discount_value'],
            'discount_amount' => $item['discount_amount'],
            'subtotal' => $item['subtotal'],
            'total' => $item['total'],
            'allocated_invoice_discount' => $item['allocated_invoice_discount'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $items));
    }

    protected function recordCashSale(PosShift $shift, PosSale $sale, string $amount, User $user): void
    {
        // Attributes are assigned explicitly because PosShiftTransaction is immutable (no mass update path).
        $transaction = new PosShiftTransaction;
        $transaction->shift_id = $shift->id;
        $transaction->type = PosShiftTransaction::TYPE_CASH_SALE;
        $transaction->amount = $amount;
        $transaction->pos_sale_id = $sale->id;
        $transaction->pos_return_id = null;
        $transaction->name = __('pos.messages.cash_sale_transaction', ['invoice_number' => $sale->invoice_number]);
        $transaction->description = null;
        $transaction->created_by = $user->id;
        $transaction->created_at = Carbon::now();
        $transaction->save();

        $shift->update(['expected_cash' => $this->shiftService->calculateExpectedCash($shift)]);
    }

    /**
     * Create an approved goods-delivery document and post it (stock locks, movements, balances).
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function postDeliveryDocument(PosSale $sale, Warehouse $warehouse, array $items, User $user): InventoryDocument
    {
        $now = Carbon::now();

        $document = InventoryDocument::query()->create([
            'document_type' => InventoryDocumentType::GOODS_DELIVERY,
            'referenceable_type' => 'pos_sale',
            'referenceable_id' => $sale->id,
            'source_warehouse_id' => $warehouse->id,
            'destination_warehouse_id' => null,
            'adjustment_direction' => null,
            'return_direction' => null,
            'status' => InventoryDocumentStatus::APPROVED,
            'document_date' => $now->toDateString(),
            'notes' => __('pos.messages.auto_goods_delivery_notes', ['invoice_number' => $sale->invoice_number]),
            'created_by' => $user->id,
            'approved_by' => $user->id,
            'approved_at' => $now,
        ]);

        InventoryDocumentItem::query()->insert(array_map(static fn (array $item): array => [
            'inventory_document_id' => $document->id,
            'product_id' => $item['product_id'],
            'quantity' => $item['quantity'],
            'notes' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $items));

        return $this->invWorkflowService->post($document, $user, false);
    }

    /**
     * Attach response relations from models already in memory instead of re-querying them.
     *
     * @param  Collection<int, Product>  $products
     */
    protected function hydrateSale(
        PosSale $sale,
        PosShift $shift,
        PaymentMethod $paymentMethod,
        ?Contact $customer,
        User $user,
        Collection $products,
        InventoryDocument $document
    ): PosSale {
        $sale->setRelation('shift', $shift)
            ->setRelation('paymentMethod', $paymentMethod)
            ->setRelation('customer', $customer)
            ->setRelation('creator', $user->withoutRelations())
            ->setRelation('inventoryDocuments', new Collection([$document->withoutRelations()]))
            ->load(['items', 'payments.paymentMethod']);

        foreach ($sale->items as $item) {
            $item->setRelation('product', $products->get($item->product_id));
        }

        return $sale;
    }
}
