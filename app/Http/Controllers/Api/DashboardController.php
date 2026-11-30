<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\DashboardRequest;
use App\Services\Dashboard\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardService $dashboardService,
    ) {}

    /**
     * Return unified operational and financial dashboard metrics.
     */
    public function index(DashboardRequest $request): JsonResponse
    {
        $data = $this->dashboardService->getDashboard($request->validated());

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
}
