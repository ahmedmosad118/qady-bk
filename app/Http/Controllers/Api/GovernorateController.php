<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Governorate\StoreGovernorateRequest;
use App\Http\Requests\Governorate\UpdateGovernorateRequest;
use App\Models\Governorate;
use App\Services\GovernorateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GovernorateController extends Controller
{
    public function __construct(
        protected GovernorateService $governorateService,
    ) {}

    /**
     * Public storefront list of active governorates and shipping fees.
     */
    public function storeList(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->governorateService->listActiveForStore(),
        ]);
    }

    /**
     * Paginated list of governorates for ERP administration.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Governorate::class);

        $paginator = $this->governorateService->listPaginated($request->only(['search', 'is_active', 'per_page']));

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
     * Create a new governorate.
     */
    public function store(StoreGovernorateRequest $request): JsonResponse
    {
        $governorate = $this->governorateService->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => __('store.governorate_created'),
            'data' => $governorate,
        ], 201);
    }

    /**
     * Show a single governorate.
     */
    public function show(Governorate $governorate): JsonResponse
    {
        $this->authorize('view', $governorate);

        return response()->json([
            'success' => true,
            'data' => $governorate,
        ]);
    }

    /**
     * Update an existing governorate.
     */
    public function update(UpdateGovernorateRequest $request, Governorate $governorate): JsonResponse
    {
        $updated = $this->governorateService->update($governorate, $request->validated());

        return response()->json([
            'success' => true,
            'message' => __('store.governorate_updated'),
            'data' => $updated,
        ]);
    }

    /**
     * Soft-delete a governorate.
     */
    public function destroy(Governorate $governorate): JsonResponse
    {
        $this->authorize('delete', $governorate);

        $this->governorateService->delete($governorate);

        return response()->json([
            'success' => true,
            'message' => __('store.governorate_deleted'),
        ]);
    }
}
