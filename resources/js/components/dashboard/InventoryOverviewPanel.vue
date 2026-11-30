<template>
  <section class="flex h-full flex-col rounded-2xl border border-[var(--border)] bg-[var(--card)] p-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-base font-bold text-[var(--text)]">{{ $t('dashboard.inventory.title') }}</h2>
        <p class="mt-0.5 text-xs text-[var(--muted)]">{{ $t('dashboard.inventory.subtitle') }}</p>
      </div>
      <router-link
        to="/inventory/stocks"
        class="inline-flex items-center gap-1 text-xs font-semibold text-[var(--crimson)] hover:underline"
      >
        {{ $t('dashboard.viewAll') }}
      </router-link>
    </header>

    <!-- Stock Summary Strip -->
    <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
      <div class="rounded-xl bg-[var(--bg)] p-3">
        <p class="text-xs text-[var(--muted)]">{{ $t('dashboard.inventory.totalQty') }}</p>
        <p class="mt-1 text-lg font-extrabold tabular-nums text-[var(--text)]">
          {{ formatQuantity(summary.total_quantity) }}
        </p>
      </div>
      <div class="rounded-xl bg-[var(--bg)] p-3">
        <p class="text-xs text-[var(--muted)]">{{ $t('dashboard.inventory.costValue') }}</p>
        <p class="mt-1 text-lg font-extrabold tabular-nums text-[var(--text)]">
          {{ formatMoney(summary.total_cost_value) }}
          <span class="text-xs font-semibold text-[var(--muted)]">{{ $t('common.currency') }}</span>
        </p>
      </div>
      <div class="rounded-xl bg-[var(--bg)] p-3">
        <p class="text-xs text-[var(--muted)]">{{ $t('dashboard.inventory.inbound') }}</p>
        <p class="mt-1 text-lg font-extrabold tabular-nums text-[var(--success)]">
          +{{ formatQuantity(movements.inbound_qty) }}
        </p>
      </div>
      <div class="rounded-xl bg-[var(--bg)] p-3">
        <p class="text-xs text-[var(--muted)]">{{ $t('dashboard.inventory.outbound') }}</p>
        <p class="mt-1 text-lg font-extrabold tabular-nums text-[var(--crimson)]">
          -{{ formatQuantity(movements.outbound_qty) }}
        </p>
      </div>
    </div>

    <p class="mt-2.5 text-[11px] text-[var(--muted)]">
      {{ $t('dashboard.inventory.valuationNote') }}
    </p>

    <!-- Tabs: Low Stock / Out of Stock / Slow Moving -->
    <div class="mt-4 flex flex-wrap items-center gap-1.5 border-b border-[var(--border)] pb-3">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors"
        :class="
          activeTab === tab.key
            ? 'bg-[var(--crimson)] text-white'
            : 'bg-[var(--bg)] text-[var(--muted)] hover:text-[var(--text)]'
        "
        @click="activeTab = tab.key"
      >
        <span>{{ $t(`dashboard.inventory.tabs.${tab.key}`) }}</span>
        <span
          class="rounded-full px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
          :class="activeTab === tab.key ? 'bg-white/20 text-white' : 'bg-[var(--card)] text-[var(--text)]'"
        >
          {{ tab.count }}
        </span>
      </button>
    </div>

    <div v-if="!activeItems.length" class="flex flex-1 items-center justify-center py-8 text-sm text-[var(--muted)]">
      {{ $t('common.noData') }}
    </div>

    <ul v-else class="mt-3 divide-y divide-[var(--border)]/60">
      <li v-for="item in activeItems" :key="item.product_id" class="flex items-center justify-between gap-3 py-2.5">
        <div class="min-w-0">
          <p class="truncate text-sm font-semibold text-[var(--text)]">{{ item.name }}</p>
          <p class="truncate text-xs text-[var(--muted)]">
            {{ item.category_name || item.author || item.barcode || '—' }}
          </p>
        </div>

        <div class="shrink-0 text-end tabular-nums">
          <span
            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold"
            :class="
              Number(item.quantity) <= 0
                ? 'bg-[var(--crimson-soft)] text-[var(--crimson)]'
                : activeTab === 'slowMoving'
                  ? 'bg-[var(--bg)] text-[var(--text)]'
                  : 'bg-[var(--gold-soft)] text-[var(--gold-strong)]'
            "
          >
            {{ formatQuantity(item.quantity) }}
          </span>
          <p v-if="activeTab === 'slowMoving'" class="mt-0.5 text-[11px] text-[var(--muted)]">
            {{ formatMoney(item.stock_value) }} {{ $t('common.currency') }}
          </p>
        </div>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue';
import { formatMoney, formatQuantity } from '../../utils/format';

const props = defineProps({
  inventory: { type: Object, required: true },
});

const activeTab = ref('lowStock');

const summary = computed(() => props.inventory?.summary || {});
const movements = computed(() => props.inventory?.movements || {});

const tabs = computed(() => [
  { key: 'lowStock', count: summary.value.low_stock_count ?? 0 },
  { key: 'outOfStock', count: summary.value.out_of_stock_count ?? 0 },
  { key: 'slowMoving', count: summary.value.slow_moving_count ?? 0 },
]);

const activeItems = computed(() => {
  if (activeTab.value === 'outOfStock') return props.inventory?.out_of_stock_items || [];
  if (activeTab.value === 'slowMoving') return props.inventory?.slow_moving_items || [];
  return props.inventory?.low_stock_items || [];
});
</script>
