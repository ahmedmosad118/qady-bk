<template>
  <section class="flex h-full flex-col rounded-2xl border border-[var(--border)] bg-[var(--card)] p-5">
    <header class="flex items-center justify-between gap-3">
      <div>
        <h2 class="text-base font-bold text-[var(--text)]">{{ $t('dashboard.actionCenter.title') }}</h2>
        <p class="mt-0.5 text-xs text-[var(--muted)]">{{ $t('dashboard.actionCenter.subtitle') }}</p>
      </div>
      <span
        v-if="alerts.length"
        class="inline-flex items-center rounded-full bg-[var(--crimson-soft)] px-2.5 py-0.5 text-xs font-bold tabular-nums text-[var(--crimson)]"
      >
        {{ alerts.length }}
      </span>
    </header>

    <div v-if="!alerts.length" class="flex flex-1 flex-col items-center justify-center py-10 text-center">
      <CheckCircle2 class="h-8 w-8 text-[var(--success)]" aria-hidden="true" />
      <p class="mt-2 text-sm font-semibold text-[var(--text)]">{{ $t('dashboard.actionCenter.allClear') }}</p>
    </div>

    <ul v-else class="mt-4 space-y-2.5">
      <li
        v-for="alert in alerts"
        :key="alert.key"
        class="flex items-start justify-between gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)]/60 p-3.5 transition-colors hover:border-[var(--crimson)]/35"
      >
        <div class="flex min-w-0 items-start gap-3">
          <span
            class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg"
            :class="severityClass(alert.severity)"
            aria-hidden="true"
          >
            <component :is="severityIcon(alert.severity)" class="h-4 w-4" />
          </span>

          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <p class="text-sm font-bold text-[var(--text)]">
                {{ $t(`dashboard.actionCenter.items.${alert.key}.title`) }}
              </p>
              <span
                v-if="alert.count !== null"
                class="rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums"
                :class="severityClass(alert.severity)"
              >
                {{ alert.count }}
              </span>
            </div>
            <p class="mt-0.5 text-xs text-[var(--muted)]">
              {{ $t(`dashboard.actionCenter.items.${alert.key}.why`) }}
            </p>
            <p v-if="alert.amount !== null" class="mt-1 text-xs font-bold tabular-nums text-[var(--text)]">
              {{ formatMoney(alert.amount) }} {{ $t('common.currency') }}
            </p>
          </div>
        </div>

        <router-link
          :to="alert.route"
          class="shrink-0 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 py-1.5 text-xs font-semibold text-[var(--text)] transition-colors hover:border-[var(--crimson)]/40 hover:text-[var(--crimson)]"
        >
          {{ $t('dashboard.actionCenter.open') }}
        </router-link>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { AlertCircle, AlertTriangle, CheckCircle2, Info } from 'lucide-vue-next';
import { formatMoney } from '../../utils/format';

defineProps({
  alerts: { type: Array, default: () => [] },
});

const severityClass = (severity) => {
  if (severity === 'critical') return 'bg-[var(--crimson-soft)] text-[var(--crimson)]';
  if (severity === 'warning') return 'bg-[var(--gold-soft)] text-[var(--gold-strong)]';
  return 'bg-[var(--card)] text-[var(--muted)]';
};

const severityIcon = (severity) => {
  if (severity === 'critical') return AlertCircle;
  if (severity === 'warning') return AlertTriangle;
  return Info;
};
</script>
