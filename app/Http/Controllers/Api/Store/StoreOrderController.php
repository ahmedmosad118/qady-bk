<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Enums\DiscountType;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactAddress;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Governorate;
use App\Models\Product;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreOrderController extends Controller
{
    private const DEFAULT_SHIPPING_FEE = 65.0;

    private const ALLOWED_STATUSES = [
        'pending',
        'confirmed',
        'processing',
        'shipped',
        'delivered',
        'cancelled',
    ];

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

        return response()->json([
            'success' => true,
            'message' => 'تم استلام طلبك بنجاح.',
            'data' => $this->presentOrder($order),
        ], 201);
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

        $paginator = StoreOrder::query()
            ->with(['items', 'governorate'])
            ->withCount('items')
            ->when($search !== '', fn ($q) => $q->search($search))
            ->when($status !== '' && in_array($status, self::ALLOWED_STATUSES, true), fn ($q) => $q->where('status', $status))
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
        $storeOrder->load(['items', 'governorate', 'customer']);

        return response()->json([
            'success' => true,
            'data' => $this->presentOrder($storeOrder),
        ]);
    }

    /**
     * Admin ERP: update storefront order status and optional notes.
     */
    public function updateStatus(Request $request, StoreOrder $storeOrder): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', self::ALLOWED_STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $storeOrder->update([
            'status' => $validated['status'],
            'notes' => array_key_exists('notes', $validated) ? $validated['notes'] : $storeOrder->notes,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث حالة الطلب بنجاح.',
            'data' => $this->presentOrder($storeOrder->fresh(['items', 'governorate'])),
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
        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'customer_id' => $order->customer_id,
            'customer_name' => $order->customer_name,
            'phone' => $order->phone,
            'governorate_id' => $order->governorate_id,
            'governorate_name' => $order->governorate_name ?? $order->governorate?->name,
            'city' => $order->city,
            'address' => $order->address,
            'payment_method' => $order->payment_method,
            'coupon_code' => $order->coupon_code,
            'subtotal' => (float) $order->subtotal,
            'shipping_fee' => (float) $order->shipping_fee,
            'discount_amount' => (float) $order->discount_amount,
            'total' => (float) $order->total,
            'status' => $order->status,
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
        ];
    }
}
