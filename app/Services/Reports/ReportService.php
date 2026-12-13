<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportService
{
    public const SUPPORTED_REPORTS = [
        'sales-summary',
        'shifts',
        'inventory-valuation',
        'trial-balance',
        'account-statement',
        'aging',
    ];

    public function __construct(
        protected SalesReportService $salesReportService,
        protected ShiftsReportService $shiftsReportService,
        protected InventoryReportService $inventoryReportService,
        protected AccountingReportService $accountingReportService,
        protected AgingReportService $agingReportService,
        protected ReportExportService $reportExportService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function salesSummary(array $filters): array
    {
        return $this->salesReportService->getReport($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function shifts(array $filters): array
    {
        return $this->shiftsReportService->getReport($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function inventoryValuation(array $filters): array
    {
        return $this->inventoryReportService->getReport($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function trialBalance(array $filters): array
    {
        return $this->accountingReportService->getTrialBalance($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function accountStatement(array $filters): array
    {
        return $this->accountingReportService->getAccountStatement($filters);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function aging(array $filters): array
    {
        $result = $this->agingReportService->getReport($filters);
        unset($result['all_items']);

        return $result;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function export(string $report, array $filters): BinaryFileResponse
    {
        return $this->reportExportService->export($report, $filters);
    }
}
