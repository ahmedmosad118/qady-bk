<template>
  <div class="space-y-4">
    <!-- Summary KPIs -->
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4">
        <span class="block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.totalCodDue') }}</span>
        <strong class="mt-1 block text-xl font-extrabold text-[var(--text)] tabular-nums">
          {{ formatMoney(totals.due) }} {{ $t('common.currency') }}
        </strong>
      </div>
      <div class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4">
        <span class="block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.totalRemitted') }}</span>
        <strong class="mt-1 block text-xl font-extrabold text-emerald-600 tabular-nums">
          {{ formatMoney(totals.remitted) }} {{ $t('common.currency') }}
        </strong>
      </div>
      <div class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4">
        <span class="block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.totalDeducted') }}</span>
        <strong class="mt-1 block text-xl font-extrabold text-amber-600 tabular-nums">
          {{ formatMoney(totals.deducted) }} {{ $t('common.currency') }}
        </strong>
      </div>
      <div class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-4">
        <span class="block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.remainingBalance') }}</span>
        <strong class="mt-1 block text-xl font-extrabold text-[var(--crimson)] tabular-nums">
          {{ formatMoney(totals.remaining) }} {{ $t('common.currency') }}
        </strong>
      </div>
    </div>

    <!-- Companies Table -->
    <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] p-4">
        <div class="relative w-full sm:w-72">
          <input
            v-model="filters.search"
            type="text"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--crimson)] focus:outline-none"
            :placeholder="$t('common.searchPlaceholder')"
            @input="debouncedLoad"
          />
        </div>
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="inline-flex h-10 items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-xs font-bold text-[var(--text)] hover:bg-[var(--card)] cursor-pointer"
            @click="loadCompanies(1)"
          >
            <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ $t('common.refresh') }}</span>
          </button>
          <button
            type="button"
            class="inline-flex h-10 items-center gap-2 rounded-xl bg-[var(--crimson)] px-4 text-xs font-bold text-white shadow-sm hover:bg-[var(--crimson-hover)] cursor-pointer"
            @click="openModal()"
          >
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>{{ $t('storeManagement.newShippingCompany') }}</span>
          </button>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-start text-sm">
          <thead class="border-b border-[var(--border)] bg-[var(--bg)] text-xs font-bold text-[var(--muted)]">
            <tr>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.shippingCompanyName') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.shippingCompanyCode') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.totalCodDue') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.totalRemitted') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.totalDeducted') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.remainingBalance') }}</th>
              <th class="px-5 py-3.5 text-center">{{ $t('common.status') }}</th>
              <th class="px-5 py-3.5 text-end">{{ $t('common.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[var(--border)]">
            <tr v-if="loading">
              <td colspan="8" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.loading') }}</td>
            </tr>
            <tr v-else-if="companies.length === 0">
              <td colspan="8" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.noData') }}</td>
            </tr>
            <tr v-for="company in companies" v-else :key="company.id" class="hover:bg-[var(--bg)]/60">
              <td class="px-5 py-3.5">
                <button
                  type="button"
                  class="font-bold text-[var(--text)] hover:text-[var(--crimson)] hover:underline cursor-pointer"
                  @click="openDetailDrawer(company)"
                >
                  {{ company.name }}
                </button>
                <div v-if="company.phone" class="mt-0.5 text-xs text-[var(--muted)]" dir="ltr">{{ company.phone }}</div>
              </td>
              <td class="px-5 py-3.5 font-mono text-xs text-[var(--muted)]" dir="ltr">{{ company.code }}</td>
              <td class="px-5 py-3.5 font-semibold tabular-nums">{{ formatMoney(company.total_cod_due) }}</td>
              <td class="px-5 py-3.5 font-semibold text-emerald-600 tabular-nums">{{ formatMoney(company.total_remitted) }}</td>
              <td class="px-5 py-3.5 font-semibold text-amber-600 tabular-nums">{{ formatMoney(company.total_deducted) }}</td>
              <td class="px-5 py-3.5 font-extrabold text-[var(--text)] tabular-nums">{{ formatMoney(company.remaining_balance) }}</td>
              <td class="px-5 py-3.5 text-center">
                <button
                  type="button"
                  class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold cursor-pointer"
                  :class="company.is_active ? 'bg-emerald-500/10 text-emerald-600' : 'bg-slate-500/10 text-slate-500'"
                  @click="toggleActive(company)"
                >
                  {{ company.is_active ? $t('common.active') : $t('common.inactive') }}
                </button>
              </td>
              <td class="px-5 py-3.5 text-end">
                <div class="inline-flex items-center gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg p-1.5 text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] cursor-pointer"
                    :title="$t('storeManagement.viewDetails')"
                    @click="openDetailDrawer(company)"
                  >
                    <Eye class="h-4 w-4" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    class="rounded-lg p-1.5 text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] cursor-pointer"
                    :title="$t('common.edit')"
                    @click="openModal(company)"
                  >
                    <Pencil class="h-4 w-4" aria-hidden="true" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="meta.last_page > 1" class="flex items-center justify-between border-t border-[var(--border)] px-5 py-3 text-xs text-[var(--muted)]">
        <span>{{ $t('common.page') }} {{ meta.current_page }} / {{ meta.last_page }} ({{ meta.total }})</span>
        <div class="flex items-center gap-2">
          <button
            type="button"
            :disabled="meta.current_page <= 1"
            class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold disabled:opacity-40 cursor-pointer"
            @click="loadCompanies(meta.current_page - 1)"
          >
            {{ $t('common.previous') }}
          </button>
          <button
            type="button"
            :disabled="meta.current_page >= meta.last_page"
            class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold disabled:opacity-40 cursor-pointer"
            @click="loadCompanies(meta.current_page + 1)"
          >
            {{ $t('common.next') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Create / Edit Modal -->
    <AppModal
      :open="modal.open"
      :title="modal.editing ? $t('storeManagement.editShippingCompany') : $t('storeManagement.newShippingCompany')"
      @close="modal.open = false"
    >
      <form class="space-y-4" @submit.prevent="saveCompany">
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.shippingCompanyName') }}</label>
            <input
              v-model="form.name"
              type="text"
              required
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.shippingCompanyCode') }}</label>
            <input
              v-model="form.code"
              type="text"
              required
              dir="ltr"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm uppercase text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.phoneLabel') }}</label>
            <input
              v-model="form.phone"
              type="text"
              dir="ltr"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.contactPerson') }}</label>
            <input
              v-model="form.contact_person"
              type="text"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.defaultCommissionRate') }}</label>
            <input
              v-model="form.default_commission_rate"
              type="number"
              step="0.01"
              min="0"
              max="100"
              dir="ltr"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.receivableAccount') }}</label>
            <select
              v-model="form.receivable_account_id"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            >
              <option value="">{{ $t('storeManagement.defaultReceivableAccountHint') }}</option>
              <option v-for="acc in receivableAccounts" :key="acc.id" :value="acc.id">
                {{ acc.code }} — {{ acc.name }}
              </option>
            </select>
          </div>
        </div>

        <div>
          <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.notesOptionalLabel') }}</label>
          <textarea
            v-model="form.notes"
            rows="2"
            class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </div>

        <label class="flex items-center gap-2 text-sm font-semibold text-[var(--text)] cursor-pointer">
          <input v-model="form.is_active" type="checkbox" class="h-4 w-4 accent-[var(--crimson)]" />
          <span>{{ $t('common.active') }}</span>
        </label>

        <div class="flex justify-end gap-2 pt-2">
          <button
            type="button"
            class="h-10 rounded-xl border border-[var(--border)] px-4 text-sm font-bold text-[var(--text)] cursor-pointer"
            @click="modal.open = false"
          >
            {{ $t('common.cancel') }}
          </button>
          <button
            type="submit"
            :disabled="saving"
            class="h-10 rounded-xl bg-[var(--crimson)] px-5 text-sm font-bold text-white hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
          >
            {{ saving ? $t('common.saving') : $t('common.save') }}
          </button>
        </div>
      </form>
    </AppModal>

    <!-- Company Summary & Remittances Drawer -->
    <AppDrawer
      :open="drawer.open"
      :title="drawer.summary ? `${$t('storeManagement.companyDetails')} — ${drawer.summary.company.name}` : $t('storeManagement.companyDetails')"
      side="end"
      width-class="max-w-2xl"
      @close="drawer.open = false"
    >
      <div v-if="drawer.loading" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.loading') }}</div>
      <div v-else-if="drawer.summary" class="space-y-5 text-sm">
        <div class="grid gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-4 sm:grid-cols-2">
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.totalCodDue') }}</span>
            <strong class="text-[var(--text)] tabular-nums">{{ formatMoney(drawer.summary.company.total_cod_due) }} {{ $t('common.currency') }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.totalRemitted') }}</span>
            <strong class="text-emerald-600 tabular-nums">{{ formatMoney(drawer.summary.company.total_remitted) }} {{ $t('common.currency') }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.totalDeducted') }}</span>
            <strong class="text-amber-600 tabular-nums">{{ formatMoney(drawer.summary.company.total_deducted) }} {{ $t('common.currency') }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.remainingBalance') }}</span>
            <strong class="text-[var(--crimson)] tabular-nums">{{ formatMoney(drawer.summary.remaining_balance) }} {{ $t('common.currency') }}</strong>
          </div>
        </div>

        <div>
          <h3 class="mb-2 text-xs font-extrabold text-[var(--text)]">{{ $t('storeManagement.remittancesHistory') }}</h3>
          <div class="overflow-hidden rounded-xl border border-[var(--border)]">
            <table class="w-full text-start text-xs">
              <thead class="border-b border-[var(--border)] bg-[var(--bg)] font-bold text-[var(--muted)]">
                <tr>
                  <th class="px-3 py-2.5 text-start">{{ $t('storeManagement.remittanceNumber') }}</th>
                  <th class="px-3 py-2.5 text-start">{{ $t('storeManagement.remittanceDate') }}</th>
                  <th class="px-3 py-2.5 text-start">{{ $t('storeManagement.netReceived') }}</th>
                  <th class="px-3 py-2.5 text-start">{{ $t('storeManagement.totalDeductions') }}</th>
                  <th class="px-3 py-2.5 text-center">{{ $t('common.status') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border)]">
                <tr v-if="drawer.summary.remittances.length === 0">
                  <td colspan="5" class="py-8 text-center text-[var(--muted)]">{{ $t('common.noData') }}</td>
                </tr>
                <tr v-for="rem in drawer.summary.remittances" v-else :key="rem.id">
                  <td class="px-3 py-2.5 font-mono font-bold text-[var(--text)]" dir="ltr">{{ rem.remittance_number }}</td>
                  <td class="px-3 py-2.5 text-[var(--muted)]">{{ rem.remittance_date }}</td>
                  <td class="px-3 py-2.5 font-bold text-emerald-600 tabular-nums">{{ formatMoney(rem.net_received_amount) }}</td>
                  <td class="px-3 py-2.5 text-amber-600 tabular-nums">{{ formatMoney(rem.total_deductions_amount) }}</td>
                  <td class="px-3 py-2.5 text-center">
                    <span
                      class="rounded-full px-2 py-0.5 text-[11px] font-bold"
                      :class="rem.status === 'posted' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-red-500/10 text-red-600'"
                    >
                      {{ $t(`storeManagement.remittanceStatuses.${rem.status}`) }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </AppDrawer>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Eye, Pencil, Plus, RefreshCw } from 'lucide-vue-next';
import api from '../../services/api';
import alert from '../../services/alert';
import AppModal from '../ui/AppModal.vue';
import AppDrawer from '../ui/AppDrawer.vue';

const { t } = useI18n();
const emit = defineEmits(['updated']);

const companies = ref([]);
const loading = ref(false);
const saving = ref(false);
const filters = reactive({ search: '' });
const meta = reactive({ current_page: 1, last_page: 1, total: 0 });
const receivableAccounts = ref([]);

const modal = reactive({ open: false, editing: null });
const form = reactive({
  name: '',
  code: '',
  phone: '',
  contact_person: '',
  receivable_account_id: '',
  default_commission_rate: '',
  is_active: true,
  notes: '',
});

const drawer = reactive({ open: false, loading: false, summary: null });
let searchTimer = null;

const totals = computed(() => {
  let due = 0;
  let remitted = 0;
  let deducted = 0;
  let remaining = 0;
  for (const c of companies.value) {
    due += Number(c.total_cod_due || 0);
    remitted += Number(c.total_remitted || 0);
    deducted += Number(c.total_deducted || 0);
    remaining += Number(c.remaining_balance || 0);
  }
  return { due, remitted, deducted, remaining };
});

function formatMoney(val) {
  return Number(val || 0).toFixed(2);
}

const debouncedLoad = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => loadCompanies(1), 300);
};

async function loadCompanies(page = 1) {
  loading.value = true;
  try {
    const { data } = await api.get('/shipping-companies', {
      params: { page, per_page: 15, search: filters.search || undefined },
    });
    companies.value = data.data || [];
    Object.assign(meta, data.meta || { current_page: 1, last_page: 1, total: 0 });
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    loading.value = false;
  }
}

async function loadReceivableAccounts() {
  try {
    const { data } = await api.get('/settings/accounting');
    receivableAccounts.value = data?.data?.compatible_accounts?.shipping_receivables_account_id || [];
  } catch {
    receivableAccounts.value = [];
  }
}

function openModal(company = null) {
  modal.editing = company;
  form.name = company?.name ?? '';
  form.code = company?.code ?? '';
  form.phone = company?.phone ?? '';
  form.contact_person = company?.contact_person ?? '';
  form.receivable_account_id = company?.receivable_account_id ?? '';
  form.default_commission_rate = company?.default_commission_rate ?? '';
  form.is_active = company ? Boolean(company.is_active) : true;
  form.notes = company?.notes ?? '';
  modal.open = true;
}

async function saveCompany() {
  saving.value = true;
  try {
    const payload = {
      name: form.name,
      code: form.code,
      phone: form.phone || null,
      contact_person: form.contact_person || null,
      receivable_account_id: form.receivable_account_id ? Number(form.receivable_account_id) : null,
      default_commission_rate: form.default_commission_rate !== '' ? Number(form.default_commission_rate) : null,
      is_active: form.is_active,
      notes: form.notes || null,
    };

    if (modal.editing) {
      await api.put(`/shipping-companies/${modal.editing.id}`, payload);
    } else {
      await api.post('/shipping-companies', payload);
    }
    alert.success({ title: t('common.successSave') });
    modal.open = false;
    await loadCompanies(meta.current_page);
    emit('updated');
  } catch (err) {
    alert.error({ title: t('common.errorTitle'), text: err.response?.data?.message || '' });
  } finally {
    saving.value = false;
  }
}

async function toggleActive(company) {
  try {
    await api.patch(`/shipping-companies/${company.id}/toggle-active`);
    await loadCompanies(meta.current_page);
    emit('updated');
  } catch {
    alert.error({ title: t('common.errorTitle') });
  }
}

async function openDetailDrawer(company) {
  drawer.open = true;
  drawer.loading = true;
  drawer.summary = null;
  try {
    const { data } = await api.get(`/shipping-companies/${company.id}/summary`);
    drawer.summary = data.data;
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    drawer.loading = false;
  }
}

onMounted(() => {
  loadCompanies(1);
  loadReceivableAccounts();
});
</script>
