<template>
  <div class="space-y-5">
    <!-- Page Header (screen only) -->
    <PageHeader class="print:hidden" :title="$t('reports.title')" :subtitle="$t('reports.subtitle')">
      <template #actions>
        <div class="flex flex-wrap items-center gap-2 print:hidden">
          <button
            type="button"
            class="inline-flex h-10 items-center justify-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--card)] px-4 text-sm font-semibold text-[var(--text)] transition-colors hover:border-[var(--crimson)]/40 cursor-pointer"
            @click="handlePrint"
          >
            <Printer class="h-4 w-4 text-[var(--muted)]" aria-hidden="true" />
            <span>{{ $t('reports.print') }}</span>
          </button>
          <button
            type="button"
            :disabled="exporting || loading"
            class="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-[var(--crimson)] px-4 text-sm font-bold text-white shadow-sm transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-60 cursor-pointer"
            @click="handleExport"
          >
            <FileSpreadsheet class="h-4 w-4" aria-hidden="true" />
            <span>{{ exporting ? $t('reports.exporting') : $t('reports.exportExcel') }}</span>
          </button>
        </div>
      </template>
    </PageHeader>

    <!-- Print-Only Formal Report Header -->
    <div class="hidden border-b-2 border-[var(--crimson)] pb-3 print:block">
      <div class="flex items-center justify-between gap-4 text-[11px] font-semibold text-slate-600">
        <span>{{ $t('reports.printBrand') }}</span>
        <span>{{ $t('reports.printedAt') }}: {{ printedAtText }}</span>
      </div>
      <div class="mt-2 flex flex-wrap items-baseline justify-between gap-3">
        <h1 class="text-xl font-black tracking-tight text-slate-900">
          {{ activeReportTitle }}
        </h1>
        <p v-if="printFilterSummary.length > 0" class="text-xs font-medium text-slate-600">
          {{ printFilterSummary.join('  ·  ') }}
        </p>
      </div>
    </div>

    <!-- Report Tabs -->
    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6 print:hidden">
      <button
        v-for="tab in reportTabs"
        :key="tab.key"
        type="button"
        class="flex items-center gap-2.5 rounded-2xl border px-3.5 py-3 text-start transition-all cursor-pointer"
        :class="
          activeReport === tab.key
            ? 'border-[var(--crimson)] bg-[var(--crimson-soft)]/50 text-[var(--crimson)] shadow-sm'
            : 'border-[var(--border)] bg-[var(--card)] text-[var(--text)] hover:border-[var(--crimson)]/35'
        "
        @click="selectReport(tab.key)"
      >
        <component :is="tab.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
        <span class="truncate text-xs font-bold">{{ $t(tab.labelKey) }}</span>
      </button>
    </div>

    <!-- Filters Bar -->
    <div class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4 print:hidden">
      <div class="flex flex-wrap items-end gap-3">
        <!-- Date Preset (hidden for inventory-valuation) -->
        <template v-if="activeReport !== 'inventory-valuation' && activeReport !== 'aging'">
          <div class="min-w-[165px]">
            <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('reports.period') }}</label>
            <SearchableSelect
              v-model="filters.preset"
              :options="presetOptions"
              :clearable="false"
              :show-search-always="false"
              @update:modelValue="onPresetChange"
            />
          </div>

          <template v-if="filters.preset === 'custom'">
            <div>
              <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('reports.dateFrom') }}</label>
              <input
                v-model="filters.date_from"
                type="date"
                class="h-10 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
                @change="loadReport(1)"
              />
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('reports.dateTo') }}</label>
              <input
                v-model="filters.date_to"
                type="date"
                class="h-10 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
                @change="loadReport(1)"
              />
            </div>
          </template>
        </template>

        <!-- Aging As-Of Date -->
        <div v-if="activeReport === 'aging'">
          <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('reports.asOfDate') }}</label>
          <input
            v-model="filters.date_to"
            type="date"
            class="h-10 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
            @change="loadReport(1)"
          />
        </div>

        <!-- Sales Group By -->
        <div v-if="activeReport === 'sales-summary'" class="min-w-[190px]">
          <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('reports.groupBy') }}</label>
          <SearchableSelect
            v-model="filters.group_by"
            :options="groupByOptions"
            :clearable="false"
            :show-search-always="false"
            @update:modelValue="loadReport(1)"
          />
        </div>

        <!-- Shifts Status -->
        <div v-if="activeReport === 'shifts'" class="min-w-[150px]">
          <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('reports.status') }}</label>
          <SearchableSelect
            v-model="filters.status"
            :options="shiftStatusOptions"
            :clearable="false"
            :show-search-always="false"
            @update:modelValue="loadReport(1)"
          />
        </div>

        <!-- Inventory Filters -->
        <template v-if="activeReport === 'inventory-valuation'">
          <div class="min-w-[180px]">
            <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('reports.warehouse') }}</label>
            <SearchableSelect
              v-model="filters.warehouse_id"
              :fetch-options="warehouseFetcher"
              :placeholder="$t('common.all')"
              :clearable="true"
              @update:modelValue="loadReport(1)"
            />
          </div>
          <div class="min-w-[165px]">
            <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('reports.stockStatus') }}</label>
            <SearchableSelect
              v-model="filters.stock_status"
              :options="stockStatusOptions"
              :clearable="false"
              :show-search-always="false"
              @update:modelValue="loadReport(1)"
            />
          </div>
        </template>

        <!-- Account Statement Account Selector -->
        <div v-if="activeReport === 'account-statement'" class="min-w-[260px] flex-1">
          <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('reports.selectAccount') }}</label>
          <SearchableSelect
            v-model="filters.account_id"
            :fetch-options="accountFetcher"
            :placeholder="$t('reports.selectAccountPlaceholder')"
            :clearable="true"
            @update:modelValue="loadReport(1)"
          />
        </div>

        <!-- Search Input -->
        <div v-if="activeReport !== 'account-statement'" class="min-w-[200px] flex-1">
          <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('common.search') }}</label>
          <input
            v-model="filters.search"
            type="text"
            :placeholder="$t('reports.searchPlaceholder')"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
            @input="debouncedLoad"
          />
        </div>
      </div>
    </div>

    <!-- Summary Strip -->
    <div v-if="summaryCards.length > 0" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 print:grid-flow-col print:auto-cols-fr print:gap-2">
      <div
        v-for="card in summaryCards"
        :key="card.label"
        class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4 print:rounded-lg print:border-slate-300 print:bg-slate-50/70 print:p-2.5"
      >
        <p class="text-xs font-semibold text-[var(--muted)] print:text-[10px] print:text-slate-600">{{ card.label }}</p>
        <p class="mt-1.5 text-lg font-extrabold text-[var(--text)] print:mt-1 print:text-sm print:text-slate-900">{{ card.value }}</p>
      </div>
    </div>

    <!-- Report DataTable -->
    <DataTable
      :items="items"
      :loading="loading"
      :error="error"
      :colspan="tableColspan"
      :meta="meta"
      :per-page="perPage"
      :empty-title="emptyTitle"
      :empty-subtitle="emptySubtitle"
      @update:per-page="perPage = $event"
      @change-per-page="loadReport(1)"
      @change-page="loadReport"
      @retry="loadReport(meta.current_page)"
    >
      <template #head>
        <!-- Sales Summary Head -->
        <tr v-if="activeReport === 'sales-summary'">
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.item') }}</th>
          <th class="px-4 py-3 text-center">{{ $t('reports.columns.invoices') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.qtySold') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.gross') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.discount') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.net') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.estProfit') }}</th>
        </tr>

        <!-- Shifts Head -->
        <tr v-else-if="activeReport === 'shifts'">
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.shiftNumber') }}</th>
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.cashier') }}</th>
          <th class="px-4 py-3 text-center">{{ $t('reports.columns.status') }}</th>
          <th class="px-4 py-3 text-center">{{ $t('reports.columns.invoices') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.salesTotal') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.expectedCash') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.actualCash') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.variance') }}</th>
        </tr>

        <!-- Inventory Valuation Head -->
        <tr v-else-if="activeReport === 'inventory-valuation'">
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.book') }}</th>
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.category') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.quantity') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.costPrice') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.costValue') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.retailValue') }}</th>
          <th class="px-4 py-3 text-center">{{ $t('reports.columns.status') }}</th>
        </tr>

        <!-- Trial Balance Head -->
        <tr v-else-if="activeReport === 'trial-balance'">
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.code') }}</th>
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.account') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.openingDebit') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.openingCredit') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.periodDebit') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.periodCredit') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.closingDebit') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.closingCredit') }}</th>
        </tr>

        <!-- Account Statement Head -->
        <tr v-else-if="activeReport === 'account-statement'">
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.date') }}</th>
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.entryNumber') }}</th>
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.description') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.debit') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.credit') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.balance') }}</th>
        </tr>

        <!-- Aging Head -->
        <tr v-else>
          <th class="px-4 py-3 text-start">{{ $t('reports.columns.supplier') }}</th>
          <th class="px-4 py-3 text-center">{{ $t('reports.columns.invoices') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.current') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.days1_30') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.days31_60') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.days61_90') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.days90Plus') }}</th>
          <th class="px-4 py-3 text-end">{{ $t('reports.columns.totalOutstanding') }}</th>
        </tr>
      </template>

      <template #row="{ item }">
        <!-- Sales Summary Row -->
        <template v-if="activeReport === 'sales-summary'">
          <td class="px-4 py-3 text-start">
            <div class="font-bold text-[var(--text)]">{{ item.label }}</div>
            <div v-if="item.secondary_label" class="text-xs text-[var(--muted)]">{{ item.secondary_label }}</div>
          </td>
          <td class="px-4 py-3 text-center font-semibold">{{ item.invoices_count }}</td>
          <td class="px-4 py-3 text-end">{{ item.qty_sold !== null ? formatQuantity(item.qty_sold) : '—' }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.gross_amount) }}</td>
          <td class="px-4 py-3 text-end text-[var(--muted)]">{{ formatMoney(item.discount_amount) }}</td>
          <td class="px-4 py-3 text-end font-bold text-[var(--text)]">{{ formatMoney(item.net_amount) }}</td>
          <td class="px-4 py-3 text-end font-semibold text-emerald-600 dark:text-emerald-400">
            {{ item.estimated_profit !== null ? formatMoney(item.estimated_profit) : '—' }}
          </td>
        </template>

        <!-- Shifts Row -->
        <template v-else-if="activeReport === 'shifts'">
          <td class="px-4 py-3 text-start font-bold text-[var(--text)]">{{ item.shift_number }}</td>
          <td class="px-4 py-3 text-start">{{ item.cashier_name }}</td>
          <td class="px-4 py-3 text-center">
            <span
              class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-bold"
              :class="item.status === 'open' ? 'bg-amber-500/15 text-amber-600' : 'bg-emerald-500/15 text-emerald-600'"
            >
              {{ $t(`reports.shiftStatuses.${item.status}`) }}
            </span>
          </td>
          <td class="px-4 py-3 text-center">{{ item.sales_count }}</td>
          <td class="px-4 py-3 text-end font-bold">{{ formatMoney(item.sales_total) }}</td>
          <td class="px-4 py-3 text-end">{{ item.expected_cash !== null ? formatMoney(item.expected_cash) : '—' }}</td>
          <td class="px-4 py-3 text-end">{{ item.actual_cash !== null ? formatMoney(item.actual_cash) : '—' }}</td>
          <td class="px-4 py-3 text-end font-bold" :class="Number(item.difference || 0) < 0 ? 'text-[var(--crimson)]' : 'text-[var(--text)]'">
            {{ item.difference !== null ? formatMoney(item.difference) : '—' }}
          </td>
        </template>

        <!-- Inventory Valuation Row -->
        <template v-else-if="activeReport === 'inventory-valuation'">
          <td class="px-4 py-3 text-start">
            <div class="font-bold text-[var(--text)]">{{ item.name }}</div>
            <div v-if="item.author" class="text-xs text-[var(--muted)]">{{ item.author }}</div>
          </td>
          <td class="px-4 py-3 text-start text-[var(--muted)]">{{ item.category_name }}</td>
          <td class="px-4 py-3 text-end font-bold">{{ formatQuantity(item.quantity) }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.purchase_price) }}</td>
          <td class="px-4 py-3 text-end font-semibold">{{ formatMoney(item.cost_value) }}</td>
          <td class="px-4 py-3 text-end font-bold text-[var(--text)]">{{ formatMoney(item.retail_value) }}</td>
          <td class="px-4 py-3 text-center">
            <span
              class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-bold"
              :class="{
                'bg-emerald-500/15 text-emerald-600': item.stock_status === 'in_stock',
                'bg-amber-500/15 text-amber-600': item.stock_status === 'low_stock',
                'bg-rose-500/15 text-rose-600': item.stock_status === 'out_of_stock',
              }"
            >
              {{ $t(`reports.stockStatuses.${item.stock_status}`) }}
            </span>
          </td>
        </template>

        <!-- Trial Balance Row -->
        <template v-else-if="activeReport === 'trial-balance'">
          <td class="px-4 py-3 text-start font-mono text-xs font-bold text-[var(--text)]">{{ item.code }}</td>
          <td class="px-4 py-3 text-start font-semibold text-[var(--text)]">{{ item.name }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.opening_debit) }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.opening_credit) }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.period_debit) }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.period_credit) }}</td>
          <td class="px-4 py-3 text-end font-bold">{{ formatMoney(item.closing_debit) }}</td>
          <td class="px-4 py-3 text-end font-bold">{{ formatMoney(item.closing_credit) }}</td>
        </template>

        <!-- Account Statement Row -->
        <template v-else-if="activeReport === 'account-statement'">
          <td class="px-4 py-3 text-start">{{ formatDate(item.entry_date) }}</td>
          <td class="px-4 py-3 text-start font-bold text-[var(--text)]">{{ item.entry_number }}</td>
          <td class="px-4 py-3 text-start">{{ item.label }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.debit) }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.credit) }}</td>
          <td class="px-4 py-3 text-end font-bold text-[var(--text)]">{{ formatMoney(item.running_balance) }}</td>
        </template>

        <!-- Aging Row -->
        <template v-else>
          <td class="px-4 py-3 text-start font-bold text-[var(--text)]">{{ item.supplier_name }}</td>
          <td class="px-4 py-3 text-center">{{ item.invoices_count }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.current) }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.days_1_30) }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.days_31_60) }}</td>
          <td class="px-4 py-3 text-end">{{ formatMoney(item.days_61_90) }}</td>
          <td class="px-4 py-3 text-end font-semibold text-[var(--crimson)]">{{ formatMoney(item.days_90_plus) }}</td>
          <td class="px-4 py-3 text-end font-extrabold text-[var(--text)]">{{ formatMoney(item.total_outstanding) }}</td>
        </template>
      </template>
    </DataTable>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  BookOpen,
  Boxes,
  Clock,
  FileSpreadsheet,
  FileText,
  Landmark,
  Printer,
  Scale,
} from 'lucide-vue-next';
import PageHeader from '../../components/ui/PageHeader.vue';
import DataTable from '../../components/ui/DataTable.vue';
import SearchableSelect from '../../components/common/SearchableSelect.vue';
import { exportReportExcel, fetchReport } from '../../services/reportsApi';
import { createPaginatedFetcher } from '../../utils/selectFetchers';
import { formatMoney, formatQuantity } from '../../utils/format';
import { formatDate } from '../../utils/date';
import { extractApiError } from '../../utils/apiError';

