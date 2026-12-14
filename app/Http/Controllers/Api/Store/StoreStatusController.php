<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\UpdateStoreStatusRequest;
use App\Services\Store\StoreStatusService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class StoreStatusController extends Controller
{
    public function __construct(
        protected StoreStatusService $storeStatusService,
    ) {}

    /**
     * Public endpoint returning current storefront availability mode and message.
     */
    public function publicStatus(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->storeStatusService->getPublicStatus(),
        ]);
    }

    /**
     * Admin endpoint returning full store status settings.
     */
    public function show(): JsonResponse
    {
        if (! Gate::any(['governorates.view', 'coupons.view'])) {
            throw new AuthorizationException;
        }

        return response()->json([
            'success' => true,
            'data' => $this->storeStatusService->getSettings(),
        ]);
    }

    /**
     * Admin endpoint updating store status mode and messages.
     */
    public function update(UpdateStoreStatusRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('store.status_updated'),
            'data' => $this->storeStatusService->updateSettings($request->validated()),
        ]);
    }
}
