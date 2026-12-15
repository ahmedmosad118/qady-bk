<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Services\Store\StoreShippingReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShippingCollectionReportController extends Controller
{
    public function __construct(
        private readonly StoreShippingReportService $reportService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $report = $this->reportService->summary(
            $request->only(['shipping_company_id', 'collection_status', 'date_from', 'date_to'])
        );

        return response()->json([
            'success' => true,
            'data' => $report,
        ]);
    }
}