const { t, locale } = useI18n();

const reportTabs = [
  { key: 'sales-summary', labelKey: 'reports.tabs.salesSummary', icon: BookOpen },
  { key: 'shifts', labelKey: 'reports.tabs.shifts', icon: Clock },
  { key: 'inventory-valuation', labelKey: 'reports.tabs.inventoryValuation', icon: Boxes },
  { key: 'trial-balance', labelKey: 'reports.tabs.trialBalance', icon: Scale },
  { key: 'account-statement', labelKey: 'reports.tabs.accountStatement', icon: FileText },
  { key: 'aging', labelKey: 'reports.tabs.aging', icon: Landmark },
];

const activeReport = ref('sales-summary');
const loading = ref(false);
const exporting = ref(false);
const error = ref('');
const items = ref([]);
const summary = ref({});
const perPage = ref(20);
const meta = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0 });

const filters = reactive({
  preset: 'this_month',
  date_from: '',
  date_to: '',
  group_by: 'book',
  status: 'all',
  warehouse_id: null,
  stock_status: 'all',
  account_id: null,
  search: '',
});

const warehouseFetcher = createPaginatedFetcher('/warehouses', {}, (w) => ({
  value: w.id,
  label: w.name,
}));

const accountFetcher = createPaginatedFetcher('/accounting/accounts', { is_active: 1 }, (a) => ({
  value: a.id,
  label: `${a.code} — ${a.name}`,
}));

