<template>
  <div class="space-y-4">
    <!-- Page Header (Read-only POS Payments, no Create/Edit/Delete) -->
    <PageHeader
      :title="$t('pos.paymentsPage.title')"
      :subtitle="$t('pos.paymentsPage.subtitle')"
    />

    <!-- DataTable Card -->
    <DataTable
      :items="payments"
      :loading="loading"
      :error="loadError"
      :colspan="10"
      :meta="meta"
      :per-page="perPage"
      :loading-text="$t('pos.paymentsPage.loading')"
      :empty-title="$t('pos.paymentsPage.emptyTitle')"
      :empty-subtitle="$t('pos.paymentsPage.emptySubtitle')"
      row-clickable
      @update:per-page="perPage = $event"
      @change-per-page="loadPayments(1)"
      @change-page="loadPayments"
      @retry="loadPayments(meta.current_page)"
      @row-click="(payment) => openSaleDetails(payment.pos_sale_id)"
    >
      <template #toolbar>
        <FilterToolbar
          v-model:search="filters.search"
          :search-placeholder="$t('pos.paymentsPage.searchPlaceholder')"
          :active-filters-count="activeFiltersCount"
          @search="onSearchDebounced"
          @reset="resetFilters"
        >
          <div class="space-y-4">
            <!-- Payment ID & Invoice Number -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('pos.paymentsPage.paymentId') }}
                </label>
                <input
                  v-model="filters.payment_id"
                  type="text"
                  inputmode="numeric"
                  :placeholder="$t('pos.paymentsPage.paymentIdPlaceholder')"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
                  @input="onFilterDebounced"
                />
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('pos.paymentsPage.invoiceNumber') }}
                </label>
                <input
                  v-model="filters.invoice_number"
                  type="text"
                  :placeholder="$t('pos.paymentsPage.invoiceNumberPlaceholder')"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
                  @input="onFilterDebounced"
                />
              </div>
            </div>

            <!-- Customer -->
            <div>
              <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                {{ $t('pos.paymentsPage.customer') }}
              </label>
              <SearchableSelect
                v-model="filters.customer_id"
                :fetch-options="fetchCustomerOptions"
                :paginate="15"
                :placeholder="$t('pos.paymentsPage.allCustomers')"
                :search-placeholder="$t('pos.paymentsPage.searchCustomers')"
                @change="loadPayments(1)"
              />
            </div>

            <!-- Payment Method -->
            <div>
              <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                {{ $t('pos.paymentsPage.paymentMethod') }}
              </label>
              <select
                v-model="filters.payment_method_id"
                class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
                @change="loadPayments(1)"
              >
                <option value="">{{ $t('pos.paymentsPage.allPaymentMethods') }}</option>
                <option v-for="pm in paymentMethods" :key="pm.id" :value="pm.id">
                  {{ paymentMethodLabel(pm) }}
                </option>
              </select>
            </div>

            <!-- Date Range -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('common.dateFrom') }}
                </label>
                <input
                  v-model="filters.date_from"
                  type="date"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
                  @change="loadPayments(1)"
                />
              </div>
              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('common.dateTo') }}
                </label>
                <input
                  v-model="filters.date_to"
                  type="date"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
                  @change="loadPayments(1)"
                />
              </div>
            </div>
          </div>
        </FilterToolbar>
      </template>

      <template #empty-icon>
        <CreditCard class="h-12 w-12 text-[var(--muted)]/50" />
      </template>

      <template #head>
        <tr>
          <th class="px-4 py-3.5 text-start">{{ $t('pos.paymentsPage.paymentId') }}</th>
          <th class="px-4 py-3.5 text-start">{{ $t('pos.paymentsPage.invoiceNumber') }}</th>
          <th class="px-4 py-3.5 text-start">{{ $t('pos.paymentsPage.customer') }}</th>
          <th class="px-4 py-3.5 text-center">{{ $t('pos.paymentsPage.paymentDate') }}</th>
          <th class="px-4 py-3.5 text-center">{{ $t('pos.paymentsPage.paymentMethod') }}</th>
          <th class="px-4 py-3.5 text-end">{{ $t('pos.paymentsPage.amount') }}</th>
          <th class="px-4 py-3.5 text-end">{{ $t('pos.paymentsPage.tenderedAmount') }}</th>
          <th class="px-4 py-3.5 text-end">{{ $t('pos.paymentsPage.changeAmount') }}</th>
          <th class="px-4 py-3.5 text-start">{{ $t('pos.paymentsPage.reference') }}</th>
          <th class="px-4 py-3.5 text-end">{{ $t('common.actions') }}</th>
        </tr>
      </template>

      <template #row="{ item: payment }">
        <!-- Payment ID -->
        <td class="px-4 py-3.5 whitespace-nowrap font-mono text-sm font-bold">
          <button
            type="button"
            class="text-[var(--text)] hover:text-[var(--crimson)] transition-colors cursor-pointer"
            @click.stop="openSaleDetails(payment.pos_sale_id)"
          >
            #{{ payment.id }}
          </button>
        </td>

        <!-- POS Invoice Number -->
        <td class="px-4 py-3.5 whitespace-nowrap">
          <button
            v-if="payment.sale?.invoice_number"
            type="button"
            class="inline-flex items-center gap-1.5 font-mono text-sm font-extrabold text-[var(--text)] hover:text-[var(--crimson)] hover:underline cursor-pointer"
            @click.stop="openSaleDetails(payment.pos_sale_id)"
          >
            <Receipt class="h-3.5 w-3.5 shrink-0 text-[var(--muted)]" />
            <span>{{ payment.sale.invoice_number }}</span>
          </button>
          <span v-else class="text-xs text-[var(--muted)]">—</span>
        </td>

        <!-- Customer -->
        <td class="px-4 py-3.5 whitespace-nowrap">
          <div v-if="payment.sale?.customer" class="flex flex-col">
            <span class="text-xs font-bold text-[var(--text)]">{{ payment.sale.customer.name }}</span>
            <span v-if="payment.sale.customer.phone" class="font-mono text-[11px] text-[var(--muted)]" dir="ltr">
              {{ payment.sale.customer.phone }}
            </span>
          </div>
          <span
            v-else
            class="inline-flex items-center rounded-md bg-[var(--bar)] px-2 py-0.5 text-[11px] font-semibold text-[var(--muted)]"
          >
            {{ $t('pos.walkInCustomer') }}
          </span>
        </td>

        <!-- Payment Date -->
        <td class="px-4 py-3.5 whitespace-nowrap text-center font-mono text-xs font-semibold text-[var(--muted)]">
          {{ formatDateTime(payment.created_at, locale) }}
        </td>

        <!-- Payment Method -->
        <td class="px-4 py-3.5 whitespace-nowrap text-center">
          <span class="inline-flex items-center rounded-lg border border-[var(--border)] bg-[var(--bg)] px-2.5 py-1 text-xs font-bold text-[var(--text)]">
            {{ paymentMethodLabel(payment.payment_method) }}
          </span>
        </td>

        <!-- Paid Amount -->
        <td class="px-4 py-3.5 whitespace-nowrap text-end font-mono text-sm font-black text-[var(--text)]">
          {{ formatMoney(payment.amount, locale) }}
          <span class="text-xs font-normal text-[var(--muted)]">{{ $t('common.currency') }}</span>
        </td>

        <!-- Tendered Amount -->
        <td class="px-4 py-3.5 whitespace-nowrap text-end font-mono text-xs font-bold text-[var(--text)]">
          {{ formatMoney(payment.tendered_amount, locale) }}
          <span class="text-[11px] font-normal text-[var(--muted)]">{{ $t('common.currency') }}</span>
        </td>

        <!-- Change Amount -->
        <td class="px-4 py-3.5 whitespace-nowrap text-end font-mono text-xs font-semibold text-[var(--muted)]">
          {{ formatMoney(payment.change_amount, locale) }}
          <span class="text-[11px] font-normal">{{ $t('common.currency') }}</span>
        </td>

        <!-- Reference -->
        <td class="px-4 py-3.5 whitespace-nowrap font-mono text-xs text-[var(--muted)]">
          {{ payment.reference || '—' }}
        </td>

        <!-- Actions (View Related POS Invoice) -->
        <td class="px-4 py-3.5 whitespace-nowrap text-end" @click.stop>
          <div class="flex items-center justify-end gap-1.5">
            <button
              type="button"
              class="inline-flex h-8 items-center gap-1.5 rounded-xl border border-[var(--border)] bg-[var(--card)] px-2.5 text-xs font-bold text-[var(--text)] transition hover:bg-[var(--bg)] cursor-pointer"
              :title="$t('pos.salesPage.viewDetailsTooltip')"
              @click="openSaleDetails(payment.pos_sale_id)"
            >
              <Eye class="h-3.5 w-3.5 text-[var(--muted)]" />
              <span class="hidden sm:inline">{{ $t('pos.salesPage.detailsBtn') }}</span>
            </button>
          </div>
        </td>
      </template>
    </DataTable>

    <!-- POS Sale Detail Modal -->
    <PosSaleDetailModal
      v-if="selectedSaleId"
      :sale-id="selectedSaleId"
      :initial-tab="selectedSaleTab"
      @close="selectedSaleId = null"
      @print="openPrintModal"
      @open-shift="handleOpenShiftFromSale"
      @open-return="openReturnDetails"
      @open-inventory-document="handleOpenInventoryDocumentFromSale"
    />

    <!-- Return Detail Modal (Cross-linked) -->
    <PosReturnDetailModal
      v-if="selectedReturnId"
      :return-id="selectedReturnId"
      @close="selectedReturnId = null"
      @open-sale="openSaleDetails"
      @open-shift="handleOpenShiftFromSale"
      @open-inventory-document="handleOpenInventoryDocumentFromSale"
    />

    <!-- Shift Detail Modal (Cross-linked) -->
    <PosShiftDetailModal
      v-if="selectedShiftId"
      :shift-id="selectedShiftId"
      @close="selectedShiftId = null"
      @open-sale="openSaleDetails"
      @print="openPrintModal"
    />

    <!-- Inventory Document Detail Modal (Cross-linked) -->
    <InventoryDocumentDetailModal
      v-if="selectedInvDoc"
      :open="!!selectedInvDoc"
      :document="selectedInvDoc"
      @close="selectedInvDoc = null"
      @open-pos-return="openReturnDetails"
    />

    <!-- Thermal Receipt Modal (Reprint Mode) -->
    <ReceiptModal
      v-if="selectedSaleForReceipt"
      :sale="selectedSaleForReceipt"
      :is-reprint="true"
      @new-sale="selectedSaleForReceipt = null"
      @close="selectedSaleForReceipt = null"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { CreditCard, Eye, Receipt } from 'lucide-vue-next';
