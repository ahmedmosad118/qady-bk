<template>
  <div class="space-y-6">
    <!-- Header & Quick Actions -->
    <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
      <div>
        <h1 class="text-2xl font-extrabold leading-tight text-[var(--text)] sm:text-[28px]">
          {{ greeting }}
        </h1>
        <p class="mt-1 text-sm text-[var(--muted)]">
          {{ formattedToday }} — {{ canViewDashboard ? $t('dashboard.summary') : $t('dashboard.workspace.subtitle') }}
        </p>
      </div>

      <div v-if="canViewDashboard" class="flex flex-wrap items-center gap-2">
        <router-link
          to="/pos"
          class="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-[var(--crimson)] px-4 text-sm font-bold text-white shadow-sm transition-colors hover:bg-[var(--crimson-hover)]"
        >
          <ShoppingCart class="h-4 w-4" aria-hidden="true" />
          {{ $t('dashboard.openPos') }}
        </router-link>
        <router-link
          to="/purchase-invoices"
          class="inline-flex h-10 items-center justify-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--card)] px-4 text-sm font-semibold text-[var(--text)] transition-colors hover:border-[var(--crimson)]/35"
        >
          <FilePlus2 class="h-4 w-4 text-[var(--muted)]" aria-hidden="true" />
          {{ $t('dashboard.newPurchaseInvoice') }}
        </router-link>
      </div>
    </div>

    <!-- Non-Admin Workspace View -->
    <template v-if="!canViewDashboard">
      <section class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-6">
        <div class="mb-4 flex items-center justify-between">
          <h2 class="text-base font-extrabold text-[var(--text)]">
            {{ $t('dashboard.workspace.quickAccess') }}
          </h2>
          <span
            v-if="authStore.roles.length"
            class="rounded-full bg-[var(--crimson-soft)] px-2.5 py-0.5 text-xs font-bold text-[var(--crimson)]"
          >
            {{ authStore.roles[0] }}
          </span>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <router-link
            v-for="item in accessibleShortcuts"
            :key="item.to"
            :to="item.to"
            class="group flex items-start gap-3.5 rounded-2xl border border-[var(--border)] bg-[var(--bg)]/50 p-4 transition-all hover:border-[var(--crimson)]/40 hover:bg-[var(--card)]"
          >
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[var(--crimson-soft)] text-[var(--crimson)] transition-transform group-hover:scale-105">
              <component :is="item.icon" class="h-5 w-5" aria-hidden="true" />
            </span>
            <div class="min-w-0 flex-1">
              <p class="text-sm font-bold text-[var(--text)] group-hover:text-[var(--crimson)]">
                {{ item.title }}
              </p>
              <p class="mt-1 text-xs leading-relaxed text-[var(--muted)]">
                {{ item.desc }}
              </p>
            </div>
          </router-link>
        </div>
      </section>
    </template>

    <!-- Global Date Range Controls (Super Admin / Dashboard Permission) -->
    <template v-else>
    <DashboardDateControls
      :preset="dashboardStore.preset"
      :date-from="dashboardStore.dateFrom"
      :date-to="dashboardStore.dateTo"
      :period="data?.period"
      :loading="dashboardStore.loading"
      @update:preset="handlePresetChange"
      @apply-custom="handleCustomApply"
      @refresh="dashboardStore.loadDashboard()"
    />

    <!-- Error State -->
    <div
      v-if="dashboardStore.error && !data"
      class="flex flex-col items-center justify-center rounded-2xl border border-[var(--crimson)]/30 bg-[var(--crimson-soft)]/40 p-8 text-center"
    >
      <AlertCircle class="h-8 w-8 text-[var(--crimson)]" aria-hidden="true" />
      <p class="mt-2 text-sm font-bold text-[var(--text)]">{{ dashboardStore.error }}</p>
      <button
        type="button"
        class="mt-4 inline-flex h-9 items-center rounded-xl bg-[var(--crimson)] px-4 text-sm font-bold text-white hover:bg-[var(--crimson-hover)]"
        @click="dashboardStore.loadDashboard()"
      >
        {{ $t('common.retry') }}
      </button>
    </div>

    <!-- Initial Loading Skeleton -->
    <div v-else-if="dashboardStore.loading && !data" class="grid grid-cols-2 gap-4 xl:grid-cols-4">
      <div
        v-for="n in 8"
        :key="n"
        class="h-32 animate-pulse rounded-2xl border border-[var(--border)] bg-[var(--card)]"
      ></div>
    </div>

    <!-- Dashboard Content -->
    <template v-else-if="data">
      <!-- Executive KPI Cards -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <KpiCard
          v-for="card in kpiCards"
          :key="card.key"
          :label="card.label"
          :value="card.value"
          :unit="card.unit"
          :badge="card.badge"
          :subtitle="card.subtitle"
          :tooltip="card.tooltip"
          :tone="card.tone"
          :icon="card.icon"
        />
      </div>

      <!-- Sales Trend & Product Performance -->
      <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
        <div class="xl:col-span-7">
          <SalesTrendChart :points="data.sales?.trend || []" />
        </div>
        <div class="xl:col-span-5">
          <TopProductsPanel
            :top-selling="data.sales?.top_selling_products || []"
            :highest-revenue="data.sales?.highest_revenue_products || []"
            :top-categories="data.sales?.top_categories || []"
          />
        </div>
      </div>

      <!-- Inventory Intelligence & Financial Overview -->
      <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
        <InventoryOverviewPanel :inventory="data.inventory" />
        <FinancialOverviewPanel :financial="data.financial" />
      </div>

      <!-- Action Center & Smart Business Insights -->
      <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
        <ActionCenterPanel :alerts="data.alerts || []" />
        <BusinessInsightsPanel :insights="data.insights || []" />
      </div>
    </template>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  AlertCircle,
  Banknote,
  FilePlus2,
  PackageCheck,
  Receipt,
  ShoppingBag,
  ShoppingCart,
  TrendingUp,
  User,
  Wallet,
} from 'lucide-vue-next';
import { useAuthStore } from '../stores/auth';
import { useDashboardStore } from '../stores/dashboard';
import { formatMoney } from '../utils/format';
import { formatDateOnly } from '../utils/date';
import DashboardDateControls from '../components/dashboard/DashboardDateControls.vue';
import KpiCard from '../components/dashboard/KpiCard.vue';
import SalesTrendChart from '../components/dashboard/SalesTrendChart.vue';
import TopProductsPanel from '../components/dashboard/TopProductsPanel.vue';
import InventoryOverviewPanel from '../components/dashboard/InventoryOverviewPanel.vue';
import FinancialOverviewPanel from '../components/dashboard/FinancialOverviewPanel.vue';
import ActionCenterPanel from '../components/dashboard/ActionCenterPanel.vue';
import BusinessInsightsPanel from '../components/dashboard/BusinessInsightsPanel.vue';

