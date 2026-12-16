<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\ReorderHomeSectionsRequest;
use App\Http\Requests\Store\StoreHomeSectionRequest;
use App\Http\Requests\Store\UpdateHomeSectionRequest;
use App\Models\StoreHomeSection;
use App\Services\Store\StoreHomeSectionPublicService;
use App\Services\Store\StoreHomeSectionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StoreHomeSectionController extends Controller
{
    public function __construct(
        private readonly StoreHomeSectionService $sectionService,
        private readonly StoreHomeSectionPublicService $publicService,
    ) {}

    /**
     * Public endpoint returning enabled home sections with resolved books, categories, and media URLs.
     */
    public function publicIndex(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->publicService->getPublicHomeSections(),
        ]);
    }

    /**
     * Admin listing of all home page sections in configured order.
     */
    public function index(): JsonResponse
    {
        if (! Gate::any(['governorates.view', 'coupons.view'])) {
            throw new AuthorizationException;
        }

        return response()->json([
            'success' => true,
            'data' => $this->sectionService->listForAdmin(),
        ]);
    }

    /**
     * Create a new home page section.
     */
    public function store(StoreHomeSectionRequest $request): JsonResponse
    {
        $section = $this->sectionService->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => __('store.home_section_created'),
            'data' => $section,
        ], 201);
    }

    /**
     * Update an existing home page section.
     */
    public function update(UpdateHomeSectionRequest $request, StoreHomeSection $section): JsonResponse
    {
        $updated = $this->sectionService->update($section, $request->validated());

        return response()->json([
            'success' => true,
            'message' => __('store.home_section_updated'),
            'data' => $updated,
        ]);
    }

    /**
     * Quickly toggle section visibility.
     */
    public function toggle(Request $request, StoreHomeSection $section): JsonResponse
    {
        if (! Gate::any(['governorates.update', 'coupons.update'])) {
            throw new AuthorizationException;
        }

        $validated = $request->validate([
            'is_enabled' => ['required', 'boolean'],
        ]);

        $updated = $this->sectionService->toggleEnabled($section, (bool) $validated['is_enabled']);

        return response()->json([
            'success' => true,
            'message' => __('store.home_section_updated'),
            'data' => $updated,
        ]);
    }

    /**
     * Reorder home page sections by ordered ID array.
     */
    public function reorder(ReorderHomeSectionsRequest $request): JsonResponse
    {
        $this->sectionService->reorder($request->validated()['ids']);

        return response()->json([
            'success' => true,
            'message' => __('store.home_sections_reordered'),
            'data' => $this->sectionService->listForAdmin(),
        ]);
    }

    /**
     * Delete a home page section.
     */
    public function destroy(StoreHomeSection $section): JsonResponse
    {
        if (! Gate::any(['governorates.update', 'coupons.update'])) {
            throw new AuthorizationException;
        }

        $this->sectionService->delete($section);

        return response()->json([
            'success' => true,
            'message' => __('store.home_section_deleted'),
        ]);
    }
}