import api from '../../../services/api';
import { formatDateTime } from '../../../utils/date';
import { formatMoney } from '../../../utils/format';
import { createContactFetcher } from '../../../utils/selectFetchers';
import SearchableSelect from '../../../components/common/SearchableSelect.vue';
import DataTable from '../../../components/ui/DataTable.vue';
import FilterToolbar from '../../../components/ui/FilterToolbar.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import PosSaleDetailModal from './PosSaleDetailModal.vue';
import PosReturnDetailModal from './PosReturnDetailModal.vue';
import PosShiftDetailModal from './PosShiftDetailModal.vue';
import InventoryDocumentDetailModal from '../../inventory/InventoryDocumentDetailModal.vue';
import ReceiptModal from '../modals/ReceiptModal.vue';

const { t, te, locale } = useI18n();

const payments = ref([]);
const paymentMethods = ref([]);
const loading = ref(true);
const loadError = ref('');
const perPage = ref(15);

const meta = reactive({
  current_page: 1,
  last_page: 1,
  per_page: 15,
  total: 0,
});

const filters = reactive({
  search: '',
  payment_id: '',
  invoice_number: '',
  customer_id: null,
  payment_method_id: '',
  date_from: '',
  date_to: '',
});

const selectedSaleId = ref(null);
const selectedSaleTab = ref('info');
const selectedReturnId = ref(null);
const selectedShiftId = ref(null);
const selectedInvDoc = ref(null);
const selectedSaleForReceipt = ref(null);

