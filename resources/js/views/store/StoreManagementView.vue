<template>
  <div class="space-y-4">
    <PageHeader :title="$t('storeManagement.title')" :subtitle="$t('storeManagement.subtitle')">
      <template #actions>
        <button
          v-if="activeTab === 'governorates'"
          type="button"
          class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-[var(--crimson)] px-5 text-sm font-bold text-white shadow-sm shadow-[var(--crimson)]/20 transition-colors hover:bg-[var(--crimson-hover)] cursor-pointer"
          @click="openGovModal()"
        >
          <Plus class="h-[18px] w-[18px]" aria-hidden="true" />
          <span>{{ $t('storeManagement.newGovernorate') }}</span>
        </button>
        <button
          v-else-if="activeTab === 'coupons'"
          type="button"
          class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-[var(--crimson)] px-5 text-sm font-bold text-white shadow-sm shadow-[var(--crimson)]/20 transition-colors hover:bg-[var(--crimson-hover)] cursor-pointer"
          @click="openCouponModal()"
        >
          <Plus class="h-[18px] w-[18px]" aria-hidden="true" />
          <span>{{ $t('storeManagement.newCoupon') }}</span>
        </button>
      </template>
    </PageHeader>

    <!-- Contextual Group Tabs (3 compact tabs for active section, instead of 9 crowded tabs) -->
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[var(--border)] bg-[var(--card)] p-2">
      <div class="flex flex-wrap items-center gap-1.5">
        <button
          v-for="tab in activeGroupTabs"
          :key="tab.key"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold transition-colors cursor-pointer"
          :class="activeTab === tab.key
            ? 'bg-[var(--crimson)] text-white shadow-sm'
            : 'text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]'"
          @click="selectTab(tab.key)"
        >
          <component :is="tab.icon" class="h-4 w-4" aria-hidden="true" />
          <span>{{ $t(tab.label) }}</span>
        </button>
      </div>

      <div class="flex items-center gap-1 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-1">
        <button
          v-for="group in tabGroups"
          :key="group.key"
          type="button"
          class="rounded-lg px-3 py-1.5 text-xs font-bold transition-colors cursor-pointer"
          :class="activeGroupKey === group.key
            ? 'bg-[var(--card)] text-[var(--text)] shadow-xs'
            : 'text-[var(--muted)] hover:text-[var(--text)]'"
          @click="selectTab(group.defaultTab)"
        >
          {{ $t(group.label) }}
        </button>
      </div>
    </div>

    <!-- Tab 1: Governorates -->
    <div v-if="activeTab === 'governorates'" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] p-4">
        <div class="relative w-full sm:w-72">
          <input
            v-model="govFilters.search"
            type="text"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--crimson)] focus:outline-none"
            :placeholder="$t('common.searchPlaceholder')"
            @input="debouncedLoadGovernorates"
          />
        </div>
        <button
          type="button"
          class="inline-flex h-10 items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-xs font-bold text-[var(--text)] hover:bg-[var(--card)] cursor-pointer"
          @click="loadGovernorates(1)"
        >
          <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
          <span>{{ $t('common.refresh') }}</span>
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-start text-sm">
          <thead class="border-b border-[var(--border)] bg-[var(--bg)] text-xs font-bold text-[var(--muted)]">
            <tr>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.governorateName') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.governorateNameEn') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.shippingFee') }}</th>
              <th class="px-5 py-3.5 text-center">{{ $t('common.status') }}</th>
              <th class="px-5 py-3.5 text-end">{{ $t('common.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[var(--border)]">
            <tr v-if="govLoading">
              <td colspan="5" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.loading') }}</td>
            </tr>
            <tr v-else-if="governorates.length === 0">
              <td colspan="5" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.noData') }}</td>
            </tr>
            <tr v-for="gov in governorates" v-else :key="gov.id" class="hover:bg-[var(--bg)]/60">
              <td class="px-5 py-3.5 font-bold text-[var(--text)]">{{ gov.name }}</td>
              <td class="px-5 py-3.5 text-[var(--muted)]">{{ gov.name_en || '—' }}</td>
              <td class="px-5 py-3.5 font-semibold text-[var(--text)]">{{ gov.shipping_fee }} {{ $t('common.currency') }}</td>
              <td class="px-5 py-3.5 text-center">
                <span
                  class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold"
                  :class="gov.is_active ? 'bg-emerald-500/10 text-emerald-600' : 'bg-slate-500/10 text-slate-500'"
                >
                  {{ gov.is_active ? $t('common.active') : $t('common.inactive') }}
                </span>
              </td>
              <td class="px-5 py-3.5 text-end">
                <div class="inline-flex items-center gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg p-1.5 text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] cursor-pointer"
                    :title="$t('common.edit')"
                    @click="openGovModal(gov)"
                  >
                    <Pencil class="h-4 w-4" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    class="rounded-lg p-1.5 text-[var(--muted)] hover:bg-red-500/10 hover:text-red-600 cursor-pointer"
                    :title="$t('common.delete')"
                    @click="deleteGovernorate(gov)"
                  >
                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="govMeta.last_page > 1" class="flex items-center justify-between border-t border-[var(--border)] px-5 py-3 text-xs text-[var(--muted)]">
        <span>{{ $t('common.paginationSummary', { current: govMeta.current_page, last: govMeta.last_page, total: govMeta.total }) }}</span>
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold text-[var(--text)] disabled:opacity-40 cursor-pointer"
            :disabled="govMeta.current_page <= 1"
            @click="loadGovernorates(govMeta.current_page - 1)"
          >
            {{ $t('common.previous') }}
          </button>
          <button
            type="button"
            class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold text-[var(--text)] disabled:opacity-40 cursor-pointer"
            :disabled="govMeta.current_page >= govMeta.last_page"
            @click="loadGovernorates(govMeta.current_page + 1)"
          >
            {{ $t('common.next') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Tab 2: Coupons -->
    <div v-else-if="activeTab === 'coupons'" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] p-4">
        <div class="relative w-full sm:w-72">
          <input
            v-model="couponFilters.search"
            type="text"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--crimson)] focus:outline-none"
            :placeholder="$t('common.searchPlaceholder')"
            @input="debouncedLoadCoupons"
          />
        </div>
        <button
          type="button"
          class="inline-flex h-10 items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-xs font-bold text-[var(--text)] hover:bg-[var(--card)] cursor-pointer"
          @click="loadCoupons(1)"
        >
          <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
          <span>{{ $t('common.refresh') }}</span>
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-start text-sm">
          <thead class="border-b border-[var(--border)] bg-[var(--bg)] text-xs font-bold text-[var(--muted)]">
            <tr>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.couponCode') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('common.name') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.discount') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.validityPeriod') }}</th>
              <th class="px-5 py-3.5 text-center">{{ $t('storeManagement.usagesCount') }}</th>
              <th class="px-5 py-3.5 text-center">{{ $t('common.status') }}</th>
              <th class="px-5 py-3.5 text-end">{{ $t('common.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[var(--border)]">
            <tr v-if="couponLoading">
              <td colspan="7" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.loading') }}</td>
            </tr>
            <tr v-else-if="coupons.length === 0">
              <td colspan="7" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.noData') }}</td>
            </tr>
            <tr v-for="coupon in coupons" v-else :key="coupon.id" class="hover:bg-[var(--bg)]/60">
              <td class="px-5 py-3.5 font-mono font-bold text-[var(--text)]">{{ coupon.code }}</td>
              <td class="px-5 py-3.5 text-[var(--text)]">{{ coupon.name || '—' }}</td>
              <td class="px-5 py-3.5 font-semibold text-[var(--text)]">
                {{ coupon.discount_value }}
                <span>{{ coupon.discount_type === 'percentage' ? '%' : $t('common.currency') }}</span>
              </td>
              <td class="px-5 py-3.5 text-xs text-[var(--muted)]">
                <div>{{ coupon.starts_at ? formatDate(coupon.starts_at) : '—' }} → {{ coupon.ends_at ? formatDate(coupon.ends_at) : '—' }}</div>
              </td>
              <td class="px-5 py-3.5 text-center font-semibold text-[var(--text)]">{{ coupon.usages_count ?? 0 }}</td>
              <td class="px-5 py-3.5 text-center">
                <span
                  class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold"
                  :class="coupon.is_active ? 'bg-emerald-500/10 text-emerald-600' : 'bg-slate-500/10 text-slate-500'"
                >
                  {{ coupon.is_active ? $t('common.active') : $t('common.inactive') }}
                </span>
              </td>
              <td class="px-5 py-3.5 text-end">
                <div class="inline-flex items-center gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg p-1.5 text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] cursor-pointer"
                    :title="$t('common.edit')"
                    @click="openCouponModal(coupon)"
                  >
                    <Pencil class="h-4 w-4" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    class="rounded-lg p-1.5 text-[var(--muted)] hover:bg-red-500/10 hover:text-red-600 cursor-pointer"
                    :title="$t('common.delete')"
                    @click="deleteCoupon(coupon)"
                  >
                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Tab 3: Orders -->
    <div v-else-if="activeTab === 'orders'" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
      <FilterToolbar
        v-model:search="orderFilters.search"
        search-placeholder="بحث برقم الطلب، العميل، أو الهاتف..."
        :active-filters-count="orderActiveFiltersCount"
        @search="debouncedLoadOrders"
        @apply="loadOrders(1)"
        @reset="resetOrderFilters"
      >
        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">{{ $t('common.status') }}</label>
          <select
            v-model="orderFilters.status"
            class="h-11 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none transition focus:border-[var(--crimson)] focus:ring-4 focus:ring-[var(--crimson-soft)]"
          >
            <option value="">{{ $t('storeManagement.allStatuses') }}</option>
            <option v-for="(label, key) in orderStatusLabels" :key="key" :value="key">{{ label }}</option>
          </select>
        </div>

        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.shippingCompany') }}</label>
          <select
            v-model="orderFilters.shipping_company_id"
            class="h-11 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none transition focus:border-[var(--crimson)] focus:ring-4 focus:ring-[var(--crimson-soft)]"
          >
            <option value="">{{ $t('storeManagement.allShippingCompanies') }}</option>
            <option v-for="c in shippingCompanies" :key="c.id" :value="c.id">{{ c.name }}</option>
          </select>
        </div>

        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.collectionStatus') }}</label>
          <select
            v-model="orderFilters.collection_status"
            class="h-11 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none transition focus:border-[var(--crimson)] focus:ring-4 focus:ring-[var(--crimson-soft)]"
          >
            <option value="">{{ $t('storeManagement.allCollectionStatuses') }}</option>
            <option v-for="csKey in collectionStatusKeys" :key="csKey" :value="csKey">
              {{ $t(`storeManagement.collectionStatuses.${csKey}`) }}
            </option>
          </select>
        </div>

        <template #actions>
          <button
            type="button"
            class="inline-flex h-11 items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-xs font-bold text-[var(--text)] hover:bg-[var(--card)] cursor-pointer"
            @click="loadOrders(orderMeta.current_page)"
          >
            <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ $t('common.refresh') }}</span>
          </button>
        </template>
      </FilterToolbar>

      <div class="overflow-x-auto">
        <table class="w-full text-start text-sm">
          <thead class="border-b border-[var(--border)] bg-[var(--bg)] text-xs font-bold text-[var(--muted)]">
            <tr>
              <th class="px-5 py-3.5 text-start whitespace-nowrap">{{ $t('storeManagement.orderDetailsTitle', { number: '' }) }}</th>
              <th class="px-5 py-3.5 text-start whitespace-nowrap">{{ $t('storeManagement.customerColumn') }}</th>
              <th class="px-5 py-3.5 text-start whitespace-nowrap">{{ $t('storeManagement.shippingCompany') }}</th>
              <th class="px-5 py-3.5 text-start whitespace-nowrap">{{ $t('storeManagement.totalColumn') }}</th>
              <th class="px-5 py-3.5 text-center whitespace-nowrap">{{ $t('common.status') }}</th>
              <th class="px-5 py-3.5 text-center whitespace-nowrap">{{ $t('storeManagement.collectionStatus') }}</th>
              <th class="px-5 py-3.5 text-start whitespace-nowrap">{{ $t('storeManagement.dateColumn') }}</th>
              <th class="px-5 py-3.5 text-end whitespace-nowrap">{{ $t('common.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[var(--border)]">
            <tr v-if="orderLoading">
              <td colspan="8" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.loading') }}</td>
            </tr>
            <tr v-else-if="orders.length === 0">
              <td colspan="8" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.noData') }}</td>
            </tr>
            <tr v-for="order in orders" v-else :key="order.id" class="transition-colors hover:bg-[var(--bg)]/60">
              <td class="px-5 py-3.5 whitespace-nowrap">
                <button
                  type="button"
                  class="font-mono text-xs font-extrabold text-[var(--text)] hover:text-[var(--crimson)] hover:underline cursor-pointer"
                  @click="openOrderModal(order)"
                >
                  <span dir="ltr" class="inline-block">{{ order.order_number }}</span>
                </button>
              </td>
              <td class="px-5 py-3.5">
                <div class="font-bold text-[var(--text)] whitespace-nowrap">{{ order.customer_name }}</div>
                <div class="mt-0.5 text-xs text-[var(--muted)]">
                  <span dir="ltr" class="inline-block font-mono">{{ order.phone }}</span>
                </div>
              </td>
              <td class="px-5 py-3.5 whitespace-nowrap">
                <div class="font-semibold text-[var(--text)]">{{ order.shipping_company?.name || $t('storeManagement.noShippingCompany') }}</div>
                <div v-if="order.tracking_number" class="mt-0.5 font-mono text-xs text-[var(--muted)]" dir="ltr">{{ order.tracking_number }}</div>
              </td>
              <td class="px-5 py-3.5 font-bold text-[var(--text)] tabular-nums whitespace-nowrap">{{ order.total }} {{ $t('common.currency') }}</td>
              <td class="px-5 py-3.5 text-center whitespace-nowrap">
                <span
                  class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold"
                  :class="orderStatusClasses[order.status] || 'bg-slate-500/10 text-slate-600'"
                >
                  {{ orderStatusLabels[order.status] || order.status }}
                </span>
              </td>
              <td class="px-5 py-3.5 text-center whitespace-nowrap">
                <span
                  class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold"
                  :class="collectionStatusClasses[order.collection_status] || 'bg-slate-500/10 text-slate-500'"
                >
                  {{ $t(`storeManagement.collectionStatuses.${order.collection_status || 'not_applicable'}`) }}
                </span>
              </td>
              <td class="px-5 py-3.5 text-xs text-[var(--muted)] whitespace-nowrap">{{ formatDate(order.created_at) }}</td>
              <td class="px-5 py-3.5 text-end whitespace-nowrap">
                <button
                  type="button"
                  class="inline-flex items-center gap-1.5 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-3 py-1.5 text-xs font-bold text-[var(--text)] transition-colors hover:border-[var(--crimson)] hover:text-[var(--crimson)] cursor-pointer"
                  @click="openOrderModal(order)"
                >
                  <Eye class="h-3.5 w-3.5" aria-hidden="true" />
                  <span>{{ $t('storeManagement.viewDetails') }}</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="orderMeta.last_page > 1" class="flex items-center justify-between border-t border-[var(--border)] px-5 py-3 text-xs text-[var(--muted)]">
        <span>{{ $t('common.page') }} {{ orderMeta.current_page }} / {{ orderMeta.last_page }} ({{ orderMeta.total }})</span>
        <div class="flex items-center gap-2">
          <button
            type="button"
            :disabled="orderMeta.current_page <= 1"
            class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold disabled:opacity-40 cursor-pointer"
            @click="loadOrders(orderMeta.current_page - 1)"
          >
            {{ $t('common.previous') }}
          </button>
          <button
            type="button"
            :disabled="orderMeta.current_page >= orderMeta.last_page"
            class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold disabled:opacity-40 cursor-pointer"
            @click="loadOrders(orderMeta.current_page + 1)"
          >
            {{ $t('common.next') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Tab 4: Store Status -->
    <div v-if="activeTab === 'status'" class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-5 sm:p-6">
      <div class="mb-5 border-b border-[var(--border)] pb-4">
        <h2 class="text-base font-bold text-[var(--text)]">{{ $t('storeManagement.statusTitle') }}</h2>
        <p class="mt-1 text-xs text-[var(--muted)]">{{ $t('storeManagement.statusSubtitle') }}</p>
      </div>

      <div v-if="statusLoading" class="py-10 text-center text-sm text-[var(--muted)]">
        {{ $t('common.loading') }}
      </div>

      <form v-else class="space-y-6" @submit.prevent="saveStoreStatus">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
          <label
            v-for="option in statusModeOptions"
            :key="option.value"
            class="flex cursor-pointer flex-col gap-1.5 rounded-xl border p-4 transition-colors"
            :class="statusForm.mode === option.value
              ? 'border-[var(--crimson)] bg-[var(--crimson)]/5'
              : 'border-[var(--border)] bg-[var(--bg)] hover:border-[var(--crimson)]/50'"
          >
            <div class="flex items-center gap-2.5">
              <input
                v-model="statusForm.mode"
                type="radio"
                name="store_status_mode"
                :value="option.value"
                class="h-4 w-4 accent-[var(--crimson)]"
              />
              <span class="text-sm font-bold text-[var(--text)]">{{ $t(option.label) }}</span>
            </div>
            <p class="ps-6 text-xs leading-relaxed text-[var(--muted)]">{{ $t(option.desc) }}</p>
          </label>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">
              {{ $t('storeManagement.comingSoonMessageLabel') }}
            </label>
            <textarea
              v-model="statusForm.coming_soon_message"
              rows="4"
              maxlength="1000"
              class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3.5 text-sm text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--crimson)] focus:outline-none"
              :placeholder="$t('storeManagement.comingSoonMessagePlaceholder')"
            />
          </div>
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">
              {{ $t('storeManagement.maintenanceMessageLabel') }}
            </label>
            <textarea
              v-model="statusForm.maintenance_message"
              rows="4"
              maxlength="1000"
              class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3.5 text-sm text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--crimson)] focus:outline-none"
              :placeholder="$t('storeManagement.maintenanceMessagePlaceholder')"
            />
          </div>
        </div>

        <div class="flex justify-end">
          <button
            type="submit"
            :disabled="statusSaving"
            class="inline-flex h-10 items-center justify-center rounded-xl bg-[var(--crimson)] px-6 text-sm font-bold text-white hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
          >
            {{ statusSaving ? $t('common.saving') : $t('common.save') }}
          </button>
        </div>
      </form>
    </div>

    <!-- Tab 5: Site Sections -->
    <StoreSectionsTab v-else-if="activeTab === 'sections'" />

    <!-- Tab 6: Store Pages & Contact Us -->
    <StorePagesTab v-else-if="activeTab === 'pages'" />

    <!-- Tab 7: Store Contact Messages Inbox -->
    <StoreContactMessagesTab v-else-if="activeTab === 'contactMessages'" />

    <!-- Tab 6: Shipping Companies -->
    <ShippingCompaniesTab v-else-if="activeTab === 'shippingCompanies'" @updated="loadShippingCompanies" />

    <!-- Tab 7: Shipping Remittances -->
    <ShippingRemittancesTab v-else-if="activeTab === 'shippingRemittances'" @updated="loadOrders(orderMeta.current_page)" />

    <!-- Tab 8: Shipping Collections Reports -->
    <ShippingCollectionsReportTab v-else-if="activeTab === 'shippingReports'" />

    <!-- Governorate Modal -->
    <AppModal
      :open="govModal.open"
      :title="govModal.editing ? $t('storeManagement.editGovernorate') : $t('storeManagement.newGovernorate')"
      @close="govModal.open = false"
    >
      <form class="space-y-4 p-5" @submit.prevent="saveGovernorate">
        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.governorateName') }}</label>
          <input
            v-model="govForm.name"
            type="text"
            required
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </div>
        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.governorateNameEn') }}</label>
          <input
            v-model="govForm.name_en"
            type="text"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.shippingFee') }}</label>
            <input
              v-model="govForm.shipping_fee"
              type="number"
              step="0.01"
              min="0"
              required
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sortOrder') }}</label>
            <input
              v-model.number="govForm.sort_order"
              type="number"
              min="0"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
        </div>
        <label class="flex items-center gap-2 text-sm font-semibold text-[var(--text)] cursor-pointer">
          <input v-model="govForm.is_active" type="checkbox" class="h-4 w-4 accent-[var(--crimson)]" />
          <span>{{ $t('common.active') }}</span>
        </label>
        <div class="flex justify-end gap-2 pt-2">
          <button
            type="button"
            class="h-10 rounded-xl border border-[var(--border)] px-4 text-sm font-bold text-[var(--text)] cursor-pointer"
            @click="govModal.open = false"
          >
            {{ $t('common.cancel') }}
          </button>
          <button
            type="submit"
            :disabled="govSaving"
            class="h-10 rounded-xl bg-[var(--crimson)] px-5 text-sm font-bold text-white hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
          >
            {{ $t('common.save') }}
          </button>
        </div>
      </form>
    </AppModal>

    <!-- Coupon Modal -->
    <AppModal
      :open="couponModal.open"
      :title="couponModal.editing ? $t('storeManagement.editCoupon') : $t('storeManagement.newCoupon')"
      @close="couponModal.open = false"
    >
      <form class="space-y-4 p-5" @submit.prevent="saveCoupon">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.couponCode') }}</label>
            <input
              v-model="couponForm.code"
              type="text"
              required
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 font-mono text-sm uppercase text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('common.name') }}</label>
            <input
              v-model="couponForm.name"
              type="text"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.discountType') }}</label>
            <select
              v-model="couponForm.discount_type"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            >
              <option value="percentage">{{ $t('storeManagement.percentage') }}</option>
              <option value="fixed">{{ $t('storeManagement.fixedAmount') }}</option>
            </select>
          </div>
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.discountValue') }}</label>
            <input
              v-model="couponForm.discount_value"
              type="number"
              step="0.01"
              min="0.01"
              required
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.startsAt') }}</label>
            <input
              v-model="couponForm.starts_at"
              type="datetime-local"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.endsAt') }}</label>
            <input
              v-model="couponForm.ends_at"
              type="datetime-local"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.usageLimit') }}</label>
            <input
              v-model="couponForm.usage_limit"
              type="number"
              min="1"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.usageLimitPerCustomer') }}</label>
            <input
              v-model="couponForm.usage_limit_per_customer"
              type="number"
              min="1"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
        </div>
        <label class="flex items-center gap-2 text-sm font-semibold text-[var(--text)] cursor-pointer">
          <input v-model="couponForm.is_active" type="checkbox" class="h-4 w-4 accent-[var(--crimson)]" />
          <span>{{ $t('common.active') }}</span>
        </label>
        <div class="flex justify-end gap-2 pt-2">
          <button
            type="button"
            class="h-10 rounded-xl border border-[var(--border)] px-4 text-sm font-bold text-[var(--text)] cursor-pointer"
            @click="couponModal.open = false"
          >
            {{ $t('common.cancel') }}
          </button>
          <button
            type="submit"
            :disabled="couponSaving"
            class="h-10 rounded-xl bg-[var(--crimson)] px-5 text-sm font-bold text-white hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
          >
            {{ $t('common.save') }}
          </button>
        </div>
      </form>
    </AppModal>

    <!-- Order Details & Status Drawer -->
    <AppDrawer
      :open="orderModal.open"
      :title="orderModal.order ? $t('storeManagement.orderDetailsTitle', { number: orderModal.order.order_number }) : $t('storeManagement.viewDetails')"
      side="end"
      width-class="max-w-2xl"
      @close="orderModal.open = false"
    >
      <div v-if="orderModal.order" class="space-y-5 text-sm">
        <div class="grid gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-4 sm:grid-cols-2">
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.recipientLabel') }}</span>
            <strong class="text-[var(--text)]">{{ orderModal.order.customer_name }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.phoneLabel') }}</span>
            <strong class="text-[var(--text)]" dir="ltr">{{ orderModal.order.phone }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.governorateRegionLabel') }}</span>
            <strong class="text-[var(--text)]">
              {{ orderModal.order.governorate_name || '—' }}
              <template v-if="orderModal.order.city"> · {{ orderModal.order.city }}</template>
            </strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.paymentMethodLabel') }}</span>
            <strong class="text-[var(--text)]">
              {{ orderModal.order.payment_method === 'card' ? $t('storeManagement.paymentCardLabel') : $t('storeManagement.paymentCashLabel') }}
            </strong>
          </div>
          <div class="sm:col-span-2">
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.addressDetailsLabel') }}</span>
            <strong class="text-[var(--text)]">{{ orderModal.order.address }}</strong>
          </div>
        </div>

        <!-- Shipping Assignment Form -->
        <form class="space-y-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-4" @submit.prevent="saveOrderShipping">
          <h3 class="text-xs font-extrabold text-[var(--text)]">{{ $t('storeManagement.shippingAssignment') }}</h3>
          <div class="grid gap-3 sm:grid-cols-3">
            <div>
              <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.shippingCompany') }}</label>
              <select
                v-model="orderShippingForm.shipping_company_id"
                class="h-9 w-full rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 text-xs text-[var(--text)]"
              >
                <option value="">{{ $t('storeManagement.noShippingCompany') }}</option>
                <option v-for="c in shippingCompanies" :key="c.id" :value="c.id">{{ c.name }}</option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.trackingNumber') }}</label>
              <input
                v-model="orderShippingForm.tracking_number"
                type="text"
                dir="ltr"
                class="h-9 w-full rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 text-xs text-[var(--text)]"
              />
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.actualShippingCost') }}</label>
              <input
                v-model="orderShippingForm.actual_shipping_cost"
                type="number"
                step="0.01"
                min="0"
                dir="ltr"
                class="h-9 w-full rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 text-xs text-[var(--text)]"
              />
            </div>
          </div>
          <div class="flex justify-end">
            <button
              type="submit"
              :disabled="shippingSaving"
              class="h-9 rounded-lg border border-[var(--border)] bg-[var(--card)] px-4 text-xs font-bold text-[var(--text)] hover:border-[var(--crimson)] hover:text-[var(--crimson)] disabled:opacity-50 cursor-pointer"
            >
              {{ shippingSaving ? $t('common.saving') : $t('storeManagement.saveShippingDetails') }}
            </button>
          </div>
        </form>

        <!-- COD Collection Summary -->
        <div class="space-y-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-4">
          <div class="flex items-center justify-between">
            <h3 class="text-xs font-extrabold text-[var(--text)]">{{ $t('storeManagement.collectionSummary') }}</h3>
            <span
              class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold"
              :class="collectionStatusClasses[orderModal.order.collection_status] || 'bg-slate-500/10 text-slate-500'"
            >
              {{ $t(`storeManagement.collectionStatuses.${orderModal.order.collection_status || 'not_applicable'}`) }}
            </span>
          </div>
          <div class="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
            <div>
              <span class="block text-[var(--muted)]">{{ $t('storeManagement.totalCodDue') }}</span>
              <strong class="text-[var(--text)] tabular-nums">{{ Number(orderModal.order.cod_due_amount || 0).toFixed(2) }}</strong>
            </div>
            <div>
              <span class="block text-[var(--muted)]">{{ $t('storeManagement.totalRemitted') }}</span>
              <strong class="text-emerald-600 tabular-nums">{{ Number(orderModal.order.remitted_amount || 0).toFixed(2) }}</strong>
            </div>
            <div>
              <span class="block text-[var(--muted)]">{{ $t('storeManagement.totalDeducted') }}</span>
              <strong class="text-amber-600 tabular-nums">{{ Number(orderModal.order.deducted_amount || 0).toFixed(2) }}</strong>
            </div>
            <div>
              <span class="block text-[var(--muted)]">{{ $t('storeManagement.remainingBalance') }}</span>
              <strong class="text-[var(--crimson)] tabular-nums">{{ Number(orderModal.order.remaining_balance || 0).toFixed(2) }}</strong>
            </div>
          </div>

          <div v-if="orderModal.order.remittances?.length" class="border-t border-[var(--border)] pt-2.5">
            <span class="mb-1.5 block text-[11px] font-bold text-[var(--muted)]">{{ $t('storeManagement.linkedRemittances') }}</span>
            <div class="space-y-1 text-xs">
              <div v-for="rem in orderModal.order.remittances" :key="rem.id" class="flex items-center justify-between">
                <span class="font-mono font-bold text-[var(--text)]" dir="ltr">{{ rem.remittance_number }}</span>
                <span class="text-[var(--muted)]">{{ rem.remittance_date }} · {{ Number(rem.settled_amount).toFixed(2) }} {{ $t('common.currency') }}</span>
              </div>
            </div>
          </div>

          <div v-if="orderModal.order.journal_entries?.length" class="border-t border-[var(--border)] pt-2.5">
            <span class="mb-1.5 block text-[11px] font-bold text-[var(--muted)]">{{ $t('storeManagement.linkedJournalEntries') }}</span>
            <div class="space-y-1 text-xs">
              <div v-for="je in orderModal.order.journal_entries" :key="je.id" class="flex items-center justify-between">
                <span class="font-mono font-bold text-[var(--text)]" dir="ltr">{{ je.entry_number }}</span>
                <span class="text-[var(--muted)]">{{ je.entry_date }} · {{ je.source_sub_type }}</span>
              </div>
            </div>
          </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-[var(--border)]">
          <table class="w-full text-start text-xs">
            <thead class="border-b border-[var(--border)] bg-[var(--bg)] font-bold text-[var(--muted)]">
              <tr>
                <th class="px-3 py-2.5 text-start">{{ $t('storeManagement.bookColumn') }}</th>
                <th class="px-3 py-2.5 text-center">{{ $t('storeManagement.qtyColumn') }}</th>
                <th class="px-3 py-2.5 text-start">{{ $t('storeManagement.unitPriceColumn') }}</th>
                <th class="px-3 py-2.5 text-end">{{ $t('storeManagement.lineTotalColumn') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--border)]">
              <tr v-for="item in orderModal.order.items" :key="item.id">
                <td class="px-3 py-2.5 font-semibold text-[var(--text)]">{{ item.product_name }}</td>
                <td class="px-3 py-2.5 text-center">{{ item.qty }}</td>
                <td class="px-3 py-2.5">{{ item.unit_price }} {{ $t('common.currency') }}</td>
                <td class="px-3 py-2.5 text-end font-bold">{{ item.line_total }} {{ $t('common.currency') }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="space-y-1.5 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-4 text-xs">
          <div class="flex justify-between">
            <span class="text-[var(--muted)]">{{ $t('storeManagement.subtotalLabel') }}</span>
            <span class="font-bold">{{ orderModal.order.subtotal }} {{ $t('common.currency') }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-[var(--muted)]">{{ $t('storeManagement.shippingLabel') }}</span>
            <span class="font-bold">{{ orderModal.order.shipping_fee }} {{ $t('common.currency') }}</span>
          </div>
          <div v-if="orderModal.order.discount_amount > 0" class="flex justify-between text-emerald-600">
            <span>{{ $t('storeManagement.discountLabel', { code: orderModal.order.coupon_code }) }}</span>
            <span class="font-bold">- {{ orderModal.order.discount_amount }} {{ $t('common.currency') }}</span>
          </div>
          <div class="flex justify-between border-t border-[var(--border)] pt-2 text-sm font-extrabold text-[var(--crimson)]">
            <span>{{ $t('storeManagement.totalDueLabel') }}</span>
            <span>{{ orderModal.order.total }} {{ $t('common.currency') }}</span>
          </div>
        </div>

        <form class="space-y-3 border-t border-[var(--border)] pt-4" @submit.prevent="saveOrderStatus">
          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.updateOrderStatusLabel') }}</label>
              <select
                v-model="orderStatusForm.status"
                class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
              >
                <option v-for="(label, key) in orderStatusLabels" :key="key" :value="key">{{ label }}</option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.notesOptionalLabel') }}</label>
              <input
                v-model="orderStatusForm.notes"
                type="text"
                class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                :placeholder="$t('storeManagement.notesPlaceholder')"
              />
            </div>
          </div>

          <div class="flex justify-end gap-2">
            <button
              type="button"
              class="h-10 rounded-xl border border-[var(--border)] px-4 text-xs font-bold text-[var(--text)] cursor-pointer"
              @click="orderModal.open = false"
            >
              {{ $t('common.cancel') }}
            </button>
            <button
              type="submit"
              :disabled="orderSaving"
              class="h-10 rounded-xl bg-[var(--crimson)] px-5 text-xs font-bold text-white hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
            >
              {{ orderSaving ? $t('common.saving') : $t('storeManagement.saveStatusBtn') }}
            </button>
          </div>
        </form>
      </div>
    </AppDrawer>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { BarChart3, Eye, FileText, Landmark, LayoutGrid, Mail, MapPin, Package, Pencil, Plus, RefreshCw, SlidersHorizontal, TicketPercent, Trash2, Truck } from 'lucide-vue-next';
import api from '../../services/api';
import { useStoreNotificationsStore } from '../../stores/storeNotifications';
import { formatDate } from '../../utils/date';
import PageHeader from '../../components/ui/PageHeader.vue';
import AppModal from '../../components/ui/AppModal.vue';
import AppDrawer from '../../components/ui/AppDrawer.vue';
import FilterToolbar from '../../components/ui/FilterToolbar.vue';
import StoreSectionsTab from '../../components/store/StoreSectionsTab.vue';
import StorePagesTab from '../../components/store/StorePagesTab.vue';
import StoreContactMessagesTab from '../../components/store/StoreContactMessagesTab.vue';
import ShippingCompaniesTab from '../../components/store/ShippingCompaniesTab.vue';
import ShippingRemittancesTab from '../../components/store/ShippingRemittancesTab.vue';
import ShippingCollectionsReportTab from '../../components/store/ShippingCollectionsReportTab.vue';
import alert from '../../services/alert';

const { t } = useI18n();

const route = useRoute();
const router = useRouter();
const storeNotifications = useStoreNotificationsStore();

const validTabs = ['governorates', 'coupons', 'orders', 'shippingCompanies', 'shippingRemittances', 'shippingReports', 'status', 'sections', 'pages', 'contactMessages'];
const initialTab = validTabs.includes(String(route.query.tab || ''))
  ? String(route.query.tab)
  : 'governorates';
const activeTab = ref(initialTab);
const tabs = [
  { key: 'orders', group: 'orders', label: 'storeManagement.ordersTab', icon: Package },
  { key: 'governorates', group: 'orders', label: 'storeManagement.governoratesTab', icon: MapPin },
  { key: 'coupons', group: 'orders', label: 'storeManagement.couponsTab', icon: TicketPercent },
  { key: 'shippingCompanies', group: 'shipping', label: 'storeManagement.shippingCompaniesTab', icon: Truck },
  { key: 'shippingRemittances', group: 'shipping', label: 'storeManagement.shippingRemittancesTab', icon: Landmark },
  { key: 'shippingReports', group: 'shipping', label: 'storeManagement.shippingReportsTab', icon: BarChart3 },
  { key: 'sections', group: 'website', label: 'storeManagement.sectionsTab', icon: LayoutGrid },
  { key: 'pages', group: 'website', label: 'storeManagement.pagesTab', icon: FileText },
  { key: 'contactMessages', group: 'website', label: 'storeManagement.contactMessagesTab', icon: Mail },
  { key: 'status', group: 'website', label: 'storeManagement.statusTab', icon: SlidersHorizontal },
];

const tabGroups = [
  { key: 'orders', label: 'nav.storeOrdersSection', defaultTab: 'orders' },
  { key: 'shipping', label: 'nav.storeShippingSection', defaultTab: 'shippingCompanies' },
  { key: 'website', label: 'nav.storeWebsiteSection', defaultTab: 'sections' },
];

const activeGroupKey = computed(
  () => tabs.find((item) => item.key === activeTab.value)?.group || 'orders'
);

const activeGroupTabs = computed(
  () => tabs.filter((item) => item.group === activeGroupKey.value)
);

const selectTab = (tabKey) => {
  if (!validTabs.includes(tabKey)) return;
  activeTab.value = tabKey;
  if (route.query.tab !== tabKey) {
    router.replace({ query: { ...route.query, tab: tabKey } });
  }
};

// Store status settings state
const statusLoading = ref(false);
const statusSaving = ref(false);
const statusForm = reactive({
  mode: 'live',
  coming_soon_message: '',
  maintenance_message: '',
});
const statusModeOptions = [
  { value: 'live', label: 'storeManagement.statusModeLive', desc: 'storeManagement.statusModeLiveDesc' },
  { value: 'coming_soon', label: 'storeManagement.statusModeComingSoon', desc: 'storeManagement.statusModeComingSoonDesc' },
  { value: 'maintenance', label: 'storeManagement.statusModeMaintenance', desc: 'storeManagement.statusModeMaintenanceDesc' },
];

// Governorates state
const governorates = ref([]);
const govLoading = ref(false);
const govSaving = ref(false);
const govFilters = reactive({ search: '' });
const govMeta = reactive({ current_page: 1, last_page: 1, total: 0 });
const govModal = reactive({ open: false, editing: null });
const govForm = reactive({ name: '', name_en: '', shipping_fee: '60.00', sort_order: 0, is_active: true });

// Coupons state
const coupons = ref([]);
const couponLoading = ref(false);
const couponSaving = ref(false);
const couponFilters = reactive({ search: '' });
const couponModal = reactive({ open: false, editing: null });
const couponForm = reactive({
  code: '',
  name: '',
  discount_type: 'percentage',
  discount_value: '10',
  starts_at: '',
  ends_at: '',
  usage_limit: '',
  usage_limit_per_customer: 1,
  is_active: true,
});

let govTimer = null;
let couponTimer = null;
let orderTimer = null;

// Orders state
const orders = ref([]);
const shippingCompanies = ref([]);
const orderLoading = ref(false);
const orderSaving = ref(false);
const shippingSaving = ref(false);
const orderFilters = reactive({ search: '', status: '', shipping_company_id: '', collection_status: '' });
const orderActiveFiltersCount = computed(() =>
  (orderFilters.status ? 1 : 0) + (orderFilters.shipping_company_id ? 1 : 0) + (orderFilters.collection_status ? 1 : 0)
);
const orderMeta = reactive({ current_page: 1, last_page: 1, total: 0 });
const orderModal = reactive({ open: false, order: null });
const orderStatusForm = reactive({ status: 'pending', notes: '' });
const orderShippingForm = reactive({ shipping_company_id: '', tracking_number: '', actual_shipping_cost: '' });

const collectionStatusKeys = ['not_applicable', 'pending_collection', 'partially_remitted', 'fully_remitted', 'reconciliation_required'];

const orderStatusLabels = computed(() => ({
  pending: t('storeManagement.orderStatuses.pending'),
  confirmed: t('storeManagement.orderStatuses.confirmed'),
  processing: t('storeManagement.orderStatuses.processing'),
  shipped: t('storeManagement.orderStatuses.shipped'),
  delivered: t('storeManagement.orderStatuses.delivered'),
  cancelled: t('storeManagement.orderStatuses.cancelled'),
  returned: t('storeManagement.orderStatuses.returned'),
}));

const orderStatusClasses = {
  pending: 'bg-amber-500/10 text-amber-700',
  confirmed: 'bg-sky-500/10 text-sky-700',
  processing: 'bg-indigo-500/10 text-indigo-700',
  shipped: 'bg-purple-500/10 text-purple-700',
  delivered: 'bg-emerald-500/10 text-emerald-700',
  cancelled: 'bg-red-500/10 text-red-700',
  returned: 'bg-orange-500/10 text-orange-700',
};

const collectionStatusClasses = {
  not_applicable: 'bg-slate-500/10 text-slate-500',
  pending_collection: 'bg-amber-500/10 text-amber-700',
  partially_remitted: 'bg-sky-500/10 text-sky-700',
  fully_remitted: 'bg-emerald-500/10 text-emerald-700',
  reconciliation_required: 'bg-red-500/10 text-red-700',
};

const debouncedLoadOrders = () => {
  clearTimeout(orderTimer);
  orderTimer = setTimeout(() => loadOrders(1), 300);
};

const resetOrderFilters = () => {
  orderFilters.search = '';
  orderFilters.status = '';
  orderFilters.shipping_company_id = '';
  orderFilters.collection_status = '';
  loadOrders(1);
};

const loadShippingCompanies = async () => {
  try {
    const { data } = await api.get('/shipping-companies', { params: { per_page: 100 } });
    shippingCompanies.value = data.data || [];
  } catch {
    shippingCompanies.value = [];
  }
};

const loadOrders = async (page = 1) => {
  orderLoading.value = true;
  try {
    const { data } = await api.get('/store/orders', {
      params: {
        page,
        per_page: 15,
        search: orderFilters.search || undefined,
        status: orderFilters.status || undefined,
        shipping_company_id: orderFilters.shipping_company_id || undefined,
        collection_status: orderFilters.collection_status || undefined,
      },
    });
    orders.value = data.data || [];
    Object.assign(orderMeta, data.meta || { current_page: 1, last_page: 1, total: 0 });
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    orderLoading.value = false;
  }
};

const openOrderModal = async (order) => {
  orderModal.order = order;
  orderStatusForm.status = order.status || 'pending';
  orderStatusForm.notes = order.notes || '';
  orderShippingForm.shipping_company_id = order.shipping_company_id || '';
  orderShippingForm.tracking_number = order.tracking_number || '';
  orderShippingForm.actual_shipping_cost = order.actual_shipping_cost ?? '';
  orderModal.open = true;

  try {
    const { data } = await api.get(`/store/orders/${order.id}`);
    if (data?.data) {
      orderModal.order = data.data;
      orderShippingForm.shipping_company_id = data.data.shipping_company_id || '';
      orderShippingForm.tracking_number = data.data.tracking_number || '';
      orderShippingForm.actual_shipping_cost = data.data.actual_shipping_cost ?? '';
    }
  } catch {
    // Keep initial summary if detail reload fails
  }
};

const saveOrderShipping = async () => {
  if (!orderModal.order) return;
  shippingSaving.value = true;
  try {
    const { data } = await api.patch(`/store/orders/${orderModal.order.id}/shipping`, {
      shipping_company_id: orderShippingForm.shipping_company_id ? Number(orderShippingForm.shipping_company_id) : null,
      tracking_number: orderShippingForm.tracking_number || null,
      actual_shipping_cost: orderShippingForm.actual_shipping_cost !== '' ? Number(orderShippingForm.actual_shipping_cost) : null,
    });
    if (data?.data) {
      orderModal.order = data.data;
    }
    alert.success({ title: t('common.successSave') });
    await loadOrders(orderMeta.current_page);
  } catch (err) {
    const errors = err.response?.data?.errors;
    const msg = errors ? Object.values(errors)[0]?.[0] : err.response?.data?.message;
    alert.error({ title: t('common.errorTitle'), text: msg || '' });
  } finally {
    shippingSaving.value = false;
  }
};

const saveOrderStatus = async () => {
  if (!orderModal.order) return;
  orderSaving.value = true;
  try {
    const { data } = await api.patch(`/store/orders/${orderModal.order.id}/status`, {
      status: orderStatusForm.status,
      notes: orderStatusForm.notes || null,
      shipping_company_id: orderShippingForm.shipping_company_id ? Number(orderShippingForm.shipping_company_id) : null,
      tracking_number: orderShippingForm.tracking_number || null,
    });
    if (data?.data) {
      orderModal.order = data.data;
    }
    alert.success({ title: t('common.successSave') });
    orderModal.open = false;
    await Promise.all([
      loadOrders(orderMeta.current_page),
      storeNotifications.fetchPendingOrders(),
    ]);
  } catch (err) {
    const errors = err.response?.data?.errors;
    const msg = errors ? Object.values(errors)[0]?.[0] : err.response?.data?.message;
    alert.error({ title: t('common.errorTitle'), text: msg || '' });
  } finally {
    orderSaving.value = false;
  }
};

const debouncedLoadGovernorates = () => {
  clearTimeout(govTimer);
  govTimer = setTimeout(() => loadGovernorates(1), 300);
};

const debouncedLoadCoupons = () => {
  clearTimeout(couponTimer);
  couponTimer = setTimeout(() => loadCoupons(1), 300);
};

const loadGovernorates = async (page = 1) => {
  govLoading.value = true;
  try {
    const { data } = await api.get('/governorates', {
      params: { page, per_page: 15, search: govFilters.search || undefined },
    });
    governorates.value = data.data || [];
    Object.assign(govMeta, data.meta || { current_page: 1, last_page: 1, total: 0 });
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    govLoading.value = false;
  }
};

const openGovModal = (gov = null) => {
  govModal.editing = gov;
  govForm.name = gov?.name ?? '';
  govForm.name_en = gov?.name_en ?? '';
  govForm.shipping_fee = gov?.shipping_fee ?? '60.00';
  govForm.sort_order = gov?.sort_order ?? 0;
  govForm.is_active = gov ? Boolean(gov.is_active) : true;
  govModal.open = true;
};

const saveGovernorate = async () => {
  govSaving.value = true;
  try {
    if (govModal.editing) {
      await api.put(`/governorates/${govModal.editing.id}`, govForm);
    } else {
      await api.post('/governorates', govForm);
    }
    alert.success({ title: t('common.successSave') });
    govModal.open = false;
    await loadGovernorates(govMeta.current_page);
  } catch {
    alert.error({ title: t('common.validationError') });
  } finally {
    govSaving.value = false;
  }
};

const deleteGovernorate = async (gov) => {
  const confirmed = await alert.confirmDelete();
  if (!confirmed) return;
  try {
    await api.delete(`/governorates/${gov.id}`);
    alert.success({ title: t('common.successDelete') });
    await loadGovernorates(govMeta.current_page);
  } catch {
    alert.error({ title: t('common.errorTitle') });
  }
};

const loadCoupons = async (page = 1) => {
  couponLoading.value = true;
  try {
    const { data } = await api.get('/coupons', {
      params: { page, per_page: 15, search: couponFilters.search || undefined },
    });
    coupons.value = data.data || [];
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    couponLoading.value = false;
  }
};

const openCouponModal = (coupon = null) => {
  couponModal.editing = coupon;
  couponForm.code = coupon?.code ?? '';
  couponForm.name = coupon?.name ?? '';
  couponForm.discount_type = coupon?.discount_type ?? 'percentage';
  couponForm.discount_value = coupon?.discount_value ?? '10';
  couponForm.starts_at = coupon?.starts_at ? coupon.starts_at.slice(0, 16) : '';
  couponForm.ends_at = coupon?.ends_at ? coupon.ends_at.slice(0, 16) : '';
  couponForm.usage_limit = coupon?.usage_limit ?? '';
  couponForm.usage_limit_per_customer = coupon?.usage_limit_per_customer ?? 1;
  couponForm.is_active = coupon ? Boolean(coupon.is_active) : true;
  couponModal.open = true;
};

const saveCoupon = async () => {
  couponSaving.value = true;
  try {
    const payload = {
      ...couponForm,
      starts_at: couponForm.starts_at || null,
      ends_at: couponForm.ends_at || null,
      usage_limit: couponForm.usage_limit || null,
      usage_limit_per_customer: couponForm.usage_limit_per_customer || null,
    };
    if (couponModal.editing) {
      await api.put(`/coupons/${couponModal.editing.id}`, payload);
    } else {
      await api.post('/coupons', payload);
    }
    alert.success({ title: t('common.successSave') });
    couponModal.open = false;
    await loadCoupons(1);
  } catch {
    alert.error({ title: t('common.validationError') });
  } finally {
    couponSaving.value = false;
  }
};

const deleteCoupon = async (coupon) => {
  const confirmed = await alert.confirmDelete();
  if (!confirmed) return;
  try {
    await api.delete(`/coupons/${coupon.id}`);
    alert.success({ title: t('common.successDelete') });
    await loadCoupons(1);
  } catch {
    alert.error({ title: t('common.errorTitle') });
  }
};

const loadStoreStatus = async () => {
  statusLoading.value = true;
  try {
    const res = await api.get('/store/settings/status');
    const data = res?.data?.data || {};
    statusForm.mode = data.mode || 'live';
    statusForm.coming_soon_message = data.coming_soon_message || '';
    statusForm.maintenance_message = data.maintenance_message || '';
  } catch {
    // Keep defaults if request fails
  } finally {
    statusLoading.value = false;
  }
};

const saveStoreStatus = async () => {
  statusSaving.value = true;
  try {
    const res = await api.put('/store/settings/status', {
      mode: statusForm.mode,
      coming_soon_message: statusForm.coming_soon_message,
      maintenance_message: statusForm.maintenance_message,
    });
    const data = res?.data?.data || {};
    statusForm.mode = data.mode || statusForm.mode;
    statusForm.coming_soon_message = data.coming_soon_message ?? statusForm.coming_soon_message;
    statusForm.maintenance_message = data.maintenance_message ?? statusForm.maintenance_message;
    alert.success({ title: t('common.successSave') });
  } catch {
    alert.error({ title: t('common.validationError') });
  } finally {
    statusSaving.value = false;
  }
};

watch(
  () => [route.query.tab, route.query.status],
  ([tab, status]) => {
    if (tab && validTabs.includes(String(tab))) {
      activeTab.value = String(tab);
    }
    if (tab === 'orders') {
      if (typeof status === 'string') {
        orderFilters.status = status;
      }
      loadOrders(1);
    }
  }
);

onMounted(() => {
  if (typeof route.query.status === 'string' && route.query.tab === 'orders') {
    orderFilters.status = route.query.status;
  }
  loadGovernorates(1);
  loadCoupons(1);
  loadShippingCompanies();
  loadOrders(1);
  loadStoreStatus();
});
</script>
