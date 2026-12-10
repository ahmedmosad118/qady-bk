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

    <!-- Tabs -->
    <div class="flex flex-wrap items-center gap-2 rounded-2xl border border-[var(--border)] bg-[var(--card)] p-2">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold transition-colors cursor-pointer"
        :class="activeTab === tab.key
          ? 'bg-[var(--crimson)] text-white shadow-sm'
          : 'text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]'"
        @click="activeTab = tab.key"
      >
        <component :is="tab.icon" class="h-4 w-4" aria-hidden="true" />
        <span>{{ $t(tab.label) }}</span>
      </button>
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

    <!-- Tab 3: Orders (Temporary Placeholder) -->
    <div v-else class="flex flex-col items-center justify-center rounded-2xl border border-[var(--border)] bg-[var(--card)] px-6 py-16 text-center">
      <div class="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-[var(--crimson)]/10 text-[var(--crimson)]">
        <Package class="h-7 w-7" aria-hidden="true" />
      </div>
      <h3 class="text-lg font-extrabold text-[var(--text)]">{{ $t('storeManagement.ordersTab') }}</h3>
      <p class="mt-2 max-w-md text-sm text-[var(--muted)]">{{ $t('storeManagement.ordersComingSoon') }}</p>
    </div>

    <!-- Governorate Modal -->
    <AppModal
      :is-open="govModal.open"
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
      :is-open="couponModal.open"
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
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { MapPin, Package, Pencil, Plus, RefreshCw, TicketPercent, Trash2 } from 'lucide-vue-next';
import api from '../../services/api';
import { formatDate } from '../../utils/date';
import PageHeader from '../../components/ui/PageHeader.vue';
import AppModal from '../../components/ui/AppModal.vue';
import alert from '../../services/alert';

const { t } = useI18n();

const activeTab = ref('governorates');
const tabs = [
  { key: 'governorates', label: 'storeManagement.governoratesTab', icon: MapPin },
  { key: 'coupons', label: 'storeManagement.couponsTab', icon: TicketPercent },
  { key: 'orders', label: 'storeManagement.ordersTab', icon: Package },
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

onMounted(() => {
  loadGovernorates(1);
  loadCoupons(1);
});
</script>
