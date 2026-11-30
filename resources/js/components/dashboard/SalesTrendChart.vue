<template>
  <section class="flex h-full flex-col rounded-2xl border border-[var(--border)] bg-[var(--card)] p-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-base font-bold text-[var(--text)]">{{ $t('dashboard.salesTrend.title') }}</h2>
        <p class="mt-0.5 text-xs text-[var(--muted)]">{{ $t('dashboard.salesTrend.subtitle') }}</p>
      </div>

      <div class="flex items-center gap-4 text-xs font-semibold">
        <span class="inline-flex items-center gap-1.5 text-[var(--text)]">
          <span class="h-2.5 w-2.5 rounded-full bg-[var(--crimson)]"></span>
          {{ $t('dashboard.salesTrend.currentPeriod') }}
        </span>
        <span class="inline-flex items-center gap-1.5 text-[var(--muted)]">
          <span class="h-2.5 w-2.5 rounded-full bg-[var(--muted)]/40"></span>
          {{ $t('dashboard.salesTrend.previousPeriod') }}
        </span>
      </div>
    </header>

    <div v-if="!points.length" class="flex flex-1 items-center justify-center py-12 text-sm text-[var(--muted)]">
      {{ $t('common.noData') }}
    </div>

    <div v-else class="relative mt-4 flex-1">
      <svg
        :viewBox="`0 0 ${svgWidth} ${svgHeight}`"
        class="h-56 w-full overflow-visible"
        role="img"
        :aria-label="$t('dashboard.salesTrend.title')"
      >
        <defs>
          <linearGradient id="qadySalesFill" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="var(--crimson)" stop-opacity="0.22" />
            <stop offset="100%" stop-color="var(--crimson)" stop-opacity="0.01" />
          </linearGradient>
        </defs>

        <!-- Horizontal grid lines -->
        <g v-for="(tick, idx) in yTicks" :key="idx">
          <line
            :x1="padLeft"
            :x2="svgWidth - padRight"
            :y1="tick.y"
            :y2="tick.y"
            stroke="var(--border)"
            stroke-dasharray="3 3"
            stroke-width="1"
          />
          <text
            :x="padLeft - 6"
            :y="tick.y + 4"
            text-anchor="end"
            fill="var(--muted)"
            font-size="10"
          >
            {{ formatMoney(tick.value, locale, 0) }}
          </text>
        </g>

        <!-- Previous period dashed line -->
        <polyline
          v-if="prevLinePoints"
          :points="prevLinePoints"
          fill="none"
          stroke="var(--muted)"
          stroke-opacity="0.45"
          stroke-width="1.8"
          stroke-dasharray="4 4"
          stroke-linecap="round"
          stroke-linejoin="round"
        />

        <!-- Current period area + line -->
        <polygon v-if="areaPoints" :points="areaPoints" fill="url(#qadySalesFill)" />
        <polyline
          v-if="currentLinePoints"
          :points="currentLinePoints"
          fill="none"
          stroke="var(--crimson)"
          stroke-width="2.4"
          stroke-linecap="round"
          stroke-linejoin="round"
        />

        <!-- Interactive hover points -->
        <g v-for="(pt, idx) in chartCoords" :key="pt.date">
          <circle
            :cx="pt.x"
            :cy="pt.yCurrent"
            :r="activeIdx === idx ? 5 : 3"
            fill="var(--crimson)"
            stroke="var(--card)"
            stroke-width="1.5"
            class="cursor-pointer transition-all"
            @mouseenter="activeIdx = idx"
            @mouseleave="activeIdx = null"
          />
          <rect
            :x="pt.x - hitWidth / 2"
            :y="padTop"
            :width="hitWidth"
            :height="plotHeight"
            fill="transparent"
            class="cursor-pointer"
            @mouseenter="activeIdx = idx"
            @mouseleave="activeIdx = null"
          />
        </g>
      </svg>

      <!-- Hover tooltip -->
      <div
        v-if="activePoint"
        class="mt-2 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 py-2 text-xs"
      >
        <span class="font-bold text-[var(--text)]">{{ formatDateOnly(activePoint.date) }}</span>
        <div class="flex items-center gap-4 tabular-nums">
          <span class="font-bold text-[var(--crimson)]">
            {{ $t('dashboard.salesTrend.currentPeriod') }}: {{ formatMoney(activePoint.net_sales) }} {{ $t('common.currency') }}
          </span>
          <span class="text-[var(--muted)]">
            {{ $t('dashboard.salesTrend.previousPeriod') }}: {{ formatMoney(activePoint.prev_net_sales) }} {{ $t('common.currency') }}
          </span>
          <span class="text-[var(--muted)]">
            {{ $t('dashboard.salesTrend.txCount', { count: activePoint.sales_count }) }}
          </span>
        </div>
      </div>
    </div>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { formatMoney } from '../../utils/format';
import { formatDateOnly } from '../../utils/date';

const props = defineProps({
  points: { type: Array, default: () => [] },
});

const { locale } = useI18n();
const activeIdx = ref(null);

const svgWidth = 640;
const svgHeight = 220;
const padLeft = 56;
const padRight = 16;
const padTop = 14;
const padBottom = 16;
const plotWidth = svgWidth - padLeft - padRight;
const plotHeight = svgHeight - padTop - padBottom;

const maxVal = computed(() => {
  let max = 0;
  for (const p of props.points) {
    max = Math.max(max, Number(p.net_sales || 0), Number(p.prev_net_sales || 0));
  }
  return max > 0 ? max * 1.1 : 100;
});

const yTicks = computed(() => {
  const steps = 4;
  return Array.from({ length: steps + 1 }, (_, i) => {
    const ratio = i / steps;
    return {
      y: padTop + plotHeight - ratio * plotHeight,
      value: maxVal.value * ratio,
    };
  });
});

const chartCoords = computed(() => {
  const n = props.points.length;
  if (!n) return [];
  const stepX = n === 1 ? 0 : plotWidth / (n - 1);

  return props.points.map((p, idx) => {
    const x = n === 1 ? padLeft + plotWidth / 2 : padLeft + idx * stepX;
    const yCurrent = padTop + plotHeight - (Number(p.net_sales || 0) / maxVal.value) * plotHeight;
    const yPrev = padTop + plotHeight - (Number(p.prev_net_sales || 0) / maxVal.value) * plotHeight;
    return { ...p, x, yCurrent, yPrev };
  });
});

const hitWidth = computed(() => Math.max(12, plotWidth / Math.max(props.points.length, 1)));

const currentLinePoints = computed(() =>
  chartCoords.value.map((pt) => `${pt.x.toFixed(1)},${pt.yCurrent.toFixed(1)}`).join(' ')
);

const prevLinePoints = computed(() =>
  chartCoords.value.map((pt) => `${pt.x.toFixed(1)},${pt.yPrev.toFixed(1)}`).join(' ')
);

const areaPoints = computed(() => {
  const coords = chartCoords.value;
  if (!coords.length) return '';
  const baselineY = (padTop + plotHeight).toFixed(1);
  const firstX = coords[0].x.toFixed(1);
  const lastX = coords[coords.length - 1].x.toFixed(1);
  return `${firstX},${baselineY} ${currentLinePoints.value} ${lastX},${baselineY}`;
});

const activePoint = computed(() => (activeIdx.value !== null ? props.points[activeIdx.value] : null));
</script>
