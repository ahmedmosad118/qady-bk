<template>
  <section class="flex h-full flex-col rounded-2xl border border-[var(--border)] bg-[var(--card)] p-5">
    <header class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-base font-bold text-[var(--text)]">{{ $t('dashboard.productPerf.title') }}</h2>
        <p class="mt-0.5 text-xs text-[var(--muted)]">{{ $t('dashboard.productPerf.subtitle') }}</p>
      </div>

      <div class="inline-flex rounded-xl bg-[var(--bg)] p-1">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          class="rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors"
          :class="activeTab === tab.key ? 'bg-[var(--card)] text-[var(--text)] shadow-sm' : 'text-[var(--muted)] hover:text-[var(--text)]'"
          @click="activeTab = tab.key"
        >
          {{ $t(`dashboard.productPerf.tabs.${tab.key}`) }}
        </button>
      </div>
    </header>

    <div v-if="!rows.length" class="flex flex-1 items-center justify-center py-10 text-sm text-[var(--muted)]">
      {{ $t('common.noData') }}
    </div>

    <div v-else class="mt-4 overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-[var(--border)] text-xs font-semibold text-[var(--muted)]">
            <th class="pb-2.5 text-start">{{ $t('dashboard.productPerf.item') }}</th>
            <th class="pb-2.5 text-end">{{ $t('dashboard.productPerf.qty') }}</th>
            <th class="pb-2.5 text-end">{{ $t('dashboard.productPerf.revenue') }}</th>
            <th class="pb-2.5 text-end">{{ $t('dashboard.productPerf.estProfit') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[var(--border)]/60">
          <tr v-for="row in rows" :key="row.product_id || row.category_id || row.category_name" class="hover:bg-[var(--bg)]/50">
            <td class="py-2.5 pe-3">
              <p class="truncate font-semibold text-[var(--text)]">
                {{ row.name || row.category_name || $t('dashboard.productPerf.uncategorized') }}
              </p>
              <p v-if="row.category_name && row.name" class="truncate text-xs text-[var(--muted)]">{{ row.category_name }}</p>
            </td>
            <td class="py-2.5 text-end tabular-nums font-medium text-[var(--text)]">
              {{ formatQuantity(row.quantity_sold) }}
            </td>
            <td class="py-2.5 text-end tabular-nums font-bold text-[var(--text)]">
              {{ formatMoney(row.net_revenue) }}
            </td>
            <td class="py-2.5 text-end tabular-nums">
              <span
                class="font-semibold"
                :class="Number(row.estimated_profit) >= 0 ? 'text-[var(--success)]' : 'text-[var(--crimson)]'"
              >
                {{ formatMoney(row.estimated_profit) }}
              </span>
              <span v-if="row.estimated_margin_pct !== null" class="block text-[11px] text-[var(--muted)]">
                {{ row.estimated_margin_pct }}%
              </span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue';
import { formatMoney, formatQuantity } from '../../utils/format';

const props = defineProps({
  topSelling: { type: Array, default: () => [] },
  highestRevenue: { type: Array, default: () => [] },
  topCategories: { type: Array, default: () => [] },
});

const activeTab = ref('highestRevenue');

const tabs = [
  { key: 'highestRevenue' },
  { key: 'topSelling' },
  { key: 'categories' },
];

const rows = computed(() => {
  if (activeTab.value === 'topSelling') return props.topSelling;
  if (activeTab.value === 'categories') return props.topCategories;
  return props.highestRevenue;
});
</script>
