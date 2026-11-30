<template>
  <div class="flex flex-col gap-3 rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4 lg:flex-row lg:items-center lg:justify-between">
    <div class="flex flex-wrap items-center gap-1.5">
      <button
        v-for="item in presets"
        :key="item.value"
        type="button"
        class="inline-flex h-9 items-center rounded-xl px-3 text-sm font-semibold transition-colors"
        :class="
          preset === item.value
            ? 'bg-[var(--crimson)] text-white shadow-sm'
            : 'bg-[var(--bg)] text-[var(--muted)] hover:text-[var(--text)]'
        "
        @click="selectPreset(item.value)"
      >
        {{ $t(`dashboard.presets.${item.value}`) }}
      </button>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <template v-if="preset === 'custom'">
        <label class="flex items-center gap-1.5 text-xs font-semibold text-[var(--muted)]">
          <span>{{ $t('common.dateFrom') }}</span>
          <input
            v-model="localFrom"
            type="date"
            class="h-9 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-2.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </label>
        <label class="flex items-center gap-1.5 text-xs font-semibold text-[var(--muted)]">
          <span>{{ $t('common.dateTo') }}</span>
          <input
            v-model="localTo"
            type="date"
            class="h-9 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-2.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </label>
        <button
          type="button"
          :disabled="!localFrom || !localTo || loading"
          class="inline-flex h-9 items-center rounded-xl bg-[var(--crimson)] px-3.5 text-sm font-bold text-white transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-50"
          @click="applyCustom"
        >
          {{ $t('common.applyFilters') }}
        </button>
      </template>

      <div
        v-if="period"
        class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 py-1.5 text-xs font-medium text-[var(--muted)]"
      >
        <CalendarRange class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
        <span>{{ formatDateOnly(period.date_from) }} — {{ formatDateOnly(period.date_to) }}</span>
      </div>

      <button
        type="button"
        :disabled="loading"
        :title="$t('common.refresh')"
        class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-[var(--border)] bg-[var(--bg)] text-[var(--muted)] transition-colors hover:text-[var(--text)] disabled:opacity-50"
        @click="$emit('refresh')"
      >
        <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': loading }" aria-hidden="true" />
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import { CalendarRange, RefreshCw } from 'lucide-vue-next';
import { formatDateOnly } from '../../utils/date';

const props = defineProps({
  preset: { type: String, required: true },
  dateFrom: { type: String, default: '' },
  dateTo: { type: String, default: '' },
  period: { type: Object, default: null },
  loading: { type: Boolean, default: false },
});

const emit = defineEmits(['update:preset', 'apply-custom', 'refresh']);

const presets = [
  { value: 'today' },
  { value: 'yesterday' },
  { value: 'this_week' },
  { value: 'this_month' },
  { value: 'previous_month' },
  { value: 'custom' },
];

const localFrom = ref(props.dateFrom);
const localTo = ref(props.dateTo);

watch(
  () => [props.dateFrom, props.dateTo],
  ([from, to]) => {
    if (from) localFrom.value = from;
    if (to) localTo.value = to;
  }
);

const selectPreset = (value) => {
  if (value === 'custom' && (!localFrom.value || !localTo.value) && props.period) {
    localFrom.value = props.period.date_from;
    localTo.value = props.period.date_to;
  }
  emit('update:preset', value);
};

const applyCustom = () => {
  if (!localFrom.value || !localTo.value) return;
  emit('apply-custom', { dateFrom: localFrom.value, dateTo: localTo.value });
};
</script>
