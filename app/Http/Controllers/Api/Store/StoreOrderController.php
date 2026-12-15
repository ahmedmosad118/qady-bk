<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Enums\DiscountType;
use App\Enums\Mail\EmailType;
use App\Enums\Store\ShippingCollectionStatus;
use App\Enums\Store\StoreOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\UpdateStoreOrderShippingRequest;
use App\Http\Requests\Store\UpdateStoreOrderStatusRequest;
use App\Models\Contact;
use App\Models\ContactAddress;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Governorate;
use App\Models\Product;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\User;
use App\Services\Mail\EmailDeliveryService;
use App\Services\Store\StoreNotificationSettingService;
use App\Services\Store\StoreOrderInventoryService;
use App\Services\Store\StoreOrderLifecycleService;
use App\Support\Decimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreOrderController extends Controller
{
    private const DEFAULT_SHIPPING_FEE = 65.0;

    public function __construct(
        private readonly StoreOrderInventoryService $orderInventoryService,
        private readonly StoreOrderLifecycleService $orderLifecycleService,
        private readonly StoreNotificationSettingService $notificationSettingService,
        private readonly EmailDeliveryService $emailDeliveryService,
    ) {}

    /**
     * Validate a storefront coupon code against an order subtotal for the authenticated customer.
     */
    public function validateCoupon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        /** @var Contact $contact */
        $contact = $request->user();
        [$coupon, $discountAmount, $usedCount, $remainingUses] = $this->resolveAndCalculateCoupon(
            strtoupper(trim($validated['code'])),
            (float) $validated['subtotal'],
            $contact->id
        );

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'name' => $coupon->name,
                'discount_type' => $coupon->discount_type->value,
                'type' => $coupon->discount_type->value,
                'discount_value' => (float) $coupon->discount_value,
                'value' => (float) $coupon->discount_value,
                'max_discount_amount' => $coupon->max_discount_amount !== null ? (float) $coupon->max_discount_amount : null,
                'min_order_amount' => $coupon->min_order_amount !== null ? (float) $coupon->min_order_amount : null,
                'discount_amount' => $discountAmount,
                'used_count' => $usedCount,
                'usage_limit_per_customer' => $coupon->usage_limit_per_customer,
                'remaining_uses' => $remainingUses,
            ],
        ]);
    }

    /**
     * Place a new storefront order (supports both guest and authenticated customers).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'min:2', 'max:150'],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
            'governorate_id' => ['nullable', 'integer', 'exists:governorates,id'],
            'address_id' => ['nullable', 'integer'],
            'city' => ['nullable', 'string', 'max:120'],
            'address' => ['required', 'string', 'min:5', 'max:500'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'payment_method' => ['nullable', 'string', 'in:cash,card'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $contact = $this->resolveAuthenticatedCustomer($request);

        $order = DB::transaction(function () use ($validated, $contact): StoreOrder {
            $governorate = $this->resolveGovernorate($validated, $contact);

            $requestedItems = collect($validated['items'])
                ->groupBy(fn (array $item): int => (int) $item['id'])
                ->map(fn ($group): int => (int) $group->sum('qty'));

            $products = Product::query()
                ->visibleInShop()
                ->withStoreAvailableQuantity()
                ->whereIn('id', $requestedItems->keys()->all())
                ->get()
                ->keyBy('id');

            $subtotal = 0.0;
            $linePayloads = [];

            foreach ($requestedItems as $productId => $qty) {
                /** @var Product|null $product */
                $product = $products->get($productId);
                if (! $product) {
                    throw ValidationException::withMessages([
                        'items' => ['أحد الكتب المختارة غير متاح حالياً.'],
                    ]);
                }

                $available = max(0, (int) floor((float) ($product->available_qty ?? 0)));
                if ($available < $qty) {
                    throw ValidationException::withMessages([
                        'items' => ["الكمية المتاحة من كتاب \"{$product->name}\" هي {$available} فقط."],
                    ]);
                }

                $unitPrice = (float) ($product->discount_price ?? $product->selling_price);
                $lineTotal = round($unitPrice * $qty, 2);
                $subtotal = round($subtotal + $lineTotal, 2);

                $linePayloads[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $unitPrice,
                    'qty' => $qty,
                    'line_total' => $lineTotal,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $coupon = null;
            $discountAmount = 0.0;
            if (! empty($validated['coupon_code'])) {
                if (! $contact) {
                    throw ValidationException::withMessages([
                        'coupon_code' => ['يجب تسجيل الدخول لاستخدام كوبونات الخصم.'],
                    ]);
                }
                [$coupon, $discountAmount] = $this->resolveAndCalculateCoupon(
                    strtoupper(trim((string) $validated['coupon_code'])),
                    $subtotal,
                    $contact->id,
                    true
                );
            }

            $shippingFee = $governorate && $governorate->shipping_fee !== null
                ? (float) $governorate->shipping_fee
                : self::DEFAULT_SHIPPING_FEE;

            $total = max(0.0, round($subtotal + $shippingFee - $discountAmount, 2));

            $order = StoreOrder::create([
                'order_number' => $this->generateOrderNumber(),
                'customer_id' => $contact?->id,
                'customer_name' => trim($validated['customer_name']),
                'phone' => trim($validated['phone']),
                'governorate_id' => $governorate?->id,
                'governorate_name' => $governorate?->name,
                'city' => ! empty($validated['city']) ? trim((string) $validated['city']) : null,
                'address' => trim($validated['address']),
                'payment_method' => $validated['payment_method'] ?? 'cash',
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'discount_amount' => $discountAmount,
                'total' => $total,
                'status' => 'pending',
            ]);

            foreach ($linePayloads as &$line) {
                $line['store_order_id'] = $order->id;
            }
            unset($line);

            StoreOrderItem::insert($linePayloads);

            $this->orderInventoryService->postDeliveryDocument($order, $linePayloads);

            if ($coupon && $contact) {
                CouponUsage::create([
                    'coupon_id' => $coupon->id,
                    'contact_id' => $contact->id,
                    'discount_amount' => $discountAmount,
                    'used_at' => now(),
                ]);
            }

            return $order->load(['items', 'governorate']);
        });

        $this->scheduleNewOrderNotification($order);

        return response()->json([
            'success' => true,
            'message' => 'تم استلام طلبك بنجاح.',
            'data' => $this->presentOrder($order),
        ], 201);
    }

    private function scheduleNewOrderNotification(StoreOrder $order): void
    {
        try {
            $recipient = $this->notificationSettingService->resolveOrderNotificationEmail();
            if ($recipient === null || $recipient === '') {
                return;
            }

            $this->emailDeliveryService->schedule(
                type: EmailType::NewOrderNotification,
                recipientEmail: $recipient,
                subject: "طلب جديد رقم {$order->order_number} - مكتبة دار القاضي",
                payload: [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'customer_name' => $order->customer_name,
                    'phone' => $order->phone,
                    'total' => (float) $order->total,
                    'payment_method' => $order->payment_method,
                ],
                idempotencyKey: "new_order:{$order->id}",
                source: $order,
            );
        } catch (\Throwable) {
            // Non-blocking: order creation never fails because of email delivery.
        }
    }

    /**
     * List orders belonging to the authenticated storefront customer.
     */
    public function myOrders(Request $request): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();

        $orders = StoreOrder::query()
            ->where('customer_id', $contact->id)
            ->with(['items', 'governorate'])
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (StoreOrder $order): array => $this->presentOrder($order))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }

    /**
     * Admin ERP: paginated list of storefront orders.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $shippingCompanyId = $request->integer('shipping_company_id');
        $collectionStatus = trim((string) $request->query('collection_status', ''));

        $paginator = StoreOrder::query()
            ->with(['items', 'governorate', 'shippingCompany:id,name,code'])
            ->withCount('items')
            ->when($search !== '', fn ($q) => $q->search($search))
            ->when($status !== '' && in_array($status, StoreOrderStatus::values(), true), fn ($q) => $q->where('status', $status))
            ->when($shippingCompanyId > 0, fn ($q) => $q->where('shipping_company_id', $shippingCompanyId))
            ->when(
                $collectionStatus !== '' && in_array($collectionStatus, ShippingCollectionStatus::values(), true),
                fn ($q) => $q->where('collection_status', $collectionStatus)
            )
            ->latest('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (StoreOrder $order): array => $this->presentOrder($order))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Admin ERP: lightweight summary of pending storefront orders awaiting action.
     */
    public function pendingSummary(): JsonResponse
    {
        $pendingCount = StoreOrder::query()
            ->where('status', 'pending')
            ->count();

        $orders = StoreOrder::query()
            ->where('status', 'pending')
            ->latest('id')
            ->limit(8)
            ->get(['id', 'order_number', 'customer_name', 'total', 'created_at']);

        return response()->json([
            'success' => true,
            'data' => [
                'pending_count' => $pendingCount,
                'orders' => $orders->map(fn (StoreOrder $order): array => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'customer_name' => $order->customer_name,
                    'total' => (float) $order->total,
                    'created_at' => $order->created_at?->toISOString(),
                ])->values(),
            ],
        ]);
    }

    /**
     * Admin ERP: show a single storefront order.
     */
    public function show(StoreOrder $storeOrder): JsonResponse
    {
        $storeOrder->load([
            'items',
            'governorate',
            'customer',
            'shippingCompany',
            'remittanceItems.remittance.paymentMethod',
            'journalEntries',
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->presentOrder($storeOrder),
        ]);
    }

    /**
     * Admin ERP: assign shipping company, tracking number, and actual shipping cost.
     */
    public function updateShipping(UpdateStoreOrderShippingRequest $request, StoreOrder $storeOrder): JsonResponse
    {
        $updated = $this->orderLifecycleService->updateShippingDetails($storeOrder, $request->validated());

        return response()->json([
            'success' => true,
            'message' => __('store.order_shipping_updated'),
            'data' => $this->presentOrder($updated),
        ]);
    }

    /**
     * Admin ERP: update storefront order status and optional notes (triggers COD & inventory lifecycle).
     */
    public function updateStatus(UpdateStoreOrderStatusRequest $request, StoreOrder $storeOrder): JsonResponse
    {
        $user = $request->user();
        $updated = $this->orderLifecycleService->transitionStatus(
            $storeOrder,
            $request->validated(),
            $user instanceof User ? $user : null
        );

        return response()->json([
            'success' => true,
            'message' => __('store.order_status_updated'),
            'data' => $this->presentOrder($updated),
        ]);
    }

    private function resolveAuthenticatedCustomer(Request $request): ?Contact
    {
        $user = $request->user('sanctum');

        return $user instanceof Contact ? $user : null;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveGovernorate(array $validated, ?Contact $contact): ?Governorate
    {
        if (! empty($validated['address_id']) && $contact) {
            $addr = ContactAddress::query()
                ->where('id', (int) $validated['address_id'])
                ->where('contact_id', $contact->id)
                ->with('governorate')
                ->first();
            if ($addr?->governorate) {
                return $addr->governorate;
            }
        }

        if (! empty($validated['governorate_id'])) {
            return Governorate::query()->find((int) $validated['governorate_id']);
        }

        return null;
    }

    /**
     * @return array{0: Coupon, 1: float, 2: int, 3: int|null}
     */
    private function resolveAndCalculateCoupon(string $code, float $subtotal, int $contactId, bool $lock = false): array
    {
        $query = Coupon::query()
            ->currentlyValid()
            ->where('code', $code)
            ->withCount('usages');

        if ($lock) {
            $query->lockForUpdate();
        }

        $coupon = $query->first();

        if (! $coupon) {
            throw ValidationException::withMessages([
                'coupon_code' => ['كود الخصم غير صالح.'],
            ]);
        }

        if ($coupon->usage_limit !== null && $coupon->usages_count >= $coupon->usage_limit) {
            throw ValidationException::withMessages([
                'coupon_code' => ['تم الوصول للحد الأقصى لاستخدام هذا الكوبون.'],
            ]);
        }

        $customerUsages = $coupon->usages()->where('contact_id', $contactId)->count();
        if ($coupon->usage_limit_per_customer !== null && $customerUsages >= $coupon->usage_limit_per_customer) {
            throw ValidationException::withMessages([
                'coupon_code' => ["لقد استنفدت الحد المسموح لاستخدام هذا الكوبون ({$coupon->usage_limit_per_customer} مرة)."],
            ]);
        }

        $remainingUses = $coupon->usage_limit_per_customer !== null
            ? max(0, $coupon->usage_limit_per_customer - $customerUsages)
            : null;

        if ($coupon->usage_limit !== null) {
            $globalRemaining = max(0, $coupon->usage_limit - $coupon->usages_count);
            $remainingUses = $remainingUses !== null
                ? min($remainingUses, $globalRemaining)
                : $globalRemaining;
        }

        $minOrder = $coupon->min_order_amount !== null ? (float) $coupon->min_order_amount : 0.0;
        if ($minOrder > 0 && $subtotal < $minOrder) {
            throw ValidationException::withMessages([
                'coupon_code' => ["الحد الأدنى لتطبيق هذا الكوبون هو {$minOrder} ج.م."],
            ]);
        }

        $value = (float) $coupon->discount_value;
        $discount = $coupon->discount_type === DiscountType::PERCENTAGE
            ? round(($subtotal * $value) / 100, 2)
            : round($value, 2);

        if ($coupon->max_discount_amount !== null) {
            $discount = min($discount, (float) $coupon->max_discount_amount);
        }

        $discount = min($subtotal, max(0.0, $discount));

        return [$coupon, $discount, $customerUsages, $remainingUses];
    }

    private function generateOrderNumber(): string
    {
        $prefix = 'ORD-'.now()->format('Ymd').'-';
        $lastNumber = StoreOrder::withTrashed()
            ->where('order_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('order_number');

        $seq = 1;
        if ($lastNumber && preg_match('/(\d+)$/', (string) $lastNumber, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentOrder(StoreOrder $order): array
    {
        $codDue = Decimal::fromNumeric($order->cod_due_amount ?? 0, Decimal::MONEY_SCALE);
        $remitted = Decimal::fromNumeric($order->remitted_amount ?? 0, Decimal::MONEY_SCALE);
        $deducted = Decimal::fromNumeric($order->deducted_amount ?? 0, Decimal::MONEY_SCALE);
        $remaining = Decimal::sub($codDue, Decimal::add($remitted, $deducted, Decimal::MONEY_SCALE), Decimal::MONEY_SCALE);
        if (Decimal::comp($remaining, '0.00', Decimal::MONEY_SCALE) < 0) {
            $remaining = '0.00';
        }

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'customer_id' => $order->customer_id,
            'customer_name' => $order->customer_name,
            'phone' => $order->phone,
            'governorate_id' => $order->governorate_id,
            'governorate_name' => $order->governorate_name ?? $order->governorate?->name,
            'shipping_company_id' => $order->shipping_company_id,
            'shipping_company' => $order->shippingCompany ? [
                'id' => $order->shippingCompany->id,
                'name' => $order->shippingCompany->name,
                'code' => $order->shippingCompany->code,
            ] : null,
            'tracking_number' => $order->tracking_number,
            'city' => $order->city,
            'address' => $order->address,
            'payment_method' => $order->payment_method,
            'coupon_code' => $order->coupon_code,
            'subtotal' => (float) $order->subtotal,
            'shipping_fee' => (float) $order->shipping_fee,
            'actual_shipping_cost' => $order->actual_shipping_cost !== null ? (float) $order->actual_shipping_cost : null,
            'discount_amount' => (float) $order->discount_amount,
            'total' => (float) $order->total,
            'status' => $order->status,
            'collection_status' => $order->collection_status instanceof ShippingCollectionStatus
                ? $order->collection_status->value
                : ($order->collection_status ?? ShippingCollectionStatus::NotApplicable->value),
            'cod_due_amount' => (float) $codDue,
            'remitted_amount' => (float) $remitted,
            'deducted_amount' => (float) $deducted,
            'remaining_balance' => (float) $remaining,
            'delivered_at' => $order->delivered_at?->toIso8601String(),
            'returned_at' => $order->returned_at?->toIso8601String(),
            'notes' => $order->notes,
            'items_count' => $order->items_count ?? $order->items->count(),
            'created_at' => $order->created_at?->toIso8601String(),
            'items' => $order->items->map(fn (StoreOrderItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'unit_price' => (float) $item->unit_price,
                'qty' => (int) $item->qty,
                'line_total' => (float) $item->line_total,
            ])->values(),
            'remittances' => $order->relationLoaded('remittanceItems')
                ? $order->remittanceItems->map(static fn ($ri): array => [
                    'id' => $ri->id,
                    'shipping_remittance_id' => $ri->shipping_remittance_id,
                    'remittance_number' => $ri->remittance?->remittance_number,
                    'remittance_date' => $ri->remittance?->remittance_date?->toDateString(),
                    'reference_number' => $ri->remittance?->reference_number,
                    'payment_method_name' => $ri->remittance?->paymentMethod?->name,
                    'remittance_status' => is_object($ri->remittance?->status) ? $ri->remittance->status->value : $ri->remittance?->status,
                    'received_amount' => (float) $ri->received_amount,
                    'deducted_amount' => (float) $ri->deducted_amount,
                    'settled_amount' => (float) $ri->settled_amount,
                    'flag_reconciliation' => (bool) $ri->flag_reconciliation,
                ])->values()
                : [],
            'journal_entries' => $order->relationLoaded('journalEntries')
                ? $order->journalEntries->map(static fn ($je): array => [
                    'id' => $je->id,
                    'entry_number' => $je->entry_number,
                    'entry_date' => $je->entry_date?->toDateString(),
                    'source_sub_type' => $je->source_sub_type,
                    'status' => is_object($je->status) ? $je->status->value : $je->status,
                ])->values()
                : [],
        ];
    }
}
