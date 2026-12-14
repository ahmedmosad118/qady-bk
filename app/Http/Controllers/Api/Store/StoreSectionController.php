<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\UpdateStoreSectionsRequest;
use App\Services\Store\StoreSectionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class StoreSectionController extends Controller
{
    public function __construct(
        protected StoreSectionService $storeSectionService,
    ) {}

    /**
     * Public endpoint returning visible storefront sections in configured order.
     */
    public function publicIndex(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->storeSectionService->getPublicSections(),
        ]);
    }

    /**
     * Admin endpoint returning all storefront sections for management.
     */
    public function index(): JsonResponse
    {
        if (! Gate::any(['governorates.view', 'coupons.view'])) {
            throw new AuthorizationException;
        }

        return response()->json([
            'success' => true,
            'data' => $this->storeSectionService->getAdminSections(),
        ]);
    }

    /**
     * Admin endpoint updating storefront sections order, visibility, and content.
     */
    public function update(UpdateStoreSectionsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return response()->json([
            'success' => true,
            'message' => __('store.sections_updated'),
            'data' => $this->storeSectionService->updateSections($validated['sections']),
        ]);
    }
}