const presetOptions = computed(() => [
  { value: 'today', label: t('reports.presets.today') },
  { value: 'yesterday', label: t('reports.presets.yesterday') },
  { value: 'this_week', label: t('reports.presets.this_week') },
  { value: 'this_month', label: t('reports.presets.this_month') },
  { value: 'previous_month', label: t('reports.presets.previous_month') },
  { value: 'custom', label: t('reports.presets.custom') },
]);

const groupByOptions = computed(() => [
  { value: 'book', label: t('reports.groupOptions.book') },
  { value: 'author', label: t('reports.groupOptions.author') },
  { value: 'publisher', label: t('reports.groupOptions.publisher') },
  { value: 'category', label: t('reports.groupOptions.category') },
  { value: 'cashier', label: t('reports.groupOptions.cashier') },
  { value: 'payment_method', label: t('reports.groupOptions.payment_method') },
]);

const shiftStatusOptions = computed(() => [
  { value: 'all', label: t('common.all') },
  { value: 'open', label: t('reports.shiftStatuses.open') },
  { value: 'closed', label: t('reports.shiftStatuses.closed') },
]);

const stockStatusOptions = computed(() => [
  { value: 'all', label: t('common.all') },
  { value: 'in_stock', label: t('reports.stockStatuses.in_stock') },
  { value: 'low_stock', label: t('reports.stockStatuses.low_stock') },
  { value: 'out_of_stock', label: t('reports.stockStatuses.out_of_stock') },
]);