let searchTimer = null;
let filterTimer = null;

const fetchCustomerOptions = createContactFetcher({ isCustomer: true, activeOnly: true });

const activeFiltersCount = computed(() => {
  let count = 0;
  if (filters.payment_id) count++;
  if (filters.invoice_number) count++;
  if (filters.customer_id) count++;
  if (filters.payment_method_id) count++;
  if (filters.date_from) count++;
  if (filters.date_to) count++;
  return count;
});

function paymentMethodLabel(pm) {
  if (!pm) return '—';
  if (pm.type && te(`pos.paymentMethods.${pm.type}`)) {
    return t(`pos.paymentMethods.${pm.type}`);
  }
  return pm.name || '—';
}

function onSearchDebounced() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    loadPayments(1);
  }, 350);
}

function onFilterDebounced() {
  clearTimeout(filterTimer);
  filterTimer = setTimeout(() => {
    loadPayments(1);
  }, 350);
}

function resetFilters() {
  filters.search = '';
  filters.payment_id = '';
  filters.invoice_number = '';
  filters.customer_id = null;
  filters.payment_method_id = '';
  filters.date_from = '';
  filters.date_to = '';
  loadPayments(1);
}

async function loadPayments(page = 1) {
  loading.value = true;
  loadError.value = '';
  try {
    const params = {
      page,
      per_page: perPage.value,
      search: filters.search || undefined,
      payment_id: filters.payment_id || undefined,
      invoice_number: filters.invoice_number || undefined,
      customer_id: filters.customer_id || undefined,
      payment_method_id: filters.payment_method_id || undefined,
      date_from: filters.date_from || undefined,
      date_to: filters.date_to || undefined,
    };

    const res = await api.get('/pos/payments', { params });
    if (res.data?.success) {
      payments.value = res.data.data || [];
      if (res.data.meta) {
        meta.current_page = res.data.meta.current_page;
        meta.last_page = res.data.meta.last_page;
        meta.per_page = res.data.meta.per_page;
        meta.total = res.data.meta.total;
      }
    }
  } catch (err) {
    loadError.value = err.response?.data?.message || t('pos.paymentsPage.loadError');
  } finally {
    loading.value = false;
  }
}

