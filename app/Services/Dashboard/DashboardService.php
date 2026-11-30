<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

class DashboardService
{
    public function __construct(
        protected DashboardDateRangeResolver $dateRangeResolver,
        protected DashboardSalesAnalyticsService $salesAnalyticsService,
        protected DashboardInventoryService $inventoryService,
        protected DashboardFinancialService $financialService,
        protected DashboardActionCenterService $actionCenterService,
        protected DashboardInsightsService $insightsService,
    ) {}

    /**
     * Assemble the unified executive dashboard payload.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getDashboard(array $filters): array
    {
        $range = $this->dateRangeResolver->resolve($filters);

        $sales = $this->salesAnalyticsService->getAnalytics($range);
        $inventory = $this->inventoryService->getInventoryOverview($range);
        $financial = $this->financialService->getFinancialOverview($range);
        $alerts = $this->actionCenterService->buildAlerts($inventory, $financial);
        $insights = $this->insightsService->buildInsights($sales, $inventory, $financial);

        return [
            'period' => [
                'preset' => $range['preset'],
                'date_from' => $range['from']->toDateString(),
                'date_to' => $range['to']->toDateString(),
                'prev_date_from' => $range['prev_from']->toDateString(),
                'prev_date_to' => $range['prev_to']->toDateString(),
                'days' => $range['days'],
            ],
            'sales' => $sales,
            'inventory' => $inventory,
            'financial' => $financial,
            'alerts' => $alerts,
            'insights' => $insights,
        ];
    }
}