const tableColspan = computed(() => {
  const map = {
    'sales-summary': 7,
    shifts: 8,
    'inventory-valuation': 7,
    'trial-balance': 8,
    'account-statement': 6,
    aging: 8,
  };
  return map[activeReport.value] || 7;
});

const emptyTitle = computed(() => {
  if (activeReport.value === 'account-statement' && !filters.account_id) {
    return t('reports.selectAccountPrompt');
  }
  return t('common.noData');
});

const emptySubtitle = computed(() => {
  if (activeReport.value === 'account-statement' && !filters.account_id) {
    return t('reports.selectAccountPromptDesc');
  }
  return t('common.noDataDesc');
});

const summaryCards = computed(() => {
  const s = summary.value || {};
  if (activeReport.value === 'sales-summary') {
    return [
      { label: t('reports.summary.invoicesCount'), value: s.sales_count ?? 0 },
      { label: t('reports.summary.grossSales'), value: formatMoney(s.gross_sales) },
      { label: t('reports.summary.returns'), value: formatMoney(s.total_returns) },
      { label: t('reports.summary.netSales'), value: formatMoney(s.net_sales) },
      { label: t('reports.summary.estProfit'), value: formatMoney(s.estimated_profit) },
    ];
  }
  if (activeReport.value === 'shifts') {
    return [
      { label: t('reports.summary.shiftsCount'), value: s.shifts_count ?? 0 },
      { label: t('reports.summary.openShifts'), value: s.open_count ?? 0 },
      { label: t('reports.summary.totalExpected'), value: formatMoney(s.total_expected) },
      { label: t('reports.summary.totalActual'), value: formatMoney(s.total_actual) },
      { label: t('reports.summary.totalVariance'), value: formatMoney(s.total_difference) },
    ];
  }
  if (activeReport.value === 'inventory-valuation') {
    return [
      { label: t('reports.summary.productsCount'), value: s.products_count ?? 0 },
      { label: t('reports.summary.totalQty'), value: formatQuantity(s.total_quantity) },
      { label: t('reports.summary.costValue'), value: formatMoney(s.total_cost_value) },
      { label: t('reports.summary.retailValue'), value: formatMoney(s.total_retail_value) },
      { label: t('reports.summary.outOfStock'), value: s.out_of_stock_count ?? 0 },
    ];
  }
  if (activeReport.value === 'trial-balance') {
    return [
      { label: t('reports.summary.periodDebit'), value: formatMoney(s.period_debit) },
      { label: t('reports.summary.periodCredit'), value: formatMoney(s.period_credit) },
      { label: t('reports.summary.closingDebit'), value: formatMoney(s.closing_debit) },
      { label: t('reports.summary.closingCredit'), value: formatMoney(s.closing_credit) },
    ];
  }
  if (activeReport.value === 'account-statement' && filters.account_id) {
    return [
      { label: t('reports.summary.openingBalance'), value: formatMoney(s.opening_balance) },
      { label: t('reports.summary.totalDebit'), value: formatMoney(s.total_debit) },
      { label: t('reports.summary.totalCredit'), value: formatMoney(s.total_credit) },
      { label: t('reports.summary.closingBalance'), value: formatMoney(s.closing_balance) },
    ];
  }
  if (activeReport.value === 'aging') {
    return [
      { label: t('reports.summary.suppliersCount'), value: s.suppliers_count ?? 0 },
      { label: t('reports.summary.current'), value: formatMoney(s.current) },
      { label: t('reports.summary.overdue1_60'), value: formatMoney(Number(s.days_1_30 || 0) + Number(s.days_31_60 || 0)) },
      { label: t('reports.summary.overdue61Plus'), value: formatMoney(Number(s.days_61_90 || 0) + Number(s.days_90_plus || 0)) },
      { label: t('reports.summary.totalOutstanding'), value: formatMoney(s.total_outstanding) },
    ];
  }
  return [];
});

