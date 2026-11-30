<template>
  <section class="flex h-full flex-col rounded-2xl border border-[var(--border)] bg-[var(--card)] p-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-base font-bold text-[var(--text)]">{{ $t('dashboard.financial.title') }}</h2>
        <p class="mt-0.5 text-xs text-[var(--muted)]">{{ $t('dashboard.financial.subtitle') }}</p>
      </div>
      <router-link
        to="/accounting/journal-entries"
        class="text-xs font-semibold text-[var(--crimson)] hover:underline"
      >
        {{ $t('nav.journalEntries') }}
      </router-link>
    </header>

    <!-- Accounting Balances (Current State) -->
    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
      <div class="rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3.5">
        <p class="text-xs font-semibold text-[var(--muted)]">{{ $t('dashboard.financial.cashBankBalance') }}</p>
        <p class="mt-1 text-xl font-extrabold tabular-nums text-[var(--text)]">
          {{ formatMoney(cashAndBank.total) }}
          <span class="text-xs font-semibold text-[var(--muted)]">{{ $t('common.currency') }}</span>
        </p>
      </div>

      <div class="rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3.5">
        <p class="text-xs font-semibold text-[var(--muted)]">{{ $t('dashboard.financial.accountsReceivable') }}</p>
        <p class="mt-1 text-xl font-extrabold tabular-nums text-[var(--text)]">
          {{ formatMoney(financial.accounts_receivable) }}
          <span class="text-xs font-semibold text-[var(--muted)]">{{ $t('common.currency') }}</span>
        </p>
      </div>

      <div class="rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3.5">
        <p class="text-xs font-semibold text-[var(--muted)]">{{ $t('dashboard.financial.supplierPayables') }}</p>
        <p class="mt-1 text-xl font-extrabold tabular-nums text-[var(--crimson)]">
          {{ formatMoney(supplierPayables.outstanding_total) }}
          <span class="text-xs font-semibold text-[var(--muted)]">{{ $t('common.currency') }}</span>
        </p>
      </div>
    </div>

    <!-- Cash Flow vs Accounting Note -->
    <div class="mt-4 rounded-xl border border-[var(--border)] bg-[var(--bg)]/60 p-4">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-xs font-bold uppercase tracking-wide text-[var(--text)]">
          {{ $t('dashboard.financial.cashFlowTitle') }}
        </h3>
        <span class="text-xs font-bold tabular-nums" :class="Number(cashFlow.net_cash_flow) >= 0 ? 'text-[var(--success)]' : 'text-[var(--crimson)]'">
          {{ $t('dashboard.financial.netCashFlow') }}: {{ formatMoney(cashFlow.net_cash_flow) }} {{ $t('common.currency') }}
        </span>
      </div>

      <div class="mt-3 grid grid-cols-2 gap-3 text-xs">
        <div>
          <div class="flex justify-between font-semibold">
            <span class="text-[var(--muted)]">{{ $t('dashboard.financial.inflows') }}</span>
            <span class="tabular-nums text-[var(--success)]">{{ formatMoney(cashFlow.total_inflows) }}</span>
          </div>
          <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-[var(--card)]">
            <div class="h-full rounded-full bg-[var(--success)]" :style="{ width: inflowPct + '%' }"></div>
          </div>
        </div>

        <div>
          <div class="flex justify-between font-semibold">
            <span class="text-[var(--muted)]">{{ $t('dashboard.financial.outflows') }}</span>
            <span class="tabular-nums text-[var(--crimson)]">{{ formatMoney(cashFlow.total_outflows) }}</span>
          </div>
          <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-[var(--card)]">
            <div class="h-full rounded-full bg-[var(--crimson)]" :style="{ width: outflowPct + '%' }"></div>
          </div>
        </div>
      </div>

      <p class="mt-2.5 text-[11px] text-[var(--muted)]">
        {{ $t('dashboard.financial.cashFlowVsProfitNote') }}
      </p>
    </div>

    <!-- Expense Distribution -->
    <div class="mt-4 flex-1">
      <div class="flex items-center justify-between">
        <h3 class="text-xs font-bold text-[var(--text)]">{{ $t('dashboard.financial.expenseDistribution') }}</h3>
        <span class="text-xs font-semibold tabular-nums text-[var(--muted)]">
          {{ formatMoney(expenses.posted_total) }} {{ $t('common.currency') }} ({{ expenses.posted_count }})
        </span>
      </div>

      <p v-if="!expenseDist.length" class="py-5 text-center text-xs text-[var(--muted)]">
        {{ $t('common.noData') }}
      </p>

      <ul v-else class="mt-2.5 space-y-2">
        <li v-for="cat in expenseDist" :key="cat.category_id || 'none'" class="text-xs">
          <div class="flex justify-between font-semibold">
            <span class="truncate text-[var(--text)]">{{ cat.category_name || $t('dashboard.productPerf.uncategorized') }}</span>
            <span class="tabular-nums text-[var(--muted)]">{{ formatMoney(cat.amount) }} {{ $t('common.currency') }}</span>
          </div>
          <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-[var(--bg)]">
            <div
              class="h-full rounded-full bg-[var(--gold)]"
              :style="{ width: expenseBarPct(cat.amount) + '%' }"
            ></div>
          </div>
        </li>
      </ul>
    </div>
  </section>
</template>

<script setup>
import { computed } from 'vue';
import { formatMoney } from '../../utils/format';

const props = defineProps({
  financial: { type: Object, required: true },
});

const cashAndBank = computed(() => props.financial?.cash_and_bank || { total: '0.00', accounts: [] });
const supplierPayables = computed(() => props.financial?.supplier_payables || { outstanding_total: '0.00' });
const cashFlow = computed(() => props.financial?.cash_flow || { total_inflows: '0.00', total_outflows: '0.00', net_cash_flow: '0.00' });
const expenses = computed(() => props.financial?.expenses || { posted_total: '0.00', posted_count: 0, distribution: [] });
const expenseDist = computed(() => expenses.value.distribution || []);

const flowMax = computed(() => Math.max(Number(cashFlow.value.total_inflows || 0), Number(cashFlow.value.total_outflows || 0), 1));
const inflowPct = computed(() => Math.round((Number(cashFlow.value.total_inflows || 0) / flowMax.value) * 100));
const outflowPct = computed(() => Math.round((Number(cashFlow.value.total_outflows || 0) / flowMax.value) * 100));

const expenseBarPct = (amount) => {
  const total = Number(expenses.value.posted_total || 0);
  if (total <= 0) return 0;
  return Math.max(4, Math.round((Number(amount || 0) / total) * 100));
};
</script>
