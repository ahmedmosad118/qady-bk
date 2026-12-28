<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\UpdateStorePagesRequest;
use App\Services\Store\StorePageService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class StorePageController extends Controller
{
    public function __construct(
        protected StorePageService $storePageService,
    ) {}

    /**
     * Public endpoint returning all published storefront pages, contact info, and currency note.
     */
    public function publicIndex(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->storePageService->getPublicSettings(),
        ]);
    }

    /**
     * Public endpoint returning a single published storefront page by slug.
     */
    public function publicShow(string $slug): JsonResponse
    {
        $page = $this->storePageService->getPublicPage($slug);

        if ($page === null) {
            return response()->json([
                'success' => false,
                'message' => __('store.page_not_found'),
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $page,
        ]);
    }

    /**
     * Admin endpoint returning all storefront pages & contact details for management.
     */
    public function index(): JsonResponse
    {
        if (! Gate::any(['governorates.view', 'coupons.view'])) {
            throw new AuthorizationException;
        }

        return response()->json([
            'success' => true,
            'data' => $this->storePageService->getAdminSettings(),
        ]);
    }

    /**
     * Admin endpoint updating storefront pages content and contact details.
     */
    public function update(UpdateStorePagesRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => __('store.pages_updated'),
            'data' => $this->storePageService->updateSettings($request->validated()),
        ]);
    }
}