let searchTimer = null;
const debouncedLoad = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => loadReport(1), 300);
};

const buildQueryParams = (page = 1) => {
  const params = {
    page,
    per_page: perPage.value,
    preset: filters.preset,
  };
  if (filters.preset === 'custom' && filters.date_from && filters.date_to) {
    params.date_from = filters.date_from;
    params.date_to = filters.date_to;
  }
  if (activeReport.value === 'aging' && filters.date_to) {
    params.date_to = filters.date_to;
  }
  if (filters.search?.trim()) {
    params.search = filters.search.trim();
  }
  if (activeReport.value === 'sales-summary') {
    params.group_by = filters.group_by;
  } else if (activeReport.value === 'shifts') {
    params.status = filters.status;
  } else if (activeReport.value === 'inventory-valuation') {
    if (filters.warehouse_id) params.warehouse_id = filters.warehouse_id;
    params.stock_status = filters.stock_status;
  } else if (activeReport.value === 'account-statement' && filters.account_id) {
    params.account_id = filters.account_id;
  }
  return params;
};

let abortController = null;
const loadReport = async (page = 1) => {
  if (abortController) {
    abortController.abort();
  }
  abortController = new AbortController();

  loading.value = true;
  error.value = '';
  try {
    const res = await fetchReport(activeReport.value, buildQueryParams(page), abortController.signal);
    const data = res?.data || {};
    items.value = Array.isArray(data.items) ? data.items : [];
    summary.value = data.summary || {};
    if (data.meta) {
      meta.value = data.meta;
    }
  } catch (err) {
    if (err?.code === 'ERR_CANCELED') return;
    error.value = extractApiError(err, t('common.loadError'));
  } finally {
    loading.value = false;
  }
};