async function fetchPaymentMethods() {
  try {
    const res = await api.get('/pos/payment-methods');
    if (res.data?.success) {
      paymentMethods.value = res.data.data || [];
    }
  } catch (err) {
    // Silent fallback; table still works without filter options
  }
}

function openSaleDetails(saleId, tab = 'info') {
  if (!saleId) return;
  selectedInvDoc.value = null;
  selectedSaleTab.value = tab;
  selectedSaleId.value = saleId;
}

function openReturnDetails(returnId) {
  if (!returnId) return;
  selectedInvDoc.value = null;
  selectedReturnId.value = returnId;
}

function handleOpenShiftFromSale(shiftId) {
  if (!shiftId) return;
  selectedSaleId.value = null;
  selectedReturnId.value = null;
  selectedShiftId.value = shiftId;
}

function handleOpenInventoryDocumentFromSale(doc) {
  if (!doc) return;
  selectedInvDoc.value = doc;
}

async function openPrintModal(sale) {
  if (!sale?.id) return;
  if (!sale.items || !sale.payment_method) {
    try {
      const res = await api.get(`/pos/sales/${sale.id}`);
      if (res.data?.success) {
        selectedSaleForReceipt.value = res.data.data;
        return;
      }
    } catch (err) {
      // Fallback to provided sale object
    }
  }
  selectedSaleForReceipt.value = sale;
}

onMounted(() => {
  fetchPaymentMethods();
  loadPayments(1);
});
</script>
