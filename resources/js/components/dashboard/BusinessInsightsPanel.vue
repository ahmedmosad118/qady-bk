<template>
  <section class="flex h-full flex-col rounded-2xl border border-[var(--border)] bg-[var(--card)] p-5">
    <header class="flex items-center justify-between gap-3">
      <div>
        <h2 class="text-base font-bold text-[var(--text)]">{{ $t('dashboard.insights.title') }}</h2>
        <p class="mt-0.5 text-xs text-[var(--muted)]">{{ $t('dashboard.insights.subtitle') }}</p>
      </div>
      <div class="flex items-center gap-2">
        <span
          v-if="insights.length"
          class="inline-flex items-center rounded-full bg-[var(--gold-soft)] px-2.5 py-0.5 text-xs font-bold tabular-nums text-[var(--gold-strong)]"
        >
          {{ insights.length }}
        </span>
        <span
          class="flex h-8 w-8 items-center justify-center rounded-lg bg-[var(--gold-soft)] text-[var(--gold-strong)]"
          aria-hidden="true"
        >
          <Lightbulb class="h-4 w-4" />
        </span>
      </div>
    </header>

    <div v-if="!insights.length" class="flex flex-1 flex-col items-center justify-center py-10 text-center">
      <span
        class="flex h-10 w-10 items-center justify-center rounded-full bg-[var(--gold-soft)] text-[var(--gold-strong)]"
        aria-hidden="true"
      >
        <Lightbulb class="h-5 w-5" />
      </span>
      <p class="mt-2.5 text-sm font-medium text-[var(--muted)]">{{ $t('dashboard.insights.empty') }}</p>
    </div>

    <div v-else class="mt-4 space-y-3">
      <article
        v-for="insight in insights"
        :key="insight.key"
        class="rounded-xl border border-[var(--border)] bg-[var(--bg)]/60 p-4 transition-colors hover:border-[var(--crimson)]/35"
      >
        <div class="flex items-start gap-3">
          <span
            class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg"
            :class="toneBadgeClass(insight.tone)"
            aria-hidden="true"
          >
            <component :is="toneIcon(insight.tone)" class="h-4 w-4" />
          </span>

          <div class="min-w-0 flex-1">
            <div class="flex items-start justify-between gap-3">
              <h3 class="text-sm font-bold leading-snug text-[var(--text)]">
                {{ $t(`dashboard.insights.items.${insight.key}.what`, formattedParams(insight.params)) }}
              </h3>
              <router-link
                v-if="insight.route"
                :to="insight.route"
                class="shrink-0 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 py-1.5 text-xs font-semibold text-[var(--text)] transition-colors hover:border-[var(--crimson)]/40 hover:text-[var(--crimson)]"
              >
                {{ $t('dashboard.actionCenter.open') }}
              </router-link>
            </div>

            <dl class="mt-2.5 space-y-1.5 text-xs leading-relaxed text-[var(--muted)]">
              <div>
                <dt class="inline font-semibold text-[var(--text)]">{{ $t('dashboard.insights.labels.data') }}: </dt>
                <dd class="inline">{{ $t(`dashboard.insights.items.${insight.key}.data`, formattedParams(insight.params)) }}</dd>
              </div>
              <div>
                <dt class="inline font-semibold text-[var(--text)]">{{ $t('dashboard.insights.labels.why') }}: </dt>
                <dd class="inline">{{ $t(`dashboard.insights.items.${insight.key}.why`, formattedParams(insight.params)) }}</dd>
              </div>
            </dl>

            <div class="mt-3 flex items-start gap-2 rounded-lg border border-[var(--border)] bg-[var(--card)] px-3 py-2 text-xs leading-relaxed">
              <Sparkles class="mt-0.5 h-3.5 w-3.5 shrink-0 text-[var(--crimson)]" aria-hidden="true" />
              <p class="min-w-0">
                <span class="font-semibold text-[var(--crimson)]">{{ $t('dashboard.insights.labels.action') }}: </span>
                <span class="text-[var(--text)]">{{ $t(`dashboard.insights.items.${insight.key}.action`, formattedParams(insight.params)) }}</span>
              </p>
            </div>
          </div>
        </div>
      </article>
    </div>
  </section>
</template>

<script setup>
import { AlertCircle, AlertTriangle, Lightbulb, Sparkles, TrendingUp } from 'lucide-vue-next';
import { formatMoney } from '../../utils/format';

defineProps({
  insights: { type: Array, default: () => [] },
});

const toneBadgeClass = (tone) => {
  if (tone === 'success') return 'bg-[var(--success-soft)] text-[var(--success)]';
  if (tone === 'warning') return 'bg-[var(--gold-soft)] text-[var(--gold-strong)]';
  if (tone === 'danger') return 'bg-[var(--crimson-soft)] text-[var(--crimson)]';
  return 'border border-[var(--border)] bg-[var(--card)] text-[var(--muted)]';
};

const toneIcon = (tone) => {
  if (tone === 'success') return TrendingUp;
  if (tone === 'warning') return AlertTriangle;
  if (tone === 'danger') return AlertCircle;
  return Lightbulb;
};

const formattedParams = (params = {}) => {
  const moneyKeys = ['current', 'previous', 'revenue', 'value', 'amount'];
  const out = { ...params };
  for (const key of moneyKeys) {
    if (out[key] !== undefined && out[key] !== null) {
      out[key] = formatMoney(out[key]);
    }
  }
  return out;
};
</script>