const { t } = useI18n();
const authStore = useAuthStore();
const dashboardStore = useDashboardStore();

const data = computed(() => dashboardStore.data);
const canViewDashboard = computed(() => authStore.isSuperAdmin || authStore.hasPermission('dashboard.view'));

const accessibleShortcuts = computed(() => {
  const candidates = [
    {
      to: '/pos',
      permission: 'pos.sell',
      icon: ShoppingCart,
      title: t('dashboard.workspace.cards.pos'),
      desc: t('dashboard.workspace.cards.posDesc'),
    },
    {
      to: '/pos/sales',
      permission: 'pos.sales.view',
      icon: Receipt,
      title: t('dashboard.workspace.cards.posSales'),
      desc: t('dashboard.workspace.cards.posSalesDesc'),
    },
    {
      to: '/products',
      permission: 'products.view',
      icon: ShoppingBag,
      title: t('dashboard.workspace.cards.products'),
      desc: t('dashboard.workspace.cards.productsDesc'),
    },
    {
      to: '/purchase-invoices',
      permission: 'purchase_invoices.view',
      icon: FilePlus2,
      title: t('dashboard.workspace.cards.purchases'),
      desc: t('dashboard.workspace.cards.purchasesDesc'),
    },
    {
      to: '/inventory/movements',
      permission: 'inventory.view',
      icon: PackageCheck,
      title: t('dashboard.workspace.cards.inventory'),
      desc: t('dashboard.workspace.cards.inventoryDesc'),
    },
    {
      to: '/expenses',
      permission: 'expenses.view',
      icon: Wallet,
      title: t('dashboard.workspace.cards.expenses'),
      desc: t('dashboard.workspace.cards.expensesDesc'),
    },
  ].filter((item) => authStore.hasPermission(item.permission));

  candidates.push({
    to: '/profile',
    icon: User,
    title: t('dashboard.workspace.cards.profile'),
    desc: t('dashboard.workspace.cards.profileDesc'),
  });

  return candidates;
});

