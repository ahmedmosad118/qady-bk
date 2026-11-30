<template>
  <section class="flex h-full flex-col rounded-2xl border border-[var(--border)] bg-[var(--card)] p-5">
    <header class="flex items-center justify-between gap-3">
      <div>
        <h2 class="text-base font-bold text-[var(--text)]">{{ $t('dashboard.insights.title') }}</h2>
        <p class="mt-0.5 text-xs text-[var(--muted)]">{{ $t('dashboard.insights.subtitle') }}</p>
      </div>
      <Lightbulb class="h-5 w-5 text-[var(--gold-strong)]" aria-hidden="true" />
    </header>

    <div v-if="!insights.length" class="flex flex-1 items-center justify-center py-10 text-sm text-[var(--muted)]">
      {{ $t('dashboard.insights.empty') }}
    </div>

    <div v-else class="mt-4 space-y-3">
      <article
        v-for="insight in insights"
        :key="insight.key"
        class="rounded-xl border border-[var(--border)] bg-[var(--bg)]/50 p-4"
      >
        <div class="flex items-start justify-between gap-3">
          <div class="flex items-center gap-2">
            <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="dotClass(insight.tone)"></span>
            <h3 class="text-sm font-bold text-[var(--text)]">
              {{ $t(`dashboard.insights.items.${insight.key}.what`, formattedParams(insight.params)) }}
            </h3>
          </div>
          <router-link
            v-if="insight.route"
            :to="insight.route"
            class="shrink-0 text-xs font-semibold text-[var(--crimson)] hover:underline"
          >
            {{ $t('dashboard.actionCenter.open') }}
          </router-link>
        </div>

        <dl class="mt-2.5 grid grid-cols-1 gap-1.5 text-xs text-[var(--muted)]">
          <div>
            <dt class="inline font-semibold text-[var(--text)]">{{ $t('dashboard.insights.labels.data') }}: </dt>
            <dd class="inline">{{ $t(`dashboard.insights.items.${insight.key}.data`, formattedParams(insight.params)) }}</dd>
          </div>
          <div>
            <dt class="inline font-semibold text-[var(--text)]">{{ $t('dashboard.insights.labels.why') }}: </dt>
            <dd class="inline">{{ $t(`dashboard.insights.items.${insight.key}.why`, formattedParams(insight.params)) }}</dd>
          </div>
          <div>
            <dt class="inline font-semibold text-[var(--crimson)]">{{ $t('dashboard.insights.labels.action') }}: </dt>
            <dd class="inline text-[var(--text)]">{{ $t(`dashboard.insights.items.${insight.key}.action`, formattedParams(insight.params)) }}</dd>
          </div>
        </dl>
      </article>
    </div>
  </section>
</template>

<script setup>
import { Lightbulb } from 'lucide-vue-next';
import { formatMoney } from '../../utils/format';

defineProps({
  insights: { type: Array, default: () => [] },
});

const dotClass = (tone) => {
  if (tone === 'success') return 'bg-[var(--success)]';
  if (tone === 'warning') return 'bg-[var(--gold-strong)]';
  if (tone === 'danger') return 'bg-[var(--crimson)]';
  return 'bg-[var(--muted)]';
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
