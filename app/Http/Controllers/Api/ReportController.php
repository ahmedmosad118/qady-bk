<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFilterRequest;
use App\Services\Reports\ReportService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService,
    ) {}

    public function salesSummary(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reportService->salesSummary($request->validated()),
        ]);
    }

    public function shifts(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reportService->shifts($request->validated()),
        ]);
    }

    public function inventoryValuation(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reportService->inventoryValuation($request->validated()),
        ]);
    }

    public function trialBalance(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reportService->trialBalance($request->validated()),
        ]);
    }

    public function accountStatement(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reportService->accountStatement($request->validated()),
        ]);
    }

    public function aging(ReportFilterRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->reportService->aging($request->validated()),
        ]);
    }

    public function export(ReportFilterRequest $request, string $report): BinaryFileResponse|JsonResponse
    {
        if (! in_array($report, ReportService::SUPPORTED_REPORTS, true)) {
            return response()->json([
                'success' => false,
                'message' => __('validation.in', ['attribute' => 'report']),
            ], 404);
        }

        return $this->reportService->export($report, $request->validated());
    }
}
