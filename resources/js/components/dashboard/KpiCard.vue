<template>
  <div class="flex flex-col justify-between rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4 sm:p-5">
    <div class="flex items-start justify-between gap-3">
      <div class="min-w-0 flex-1">
        <div class="flex items-center gap-1.5">
          <p class="truncate text-sm font-semibold text-[var(--muted)]">{{ label }}</p>
          <span
            v-if="tooltip"
            :title="tooltip"
            class="inline-flex cursor-help text-[var(--muted)]/70 hover:text-[var(--text)]"
          >
            <Info class="h-3.5 w-3.5" aria-hidden="true" />
          </span>
        </div>
        <p class="mt-2 text-2xl font-extrabold leading-tight tabular-nums text-[var(--text)]">
          {{ value }}
          <span v-if="unit" class="ms-1 text-xs font-semibold text-[var(--muted)]">{{ unit }}</span>
        </p>
      </div>

      <span
        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
        :class="iconToneClass"
        aria-hidden="true"
      >
        <component :is="icon" class="h-5 w-5" />
      </span>
    </div>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--border)]/60 pt-3">
      <span
        v-if="badge"
        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums"
        :class="badgeToneClass"
      >
        {{ badge }}
      </span>
      <span v-if="subtitle" class="truncate text-xs text-[var(--muted)]">{{ subtitle }}</span>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { Info } from 'lucide-vue-next';

const props = defineProps({
  label: { type: String, required: true },
  value: { type: [String, Number], required: true },
  unit: { type: String, default: '' },
  badge: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  tooltip: { type: String, default: '' },
  tone: { type: String, default: 'neutral' },
  icon: { type: [Object, Function], required: true },
});

const badgeToneClass = computed(() => {
  const tones = {
    success: 'bg-[var(--success-soft)] text-[var(--success)]',
    warning: 'bg-[var(--gold-soft)] text-[var(--gold-strong)]',
    danger: 'bg-[var(--crimson-soft)] text-[var(--crimson)]',
    neutral: 'bg-[var(--bg)] text-[var(--muted)]',
  };
  return tones[props.tone] || tones.neutral;
});

const iconToneClass = computed(() => {
  const tones = {
    success: 'bg-[var(--success-soft)] text-[var(--success)]',
    warning: 'bg-[var(--gold-soft)] text-[var(--gold-strong)]',
    danger: 'bg-[var(--crimson-soft)] text-[var(--crimson)]',
    neutral: 'bg-[var(--bg)] text-[var(--muted)]',
  };
  return tones[props.tone] || tones.crimson || 'bg-[var(--crimson-soft)] text-[var(--crimson)]';
});
</script>
