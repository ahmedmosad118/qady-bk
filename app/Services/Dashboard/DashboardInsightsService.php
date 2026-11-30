<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Support\Decimal;

class DashboardInsightsService
{
    /**
     * Generate deterministic, data-backed business insights from dashboard metrics.
     *
     * @param  array<string, mixed>  $sales
     * @param  array<string, mixed>  $inventory
     * @param  array<string, mixed>  $financial
     * @return array<int, array<string, mixed>>
     */
    public function buildInsights(array $sales, array $inventory, array $financial): array
    {
        $insights = [];
        $kpis = $sales['kpis'];
        $invSummary = $inventory['summary'];

        // 1. Sales growth or decline insight
        if ($kpis['sales_growth_pct'] !== null) {
            $growth = (string) $kpis['sales_growth_pct'];
            if (Decimal::comp($growth, '5.00', Decimal::MONEY_SCALE) >= 0) {
                $insights[] = [
                    'key' => 'sales_growth_up',
                    'tone' => 'success',
                    'route' => '/invoices',
                    'params' => [
                        'growth' => $growth,
                        'current' => $kpis['net_sales'],
                        'previous' => $kpis['prev_net_sales'],
                    ],
                ];
            } elseif (Decimal::comp($growth, '-5.00', Decimal::MONEY_SCALE) <= 0) {
                $insights[] = [
                    'key' => 'sales_growth_down',
                    'tone' => 'warning',
                    'route' => '/invoices',
                    'params' => [
                        'growth' => ltrim($growth, '-'),
                        'current' => $kpis['net_sales'],
                        'previous' => $kpis['prev_net_sales'],
                    ],
                ];
            }
        }

        // 2. Estimated gross margin shift
        if ($kpis['gross_margin_delta_pts'] !== null && $kpis['gross_margin_pct'] !== null) {
            $delta = (string) $kpis['gross_margin_delta_pts'];
            if (Decimal::comp($delta, '-2.00', Decimal::MONEY_SCALE) <= 0) {
                $insights[] = [
                    'key' => 'gross_margin_declined',
                    'tone' => 'warning',
                    'route' => '/products',
                    'params' => [
                        'margin' => $kpis['gross_margin_pct'],
                        'prev_margin' => $kpis['prev_gross_margin_pct'],
                        'delta' => ltrim($delta, '-'),
                    ],
                ];
            } elseif (Decimal::comp($delta, '2.00', Decimal::MONEY_SCALE) >= 0) {
                $insights[] = [
                    'key' => 'gross_margin_improved',
                    'tone' => 'success',
                    'route' => '/products',
                    'params' => [
                        'margin' => $kpis['gross_margin_pct'],
                        'prev_margin' => $kpis['prev_gross_margin_pct'],
                        'delta' => $delta,
                    ],
                ];
            }
        }

        // 3. High-revenue but low-margin products
        $lowMarginProducts = $sales['low_margin_high_revenue_products'] ?? [];
        if ($lowMarginProducts !== []) {
            $topItem = $lowMarginProducts[0];
            $insights[] = [
                'key' => 'high_revenue_low_margin_product',
                'tone' => 'warning',
                'route' => '/products',
                'params' => [
                    'product_name' => $topItem['name'],
                    'revenue' => $topItem['net_revenue'],
                    'margin' => $topItem['estimated_margin_pct'],
                    'count' => count($lowMarginProducts),
                ],
            ];
        }

        // 4. Slow-moving inventory capital tied up
        if (($invSummary['slow_moving_count'] ?? 0) > 0 && Decimal::comp((string) ($invSummary['slow_moving_value'] ?? '0'), '0', Decimal::MONEY_SCALE) > 0) {
            $insights[] = [
                'key' => 'slow_moving_capital',
                'tone' => 'info',
                'route' => '/inventory/stocks',
                'params' => [
                    'count' => $invSummary['slow_moving_count'],
                    'value' => $invSummary['slow_moving_value'],
                    'days' => $invSummary['slow_moving_days'],
                ],
            ];
        }

        // 5. Purchase cost >= selling price anomaly
        if (($invSummary['negative_margin_products_count'] ?? 0) > 0) {
            $insights[] = [
                'key' => 'negative_margin_catalog',
                'tone' => 'danger',
                'route' => '/products',
                'params' => [
                    'count' => $invSummary['negative_margin_products_count'],
                ],
            ];
        }

        // 6. Supplier payables concentration
        $payables = $financial['supplier_payables'];
        if (($payables['overdue_count'] ?? 0) > 0) {
            $insights[] = [
                'key' => 'overdue_payables_risk',
                'tone' => 'danger',
                'route' => '/purchase-invoices',
                'params' => [
                    'count' => $payables['overdue_count'],
                    'amount' => $payables['overdue_total'],
                ],
            ];
        }

        return $insights;
    }
}