const selectReport = (key) => {
  activeReport.value = key;
  items.value = [];
  summary.value = {};
  loadReport(1);
};

const onPresetChange = () => {
  if (filters.preset !== 'custom') {
    loadReport(1);
  }
};

const handleExport = async () => {
  exporting.value = true;
  try {
    await exportReportExcel(activeReport.value, buildQueryParams(1));
  } finally {
    exporting.value = false;
  }
};

const activeReportTitle = computed(() => {
  const tab = reportTabs.find((item) => item.key === activeReport.value);
  return tab ? t(tab.labelKey) : t('reports.title');
});

const printedAt = ref(new Date());
const printedAtText = computed(() => {
  const loc = locale.value === 'ar' ? 'ar-EG' : 'en-US';
  return printedAt.value.toLocaleString(loc, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
});

const printFilterSummary = computed(() => {
  const parts = [];
  if (activeReport.value !== 'inventory-valuation' && activeReport.value !== 'aging') {
    if (filters.preset === 'custom' && filters.date_from && filters.date_to) {
      parts.push(`${t('reports.period')}: ${filters.date_from} — ${filters.date_to}`);
    } else {
      parts.push(`${t('reports.period')}: ${t(`reports.presets.${filters.preset}`)}`);
    }
  }
  if (activeReport.value === 'aging' && filters.date_to) {
    parts.push(`${t('reports.asOfDate')}: ${filters.date_to}`);
  }
  if (activeReport.value === 'sales-summary') {
    parts.push(`${t('reports.groupBy')}: ${t(`reports.groupOptions.${filters.group_by}`)}`);
  } else if (activeReport.value === 'shifts') {
    const statusLabel = filters.status === 'all' ? t('common.all') : t(`reports.shiftStatuses.${filters.status}`);
    parts.push(`${t('reports.status')}: ${statusLabel}`);
  } else if (activeReport.value === 'inventory-valuation') {
    const stockLabel = filters.stock_status === 'all' ? t('common.all') : t(`reports.stockStatuses.${filters.stock_status}`);
    parts.push(`${t('reports.stockStatus')}: ${stockLabel}`);
  }
  if (activeReport.value !== 'account-statement' && filters.search?.trim()) {
    parts.push(`${t('common.search')}: ${filters.search.trim()}`);
  }
  return parts;
});

const handlePrint = () => {
  printedAt.value = new Date();
  const prevTitle = document.title;
  document.title = activeReportTitle.value;
  const restore = () => {
    document.title = prevTitle;
    window.removeEventListener('afterprint', restore);
  };
  window.addEventListener('afterprint', restore);
  window.print();
};

onMounted(() => {
  loadReport(1);
});
</script>
