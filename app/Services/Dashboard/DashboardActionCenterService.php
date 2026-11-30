<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\PosShift;
use App\Support\Decimal;

class DashboardActionCenterService
{
    /**
     * Build prioritized operational and financial alerts from already-computed summaries.
     *
     * @param  array<string, mixed>  $inventory
     * @param  array<string, mixed>  $financial
     * @return array<int, array<string, mixed>>
     */
    public function buildAlerts(array $inventory, array $financial): array
    {
        $alerts = [];
        $invSummary = $inventory['summary'];
        $payables = $financial['supplier_payables'];
        $pending = $financial['pending_documents'];

        if (($pending['unbalanced_journal_entries'] ?? 0) > 0) {
            $alerts[] = [
                'key' => 'unbalanced_journal_entries',
                'severity' => 'critical',
                'count' => (int) $pending['unbalanced_journal_entries'],
                'amount' => null,
                'route' => '/accounting/journal-entries',
            ];
        }

        if (($invSummary['out_of_stock_count'] ?? 0) > 0) {
            $alerts[] = [
                'key' => 'out_of_stock_products',
                'severity' => 'critical',
                'count' => (int) $invSummary['out_of_stock_count'],
                'amount' => null,
                'route' => '/inventory/stocks',
            ];
        }

        if (($payables['overdue_count'] ?? 0) > 0) {
            $alerts[] = [
                'key' => 'overdue_supplier_invoices',
                'severity' => 'critical',
                'count' => (int) $payables['overdue_count'],
                'amount' => $payables['overdue_total'],
                'route' => '/purchase-invoices',
            ];
        }

        if (($invSummary['low_stock_count'] ?? 0) > 0) {
            $alerts[] = [
                'key' => 'low_stock_products',
                'severity' => 'warning',
                'count' => (int) $invSummary['low_stock_count'],
                'amount' => null,
                'route' => '/inventory/stocks',
            ];
        }

        if (($payables['unpaid_count'] ?? 0) > 0 && ($payables['unpaid_count'] > ($payables['overdue_count'] ?? 0))) {
            $alerts[] = [
                'key' => 'unpaid_supplier_invoices',
                'severity' => 'warning',
                'count' => (int) $payables['unpaid_count'],
                'amount' => $payables['outstanding_total'],
                'route' => '/supplier-payments',
            ];
        }

        $arBalance = (string) ($financial['accounts_receivable'] ?? '0.00');
        if (Decimal::comp($arBalance, '0.00', Decimal::MONEY_SCALE) > 0) {
            $alerts[] = [
                'key' => 'outstanding_customer_receivables',
                'severity' => 'warning',
                'count' => null,
                'amount' => $arBalance,
                'route' => '/customer-receipts',
            ];
        }

        if (($pending['draft_journal_entries'] ?? 0) > 0) {
            $alerts[] = [
                'key' => 'draft_journal_entries',
                'severity' => 'info',
                'count' => (int) $pending['draft_journal_entries'],
                'amount' => null,
                'route' => '/accounting/journal-entries',
            ];
        }

        $draftOpsCount = (int) ($pending['draft_purchase_invoices'] ?? 0)
            + (int) ($pending['draft_expenses'] ?? 0)
            + (int) ($pending['draft_payments'] ?? 0)
            + (int) ($pending['pending_inventory_documents'] ?? 0);

        if ($draftOpsCount > 0) {
            $alerts[] = [
                'key' => 'draft_operational_documents',
                'severity' => 'info',
                'count' => $draftOpsCount,
                'amount' => null,
                'route' => '/purchase-invoices',
            ];
        }

        $openShiftsCount = PosShift::query()->open()->count();
        if ($openShiftsCount > 0) {
            $alerts[] = [
                'key' => 'open_pos_shifts',
                'severity' => 'info',
                'count' => $openShiftsCount,
                'amount' => null,
                'route' => '/pos/shifts',
            ];
        }

        return $alerts;
    }
}
