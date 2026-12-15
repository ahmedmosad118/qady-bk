<template>
  <div class="space-y-4">
    <!-- Filters -->
    <div class="grid gap-3 rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4 sm:grid-cols-2 lg:grid-cols-5 items-end">
      <div>
        <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.shippingCompany') }}</label>
        <select
          v-model="filters.shipping_company_id"
          class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)]"
        >
          <option value="">{{ $t('storeManagement.allShippingCompanies') }}</option>
          <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
      </div>
      <div>
        <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.collectionStatus') }}</label>
        <select
          v-model="filters.collection_status"
          class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)]"
        >
          <option value="">{{ $t('storeManagement.allCollectionStatuses') }}</option>
          <option value="pending_collection">{{ $t('storeManagement.collectionStatuses.pending_collection') }}</option>
          <option value="partially_remitted">{{ $t('storeManagement.collectionStatuses.partially_remitted') }}</option>
          <option value="reconciliation_required">{{ $t('storeManagement.collectionStatuses.reconciliation_required') }}</option>
        </select>
      </div>
      <div>
        <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.dateFrom') }}</label>
        <input v-model="filters.date_from" type="date" class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)]" />
      </div>
      <div>
        <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.dateTo') }}</label>
        <input v-model="filters.date_to" type="date" class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)]" />
      </div>
      <div class="flex gap-2">
        <button
          type="button"
          class="h-10 flex-1 rounded-xl bg-[var(--crimson)] px-4 text-xs font-bold text-white hover:bg-[var(--crimson-hover)] cursor-pointer"
          @click="loadReport"
        >
          {{ $t('common.refresh') }}
        </button>
      </div>
    </div>

    <div v-if="loading" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.loading') }}</div>

    <template v-else-if="report">
      <!-- KPI Cards -->
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4">
          <span class="block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.totalCodDue') }}</span>
          <strong class="mt-1 block text-xl font-extrabold text-[var(--text)] tabular-nums">{{ formatMoney(report.kpis.total_cod_due) }} {{ $t('common.currency') }}</strong>
        </div>
        <div class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4">
          <span class="block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.totalRemitted') }}</span>
          <strong class="mt-1 block text-xl font-extrabold text-emerald-600 tabular-nums">{{ formatMoney(report.kpis.total_remitted) }} {{ $t('common.currency') }}</strong>
        </div>
        <div class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4">
          <span class="block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.totalDeducted') }}</span>
          <strong class="mt-1 block text-xl font-extrabold text-amber-600 tabular-nums">{{ formatMoney(report.kpis.total_deducted) }} {{ $t('common.currency') }}</strong>
        </div>
        <div class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4">
          <span class="block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.remainingBalance') }}</span>
          <strong class="mt-1 block text-xl font-extrabold text-[var(--crimson)] tabular-nums">{{ formatMoney(report.kpis.remaining_balance) }} {{ $t('common.currency') }}</strong>
        </div>
      </div>

      <!-- Company Balances -->
      <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
        <div class="border-b border-[var(--border)] px-5 py-3.5 text-sm font-extrabold text-[var(--text)]">
          {{ $t('storeManagement.reportCompanyBalances') }}
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-start text-xs">
            <thead class="border-b border-[var(--border)] bg-[var(--bg)] font-bold text-[var(--muted)]">
              <tr>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.shippingCompany') }}</th>
                <th class="px-4 py-3 text-center">{{ $t('storeManagement.ordersCount') }}</th>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.totalCodDue') }}</th>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.totalRemitted') }}</th>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.totalDeducted') }}</th>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.remainingBalance') }}</th>
                <th class="px-4 py-3 text-center">{{ $t('storeManagement.reconciliationCount') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--border)]">
              <tr v-if="report.company_balances.length === 0">
                <td colspan="7" class="py-8 text-center text-[var(--muted)]">{{ $t('common.noData') }}</td>
              </tr>
              <tr v-for="c in report.company_balances" v-else :key="c.id">
                <td class="px-4 py-3 font-bold text-[var(--text)]">{{ c.name }}</td>
                <td class="px-4 py-3 text-center tabular-nums">{{ c.cod_orders_count }}</td>
                <td class="px-4 py-3 font-semibold tabular-nums">{{ formatMoney(c.total_cod_due) }}</td>
                <td class="px-4 py-3 text-emerald-600 tabular-nums">{{ formatMoney(c.total_remitted) }}</td>
                <td class="px-4 py-3 text-amber-600 tabular-nums">{{ formatMoney(c.total_deducted) }}</td>
                <td class="px-4 py-3 font-extrabold text-[var(--crimson)] tabular-nums">{{ formatMoney(c.remaining_balance) }}</td>
                <td class="px-4 py-3 text-center font-bold tabular-nums">{{ c.reconciliation_count }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Open / Partially Remitted / Reconciliation Orders -->
      <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
        <div class="border-b border-[var(--border)] px-5 py-3.5 text-sm font-extrabold text-[var(--text)]">
          {{ $t('storeManagement.reportOpenOrders') }}
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-start text-xs">
            <thead class="border-b border-[var(--border)] bg-[var(--bg)] font-bold text-[var(--muted)]">
              <tr>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.orderDetailsTitle', { number: '' }) }}</th>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.shippingCompany') }}</th>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.totalCodDue') }}</th>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.totalRemitted') }}</th>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.remainingBalance') }}</th>
                <th class="px-4 py-3 text-center">{{ $t('storeManagement.collectionStatus') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--border)]">
              <tr v-if="report.open_orders.length === 0">
                <td colspan="6" class="py-8 text-center text-[var(--muted)]">{{ $t('common.noData') }}</td>
              </tr>
              <tr v-for="o in report.open_orders" v-else :key="o.id">
                <td class="px-4 py-3 font-mono font-bold text-[var(--text)]" dir="ltr">{{ o.order_number }}</td>
                <td class="px-4 py-3 font-semibold text-[var(--text)]">{{ o.shipping_company_name || '—' }}</td>
                <td class="px-4 py-3 tabular-nums">{{ formatMoney(o.cod_due_amount) }}</td>
                <td class="px-4 py-3 text-emerald-600 tabular-nums">{{ formatMoney(o.remitted_amount) }}</td>
                <td class="px-4 py-3 font-bold text-[var(--crimson)] tabular-nums">{{ formatMoney(o.remaining_balance) }}</td>
                <td class="px-4 py-3 text-center">
                  <span class="rounded-full bg-amber-500/10 px-2.5 py-0.5 text-[11px] font-bold text-amber-700">
                    {{ $t(`storeManagement.collectionStatuses.${o.collection_status}`) }}
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Deductions Breakdown -->
      <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
        <div class="border-b border-[var(--border)] px-5 py-3.5 text-sm font-extrabold text-[var(--text)]">
          {{ $t('storeManagement.reportDeductionsBreakdown') }}
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-start text-xs">
            <thead class="border-b border-[var(--border)] bg-[var(--bg)] font-bold text-[var(--muted)]">
              <tr>
                <th class="px-4 py-3 text-start">{{ $t('storeManagement.deductionReason') }}</th>
                <th class="px-4 py-3 text-center">{{ $t('storeManagement.entriesCount') }}</th>
                <th class="px-4 py-3 text-end">{{ $t('storeManagement.deductionAmount') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--border)]">
              <tr v-if="report.deductions_by_reason.length === 0">
                <td colspan="3" class="py-8 text-center text-[var(--muted)]">{{ $t('common.noData') }}</td>
              </tr>
              <tr v-for="d in report.deductions_by_reason" v-else :key="d.reason">
                <td class="px-4 py-3 font-semibold">{{ $t(`storeManagement.deductionReasons.${d.reason}`) }}</td>
                <td class="px-4 py-3 text-center tabular-nums">{{ d.entries_count }}</td>
                <td class="px-4 py-3 text-end font-bold text-amber-600 tabular-nums">{{ formatMoney(d.total_amount) }} {{ $t('common.currency') }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import api from '../../services/api';
import alert from '../../services/alert';

const { t } = useI18n();

const report = ref(null);
const companies = ref([]);
const loading = ref(false);
const filters = reactive({
  shipping_company_id: '',
  collection_status: '',
  date_from: '',
  date_to: '',
});

function formatMoney(val) {
  return Number(val || 0).toFixed(2);
}

async function loadCompanies() {
  try {
    const { data } = await api.get('/shipping-companies', { params: { per_page: 100 } });
    companies.value = data.data || [];
  } catch {
    companies.value = [];
  }
}

async function loadReport() {
  loading.value = true;
  try {
    const { data } = await api.get('/reports/shipping-collections', {
      params: {
        shipping_company_id: filters.shipping_company_id || undefined,
        collection_status: filters.collection_status || undefined,
        date_from: filters.date_from || undefined,
        date_to: filters.date_to || undefined,
      },
    });
    report.value = data.data;
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    loading.value = false;
  }
}

onMounted(() => {
  loadCompanies();
  loadReport();
});
</script>
