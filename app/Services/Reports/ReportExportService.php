<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Services\Excel\Support\ExcelReportExport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportExportService
{
    public function __construct(
        protected SalesReportService $salesReportService,
        protected ShiftsReportService $shiftsReportService,
        protected InventoryReportService $inventoryReportService,
        protected AccountingReportService $accountingReportService,
        protected AgingReportService $agingReportService,
    ) {}

    /**
     * Export the requested report to an Excel (.xlsx) download.
     *
     * @param  array<string, mixed>  $filters
     */
    public function export(string $report, array $filters): BinaryFileResponse
    {
        $locale = in_array($filters['locale'] ?? 'ar', ['ar', 'en'], true)
            ? (string) $filters['locale']
            : 'ar';

        $definition = match ($report) {
            'sales-summary' => $this->buildSalesExport($filters, $locale),
            'shifts' => $this->buildShiftsExport($filters, $locale),
            'inventory-valuation' => $this->buildInventoryExport($filters, $locale),
            'trial-balance' => $this->buildTrialBalanceExport($filters, $locale),
            'account-statement' => $this->buildAccountStatementExport($filters, $locale),
            'aging' => $this->buildAgingExport($filters, $locale),
        };

        $date = now()->format('Y-m-d');
        $filename = "qady_report_{$report}_{$date}.xlsx";

        return Excel::download(
            new ExcelReportExport(
                $definition['title'],
                $definition['headings'],
                collect($definition['rows']),
                $locale,
            ),
            $filename,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: Collection<int, array<int, mixed>>|array<int, array<int, mixed>>}
     */
    private function buildSalesExport(array $filters, string $locale): array
    {
        $data = $this->salesReportService->getExportRows($filters);
        $isAr = $locale === 'ar';

        $headings = $isAr
            ? ['البند', 'التفاصيل', 'عدد الفواتير', 'الكمية المباعة', 'الإجمالي', 'الخصم', 'الصافي', 'التكلفة التقديرية', 'الربح التقديري', 'الهامش %']
            : ['Item', 'Details', 'Invoices', 'Qty Sold', 'Gross', 'Discount', 'Net', 'Est. Cost', 'Est. Profit', 'Margin %'];

        $rows = array_map(static fn (array $r): array => [
            $r['label'],
            $r['secondary_label'],
            $r['invoices_count'],
            $r['qty_sold'] ?? '-',
            $r['gross_amount'],
            $r['discount_amount'],
            $r['net_amount'],
            $r['estimated_cost'] ?? '-',
            $r['estimated_profit'] ?? '-',
            $r['margin_pct'] !== null ? "{$r['margin_pct']}%" : '-',
        ], $data['rows']);

        return [
            'title' => $isAr ? 'تقرير المبيعات' : 'Sales Report',
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: array<int, array<int, mixed>>}
     */
    private function buildShiftsExport(array $filters, string $locale): array
    {
        $rowsData = $this->shiftsReportService->getExportRows($filters);
        $isAr = $locale === 'ar';

        $headings = $isAr
            ? ['رقم الوردية', 'الحالة', 'الكاشير', 'عدد الفواتير', 'إجمالي المبيعات', 'الرصيد الافتتاحي', 'النقدية المتوقعة', 'النقدية الفعلية', 'الفرق']
            : ['Shift #', 'Status', 'Cashier', 'Invoices', 'Sales Total', 'Opening', 'Expected Cash', 'Actual Cash', 'Variance'];

        $rows = array_map(static fn (array $r): array => [
            $r['shift_number'],
            $r['status'],
            $r['cashier_name'],
            $r['sales_count'],
            $r['sales_total'],
            $r['opening_balance'],
            $r['expected_cash'] ?? '-',
            $r['actual_cash'] ?? '-',
            $r['difference'] ?? '-',
        ], $rowsData);

        return [
            'title' => $isAr ? 'تقرير الورديات' : 'POS Shifts Report',
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: array<int, array<int, mixed>>}
     */
    private function buildInventoryExport(array $filters, string $locale): array
    {
        $rowsData = $this->inventoryReportService->getExportRows($filters);
        $isAr = $locale === 'ar';

        $headings = $isAr
            ? ['الكتاب / المنتج', 'الباركود', 'المؤلف', 'التصنيف', 'الكمية', 'سعر الشراء', 'سعر البيع', 'قيمة التكلفة', 'القيمة البيعية', 'الربح المتوقع', 'الحالة']
            : ['Product', 'Barcode', 'Author', 'Category', 'Quantity', 'Cost Price', 'Selling Price', 'Cost Value', 'Retail Value', 'Potential Profit', 'Status'];

        $rows = array_map(static fn (array $r): array => [
            $r['name'],
            $r['barcode'],
            $r['author'],
            $r['category_name'],
            $r['quantity'],
            $r['purchase_price'],
            $r['selling_price'],
            $r['cost_value'],
            $r['retail_value'],
            $r['potential_profit'],
            $r['stock_status'],
        ], $rowsData);

        return [
            'title' => $isAr ? 'تقييم المخزون' : 'Inventory Valuation',
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: array<int, array<int, mixed>>}
     */
    private function buildTrialBalanceExport(array $filters, string $locale): array
    {
        $data = $this->accountingReportService->getTrialBalance($filters);
        $isAr = $locale === 'ar';

        $headings = $isAr
            ? ['كود الحساب', 'اسم الحساب', 'النوع', 'أول المدة مدين', 'أول المدة دائن', 'حركة مدين', 'حركة دائن', 'آخر المدة مدين', 'آخر المدة دائن']
            : ['Code', 'Account', 'Type', 'Opening Debit', 'Opening Credit', 'Period Debit', 'Period Credit', 'Closing Debit', 'Closing Credit'];

        $rows = array_map(static fn (array $r): array => [
            $r['code'],
            $r['name'],
            $r['account_type_name'],
            $r['opening_debit'],
            $r['opening_credit'],
            $r['period_debit'],
            $r['period_credit'],
            $r['closing_debit'],
            $r['closing_credit'],
        ], $data['items']);

        return [
            'title' => $isAr ? 'ميزان المراجعة' : 'Trial Balance',
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: array<int, array<int, mixed>>}
     */
    private function buildAccountStatementExport(array $filters, string $locale): array
    {
        $rowsData = $this->accountingReportService->getExportAccountStatementRows($filters);
        $isAr = $locale === 'ar';

        $headings = $isAr
            ? ['التاريخ', 'رقم القيد', 'المرجع', 'اليومية', 'البيان', 'مدين', 'دائن', 'الرصيد']
            : ['Date', 'Entry #', 'Reference', 'Journal', 'Description', 'Debit', 'Credit', 'Balance'];

        $rows = array_map(static fn (array $r): array => [
            $r['entry_date'],
            $r['entry_number'],
            $r['reference'],
            $r['journal_name'],
            $r['label'],
            $r['debit'],
            $r['credit'],
            $r['running_balance'],
        ], $rowsData);

        return [
            'title' => $isAr ? 'كشف حساب' : 'Account Statement',
            'headings' => $headings,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headings: list<string>, rows: array<int, array<int, mixed>>}
     */
    private function buildAgingExport(array $filters, string $locale): array
    {
        $data = $this->agingReportService->getReport($filters);
        $isAr = $locale === 'ar';

        $headings = $isAr
            ? ['المورد', 'الهاتف', 'عدد الفواتير', 'غير مستحق', '1-30 يوم', '31-60 يوم', '61-90 يوم', '+90 يوم', 'إجمالي المستحق']
            : ['Supplier', 'Phone', 'Invoices', 'Current', '1-30 Days', '31-60 Days', '61-90 Days', '90+ Days', 'Total Outstanding'];

        $rows = array_map(static fn (array $r): array => [
            $r['supplier_name'],
            $r['supplier_phone'],
            $r['invoices_count'],
            $r['current'],
            $r['days_1_30'],
            $r['days_31_60'],
            $r['days_61_90'],
            $r['days_90_plus'],
            $r['total_outstanding'],
        ], $data['all_items']);

        return [
            'title' => $isAr ? 'أعمار الديون' : 'Payables Aging',
            'headings' => $headings,
            'rows' => $rows,
        ];
    }
}