const greeting = computed(() => {
  const key = new Date().getHours() < 12 ? 'dashboard.greetingMorning' : 'dashboard.greetingEvening';
  return t(key, { name: authStore.user?.name || t('header.user') });
});

const formattedToday = computed(() => formatDateOnly(new Date()));

const formatGrowth = (pct) => {
  if (pct === null || pct === undefined) return t('dashboard.kpis.noPrevBaseline');
  const num = Number(pct);
  const sign = num > 0 ? '+' : '';
  return `${sign}${num.toFixed(1)}%`;
};

const kpiCards = computed(() => {
  if (!data.value) return [];
  const sales = data.value.sales?.kpis || {};
  const financial = data.value.financial || {};
  const purchases = financial.purchases || {};
  const expenses = financial.expenses || {};
  const payables = financial.supplier_payables || {};
  const currency = t('common.currency');

  const growthNum = sales.sales_growth_pct !== null ? Number(sales.sales_growth_pct) : null;
  const salesTone = growthNum === null ? 'neutral' : growthNum >= 0 ? 'success' : 'danger';

  return [
    {
      key: 'netSales',
      label: t('dashboard.kpis.netSales'),
      value: formatMoney(sales.net_sales),
      unit: currency,
      badge: formatGrowth(sales.sales_growth_pct),
      subtitle: `${t('dashboard.kpis.invoicesCount', { count: sales.sales_count ?? 0 })} · ${t('dashboard.kpis.returnsCount', { count: sales.returns_count ?? 0 })}`,
      tooltip: t('dashboard.kpis.netSalesTooltip'),
      tone: salesTone,
      icon: Receipt,
    },
    {
      key: 'avgInvoice',
      label: t('dashboard.kpis.avgInvoice'),
      value: formatMoney(sales.average_invoice_value),
      unit: currency,
      badge: t('dashboard.kpis.invoicesCount', { count: sales.sales_count ?? 0 }),
      subtitle: t('dashboard.kpis.vsPrevPeriod'),
      tooltip: t('dashboard.kpis.avgInvoiceTooltip'),
      tone: 'neutral',
      icon: ShoppingBag,
    },
    {
      key: 'estGrossProfit',
      label: t('dashboard.kpis.estGrossProfit'),
      value: formatMoney(sales.estimated_gross_profit),
      unit: currency,
      badge: sales.gross_margin_pct !== null ? t('dashboard.kpis.marginPct', { pct: sales.gross_margin_pct }) : t('dashboard.kpis.estimatedBadge'),
      subtitle: t('dashboard.kpis.estimatedBadge'),
      tooltip: t('dashboard.kpis.estGrossProfitTooltip'),
      tone: Number(sales.estimated_gross_profit) >= 0 ? 'success' : 'danger',
      icon: TrendingUp,
    },
    {
      key: 'postedPurchases',
      label: t('dashboard.kpis.postedPurchases'),
      value: formatMoney(purchases.posted_total),
      unit: currency,
      badge: t('dashboard.kpis.invoicesCount', { count: purchases.posted_count ?? 0 }),
      subtitle: '',
      tooltip: t('dashboard.kpis.postedPurchasesTooltip'),
      tone: 'neutral',
      icon: PackageCheck,
    },
    {
      key: 'postedExpenses',
      label: t('dashboard.kpis.postedExpenses'),
      value: formatMoney(expenses.posted_total),
      unit: currency,
      badge: String(expenses.posted_count ?? 0),
      subtitle: '',
      tooltip: t('dashboard.kpis.postedExpensesTooltip'),
      tone: 'warning',
      icon: Wallet,
    },
    {
      key: 'supplierPayables',
      label: t('dashboard.kpis.supplierPayables'),
      value: formatMoney(payables.outstanding_total),
      unit: currency,
      badge: t('dashboard.kpis.unpaidInvoices', { count: payables.unpaid_count ?? 0 }),
      subtitle: '',
      tooltip: t('dashboard.kpis.supplierPayablesTooltip'),
      tone: Number(payables.overdue_count ?? 0) > 0 ? 'danger' : 'warning',
      icon: Banknote,
    },
  ];
});

const handlePresetChange = (preset) => {
  dashboardStore.loadDashboard({ preset });
};

const handleCustomApply = ({ dateFrom, dateTo }) => {
  dashboardStore.loadDashboard({ preset: 'custom', dateFrom, dateTo });
};

onMounted(() => {
  if (canViewDashboard.value) {
    dashboardStore.loadDashboard();
  }
});
</script>
