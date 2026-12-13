<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Accounting\JournalEntryStatus;
use App\Models\Account;
use App\Services\Dashboard\DashboardDateRangeResolver;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

class AccountingReportService
{
    public function __construct(
        protected DashboardDateRangeResolver $dateRangeResolver,
    ) {}

    /**
     * Build Trial Balance report from posted journal entry lines.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getTrialBalance(array $filters): array
    {
        $range = $this->dateRangeResolver->resolve($filters);
        $fromDate = $range['from']->toDateString();
        $toDate = $range['to']->toDateString();
        $search = trim((string) ($filters['search'] ?? ''));
        $hideZero = filter_var($filters['hide_zero'] ?? true, FILTER_VALIDATE_BOOLEAN);

        $rows = Account::query()
            ->join('account_types', 'account_types.id', '=', 'accounts.account_type_id')
            ->leftJoin('journal_entry_lines', 'journal_entry_lines.account_id', '=', 'accounts.id')
            ->leftJoin('journal_entries', function ($join): void {
                $join->on('journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                    ->where('journal_entries.status', '=', JournalEntryStatus::Posted->value);
            })
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($inner) use ($search): void {
                    $inner->where('accounts.code', 'like', "%{$search}%")
                        ->orWhere('accounts.name', 'like', "%{$search}%");
                });
            })
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'account_types.name', 'account_types.code')
            ->orderBy('accounts.code')
            ->selectRaw(
                'accounts.id, accounts.code, accounts.name, '.
                'account_types.name as account_type_name, account_types.code as account_type_code, '.
                'COALESCE(SUM(CASE WHEN journal_entries.id IS NOT NULL AND DATE(journal_entries.entry_date) < ? THEN journal_entry_lines.debit ELSE 0 END), 0) as opening_debit, '.
                'COALESCE(SUM(CASE WHEN journal_entries.id IS NOT NULL AND DATE(journal_entries.entry_date) < ? THEN journal_entry_lines.credit ELSE 0 END), 0) as opening_credit, '.
                'COALESCE(SUM(CASE WHEN journal_entries.id IS NOT NULL AND DATE(journal_entries.entry_date) BETWEEN ? AND ? THEN journal_entry_lines.debit ELSE 0 END), 0) as period_debit, '.
                'COALESCE(SUM(CASE WHEN journal_entries.id IS NOT NULL AND DATE(journal_entries.entry_date) BETWEEN ? AND ? THEN journal_entry_lines.credit ELSE 0 END), 0) as period_credit',
                [$fromDate, $fromDate, $fromDate, $toDate, $fromDate, $toDate]
            )
            ->toBase()
            ->get();

        $items = [];
        $totals = [
            'opening_debit' => '0.00',
            'opening_credit' => '0.00',
            'period_debit' => '0.00',
            'period_credit' => '0.00',
            'closing_debit' => '0.00',
            'closing_credit' => '0.00',
        ];

        foreach ($rows as $row) {
            $openDebit = Decimal::fromNumeric($row->opening_debit ?? 0, Decimal::MONEY_SCALE);
            $openCredit = Decimal::fromNumeric($row->opening_credit ?? 0, Decimal::MONEY_SCALE);
            $periodDebit = Decimal::fromNumeric($row->period_debit ?? 0, Decimal::MONEY_SCALE);
            $periodCredit = Decimal::fromNumeric($row->period_credit ?? 0, Decimal::MONEY_SCALE);

            $openNet = Decimal::sub($openDebit, $openCredit, Decimal::MONEY_SCALE);
            $netOpenDebit = Decimal::comp($openNet, '0', Decimal::MONEY_SCALE) > 0 ? $openNet : '0.00';
            $netOpenCredit = Decimal::comp($openNet, '0', Decimal::MONEY_SCALE) < 0 ? Decimal::sub('0.00', $openNet, Decimal::MONEY_SCALE) : '0.00';

            $totalDebit = Decimal::add($netOpenDebit, $periodDebit, Decimal::MONEY_SCALE);
            $totalCredit = Decimal::add($netOpenCredit, $periodCredit, Decimal::MONEY_SCALE);
            $closingNet = Decimal::sub($totalDebit, $totalCredit, Decimal::MONEY_SCALE);
            $closeDebit = Decimal::comp($closingNet, '0', Decimal::MONEY_SCALE) > 0 ? $closingNet : '0.00';
            $closeCredit = Decimal::comp($closingNet, '0', Decimal::MONEY_SCALE) < 0 ? Decimal::sub('0.00', $closingNet, Decimal::MONEY_SCALE) : '0.00';

            if (
                $hideZero
                && Decimal::comp($netOpenDebit, '0', Decimal::MONEY_SCALE) === 0
                && Decimal::comp($netOpenCredit, '0', Decimal::MONEY_SCALE) === 0
                && Decimal::comp($periodDebit, '0', Decimal::MONEY_SCALE) === 0
                && Decimal::comp($periodCredit, '0', Decimal::MONEY_SCALE) === 0
            ) {
                continue;
            }

            $items[] = [
                'account_id' => (int) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'account_type_name' => (string) $row->account_type_name,
                'opening_debit' => $netOpenDebit,
                'opening_credit' => $netOpenCredit,
                'period_debit' => $periodDebit,
                'period_credit' => $periodCredit,
                'closing_debit' => $closeDebit,
                'closing_credit' => $closeCredit,
            ];

            $totals['opening_debit'] = Decimal::add($totals['opening_debit'], $netOpenDebit, Decimal::MONEY_SCALE);
            $totals['opening_credit'] = Decimal::add($totals['opening_credit'], $netOpenCredit, Decimal::MONEY_SCALE);
            $totals['period_debit'] = Decimal::add($totals['period_debit'], $periodDebit, Decimal::MONEY_SCALE);
            $totals['period_credit'] = Decimal::add($totals['period_credit'], $periodCredit, Decimal::MONEY_SCALE);
            $totals['closing_debit'] = Decimal::add($totals['closing_debit'], $closeDebit, Decimal::MONEY_SCALE);
            $totals['closing_credit'] = Decimal::add($totals['closing_credit'], $closeCredit, Decimal::MONEY_SCALE);
        }

        return [
            'period' => [
                'preset' => $range['preset'],
                'date_from' => $fromDate,
                'date_to' => $toDate,
            ],
            'summary' => $totals,
            'items' => $items,
            'meta' => [
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => max(count($items), 1),
                'total' => count($items),
            ],
        ];
    }

    /**
     * Build General Ledger / Account Statement with running balance for a specific account.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getAccountStatement(array $filters): array
    {
        $range = $this->dateRangeResolver->resolve($filters);
        $fromDate = $range['from']->toDateString();
        $toDate = $range['to']->toDateString();
        $accountId = ! empty($filters['account_id']) ? (int) $filters['account_id'] : null;

        if ($accountId === null) {
            return [
                'period' => ['preset' => $range['preset'], 'date_from' => $fromDate, 'date_to' => $toDate],
                'account' => null,
                'summary' => [
                    'opening_balance' => '0.00',
                    'total_debit' => '0.00',
                    'total_credit' => '0.00',
                    'closing_balance' => '0.00',
                ],
                'items' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 25, 'total' => 0],
            ];
        }

        $account = Account::query()->with('accountType:id,name,code')->find($accountId);
        if ($account === null) {
            return [
                'period' => ['preset' => $range['preset'], 'date_from' => $fromDate, 'date_to' => $toDate],
                'account' => null,
                'summary' => [
                    'opening_balance' => '0.00',
                    'total_debit' => '0.00',
                    'total_credit' => '0.00',
                    'closing_balance' => '0.00',
                ],
                'items' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 25, 'total' => 0],
            ];
        }

        $openingRaw = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entry_lines.account_id', $accountId)
            ->where('journal_entries.status', JournalEntryStatus::Posted->value)
            ->whereDate('journal_entries.entry_date', '<', $fromDate)
            ->selectRaw('COALESCE(SUM(journal_entry_lines.debit - journal_entry_lines.credit), 0) as opening_net')
            ->value('opening_net');

        $openingBalance = Decimal::fromNumeric($openingRaw ?? 0, Decimal::MONEY_SCALE);

        $lines = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->leftJoin('journals', 'journals.id', '=', 'journal_entries.journal_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'journal_entries.contact_id')
            ->where('journal_entry_lines.account_id', $accountId)
            ->where('journal_entries.status', JournalEntryStatus::Posted->value)
            ->whereDate('journal_entries.entry_date', '>=', $fromDate)
            ->whereDate('journal_entries.entry_date', '<=', $toDate)
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_entries.id')
            ->orderBy('journal_entry_lines.line_number')
            ->select([
                'journal_entry_lines.id',
                'journal_entries.entry_date',
                'journal_entries.entry_number',
                'journal_entries.reference',
                'journal_entries.description',
                'journal_entry_lines.label',
                'journal_entry_lines.debit',
                'journal_entry_lines.credit',
                'journals.name as journal_name',
                'contacts.name as contact_name',
            ])
            ->get();

        $running = $openingBalance;
        $totalDebit = '0.00';
        $totalCredit = '0.00';
        $allItems = [];

        foreach ($lines as $line) {
            $debit = Decimal::fromNumeric($line->debit ?? 0, Decimal::MONEY_SCALE);
            $credit = Decimal::fromNumeric($line->credit ?? 0, Decimal::MONEY_SCALE);
            $running = Decimal::add($running, Decimal::sub($debit, $credit, Decimal::MONEY_SCALE), Decimal::MONEY_SCALE);
            $totalDebit = Decimal::add($totalDebit, $debit, Decimal::MONEY_SCALE);
            $totalCredit = Decimal::add($totalCredit, $credit, Decimal::MONEY_SCALE);

            $allItems[] = [
                'id' => (int) $line->id,
                'entry_date' => (string) $line->entry_date,
                'entry_number' => (string) $line->entry_number,
                'reference' => (string) ($line->reference ?? ''),
                'journal_name' => (string) ($line->journal_name ?? '-'),
                'contact_name' => (string) ($line->contact_name ?? ''),
                'label' => (string) ($line->label ?: $line->description ?: '-'),
                'debit' => $debit,
                'credit' => $credit,
                'running_balance' => $running,
            ];
        }

        $perPage = min(max((int) ($filters['per_page'] ?? 50), 1), 200);
        $page = max((int) ($filters['page'] ?? 1), 1);
        $total = count($allItems);
        $lastPage = max((int) ceil($total / $perPage), 1);
        $currentPage = min($page, $lastPage);
        $pagedItems = array_slice($allItems, ($currentPage - 1) * $perPage, $perPage);

        return [
            'period' => [
                'preset' => $range['preset'],
                'date_from' => $fromDate,
                'date_to' => $toDate,
            ],
            'account' => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type_name' => $account->accountType?->name ?? '-',
            ],
            'summary' => [
                'opening_balance' => $openingBalance,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'closing_balance' => $running,
            ],
            'items' => $pagedItems,
            'all_items_count' => $total,
            'meta' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<int, array<string, mixed>>
     */
    public function getExportAccountStatementRows(array $filters): array
    {
        $filters['per_page'] = 200;
        $filters['page'] = 1;
        $first = $this->getAccountStatement($filters);
        $items = $first['items'];
        $lastPage = $first['meta']['last_page'];

        for ($p = 2; $p <= $lastPage; $p++) {
            $filters['page'] = $p;
            $next = $this->getAccountStatement($filters);
            array_push($items, ...$next['items']);
        }

        return $items;
    }
}
