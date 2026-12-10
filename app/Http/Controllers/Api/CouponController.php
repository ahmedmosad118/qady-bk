<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Coupon\StoreCouponRequest;
use App\Http\Requests\Coupon\UpdateCouponRequest;
use App\Models\Coupon;
use App\Services\CouponService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function __construct(
        protected CouponService $couponService,
    ) {}

    /**
     * Paginated list of coupons for ERP administration.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Coupon::class);

        $paginator = $this->couponService->listPaginated($request->only(['search', 'is_active', 'discount_type', 'per_page']));

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Create a new coupon.
     */
    public function store(StoreCouponRequest $request): JsonResponse
    {
        $coupon = $this->couponService->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => __('store.coupon_created'),
            'data' => $coupon,
        ], 201);
    }

    /**
     * Show a single coupon with usage count.
     */
    public function show(Coupon $coupon): JsonResponse
    {
        $this->authorize('view', $coupon);

        return response()->json([
            'success' => true,
            'data' => $coupon->loadCount('usages'),
        ]);
    }

    /**
     * Update an existing coupon.
     */
    public function update(UpdateCouponRequest $request, Coupon $coupon): JsonResponse
    {
        $updated = $this->couponService->update($coupon, $request->validated());

        return response()->json([
            'success' => true,
            'message' => __('store.coupon_updated'),
            'data' => $updated,
        ]);
    }

    /**
     * Soft-delete a coupon.
     */
    public function destroy(Coupon $coupon): JsonResponse
    {
        $this->authorize('delete', $coupon);

        $this->couponService->delete($coupon);

        return response()->json([
            'success' => true,
            'message' => __('store.coupon_deleted'),
        ]);
    }
}
