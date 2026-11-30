<template>
  <div class="space-y-4">
    <!-- Page Header -->
    <PageHeader :title="$t('expenses.title')" :subtitle="$t('expenses.subtitle')">
      <template #actions>
        <router-link
          to="/expense-categories"
          class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--card)] px-4 text-sm font-bold text-[var(--text)] transition-colors hover:bg-[var(--bg)]"
        >
          <Tags class="h-[18px] w-[18px] text-[var(--muted)]" aria-hidden="true" />
          <span>{{ $t('expenses.categoriesTitle') }}</span>
        </router-link>

        <button
          type="button"
          class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-[var(--crimson)] px-5 text-sm font-bold text-white shadow-sm shadow-[var(--crimson)]/20 transition-colors hover:bg-[var(--crimson-hover)] cursor-pointer"
          @click="openCreateModal"
        >
          <Plus class="h-[18px] w-[18px]" aria-hidden="true" />
          <span>{{ $t('expenses.newExpense') }}</span>
        </button>
      </template>
    </PageHeader>

    <!-- Main Card -->
    <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
      <!-- Filter Toolbar & Drawer -->
      <FilterToolbar
        v-model:search="filters.search"
        :search-placeholder="$t('common.searchPlaceholder')"
        :active-filters-count="activeFiltersCount"
        @search="debouncedSearch"
        @reset="resetFilters"
      >
        <div class="space-y-4">
          <!-- Status Chips -->
          <div>
            <label class="mb-2 block text-xs font-bold text-[var(--muted)]">{{ $t('expenses.status') }}</label>
            <div class="flex flex-wrap gap-2">
              <FilterChip
                :label="$t('common.all')"
                :active="filters.status === ''"
                @click="setStatusFilter('')"
              />
              <FilterChip
                :label="$t('expenses.statuses.draft')"
                :active="filters.status === 'draft'"
                @click="setStatusFilter('draft')"
              />
              <FilterChip
                :label="$t('expenses.statuses.posted')"
                :active="filters.status === 'posted'"
                @click="setStatusFilter('posted')"
              />
              <FilterChip
                :label="$t('expenses.statuses.cancelled')"
                :active="filters.status === 'cancelled'"
                @click="setStatusFilter('cancelled')"
              />
            </div>
          </div>

          <!-- Category -->
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">{{ $t('expenses.category') }}</label>
            <SearchableSelect
              v-model="filters.expense_category_id"
              :fetch-options="fetchExpenseCategoryOptions"
              :paginate="10"
              :placeholder="$t('common.all')"
              :clearable="true"
              @update:modelValue="fetchExpenses(1)"
            />
          </div>

          <!-- Contact -->
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">{{ $t('expenses.contact') }}</label>
            <SearchableSelect
              v-model="filters.contact_id"
              :fetch-options="fetchContactOptions"
              :placeholder="$t('common.all')"
              :clearable="true"
              :paginate="10"
              @update:modelValue="fetchExpenses(1)"
            />
          </div>

          <!-- Date Range -->
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">{{ $t('common.dateFrom') }}</label>
              <input
                v-model="filters.expense_date_from"
                type="date"
                class="h-11 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none transition focus:border-[var(--crimson)] focus:ring-4 focus:ring-[var(--crimson-soft)]"
                @change="fetchExpenses(1)"
              />
            </div>
            <div>
              <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">{{ $t('common.dateTo') }}</label>
              <input
                v-model="filters.expense_date_to"
                type="date"
                class="h-11 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none transition focus:border-[var(--crimson)] focus:ring-4 focus:ring-[var(--crimson-soft)]"
                @change="fetchExpenses(1)"
              />
            </div>
          </div>
        </div>
      </FilterToolbar>

      <!-- Bulk Actions -->
      <BulkActionsBar
        :count="selectedIds.length"
        :loading="bulkDeleting"
        @delete="deleteSelectedExpenses"
        @clear="clearSelection"
      />

      <!-- Table Section -->
      <div class="overflow-x-auto">
        <table class="w-full text-start text-sm">
          <thead class="border-b border-[var(--border)] bg-[var(--bg)] text-xs font-bold text-[var(--muted)]">
            <tr>
              <th scope="col" class="w-12 px-4 py-3.5 text-start">
                <AppCheckbox
                  :checked="allPageSelected"
                  :indeterminate="somePageSelected && !allPageSelected"
                  :disabled="selectableItems.length === 0"
                  :aria-label="$t('common.selectAll')"
                  @change="toggleAllOnPage"
                />
              </th>
              <th class="px-5 py-3.5 text-start">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 hover:text-[var(--text)] cursor-pointer"
                  @click="toggleSort('expense_number')"
                >
                  <span>{{ $t('expenses.expenseNumber') }}</span>
                  <ArrowUpDown class="h-3.5 w-3.5" />
                </button>
              </th>
              <th class="px-5 py-3.5 text-center">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 hover:text-[var(--text)] cursor-pointer"
                  @click="toggleSort('expense_date')"
                >
                  <span>{{ $t('expenses.expenseDate') }}</span>
                  <ArrowUpDown class="h-3.5 w-3.5" />
                </button>
              </th>
              <th class="px-5 py-3.5 text-start">{{ $t('expenses.category') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('expenses.contact') }}</th>
              <th class="px-5 py-3.5 text-center">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 hover:text-[var(--text)] cursor-pointer"
                  @click="toggleSort('status')"
                >
                  <span>{{ $t('expenses.status') }}</span>
                  <ArrowUpDown class="h-3.5 w-3.5" />
                </button>
              </th>
              <th class="px-5 py-3.5 text-center">{{ $t('expenses.itemsCount') }}</th>
              <th class="px-5 py-3.5 text-center">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 hover:text-[var(--text)] cursor-pointer"
                  @click="toggleSort('total')"
                >
                  <span>{{ $t('expenses.total') }}</span>
                  <ArrowUpDown class="h-3.5 w-3.5" />
                </button>
              </th>
              <th class="px-5 py-3.5 text-center">{{ $t('purchaseInvoices.paymentStatus') }}</th>
              <th class="px-5 py-3.5 text-end">{{ $t('common.actions') }}</th>
            </tr>
          </thead>

          <tbody class="divide-y divide-[var(--border)]">
            <!-- Loading State -->
            <tr v-if="loading && expenses.length === 0">
              <td colspan="10" class="py-16 text-center">
                <div class="inline-flex items-center gap-2 text-sm text-[var(--muted)]">
                  <span class="h-4 w-4 animate-spin rounded-full border-2 border-[var(--crimson)] border-t-transparent"></span>
                  <span>{{ $t('common.loading') }}</span>
                </div>
              </td>
            </tr>

            <!-- Empty State -->
            <tr v-else-if="expenses.length === 0">
              <td colspan="10" class="py-16 text-center">
                <div class="mx-auto flex max-w-sm flex-col items-center">
                  <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-[var(--crimson-soft)] text-[var(--crimson)]">
                    <ReceiptText class="h-7 w-7" />
                  </div>
                  <h3 class="mt-4 text-base font-extrabold text-[var(--text)]">
                    {{ $t('expenses.noExpensesFound') }}
                  </h3>
                  <p class="mt-1 text-xs text-[var(--muted)]">
                    {{ $t('expenses.noExpensesHint') }}
                  </p>
                  <button
                    type="button"
                    class="mt-4 inline-flex items-center gap-2 rounded-xl bg-[var(--crimson)] px-4 py-2 text-xs font-bold text-white hover:bg-[var(--crimson-hover)] cursor-pointer"
                    @click="openCreateModal"
                  >
                    <Plus class="h-4 w-4" />
                    <span>{{ $t('expenses.newExpense') }}</span>
                  </button>
                </div>
              </td>
            </tr>

            <!-- Rows -->
            <tr
              v-for="expense in expenses"
              :key="expense.id"
              class="transition-colors"
              :class="isSelected(expense) ? 'bg-[var(--crimson-soft)]' : 'hover:bg-[var(--bg)]/50'"
            >
              <td class="px-4 py-4">
                <AppCheckbox
                  :checked="isSelected(expense)"
                  :disabled="expense.status !== 'draft'"
                  :aria-label="$t('common.selectRow')"
                  @change="toggleRow(expense)"
                />
              </td>
              <td class="px-5 py-4 whitespace-nowrap">
                <button
                  type="button"
                  class="font-mono text-sm font-black text-[var(--text)] hover:text-[var(--crimson)] hover:underline cursor-pointer"
                  @click="openDetailModal(expense)"
                >
                  {{ expense.expense_number }}
                </button>
              </td>
              <td class="px-5 py-4 text-center text-xs font-mono font-bold text-[var(--text)] whitespace-nowrap">
                {{ formatDateOnly(expense.expense_date) }}
              </td>
              <td class="px-5 py-4">
                <div class="font-bold text-[var(--text)]">{{ formatExpenseCategories(expense) }}</div>
              </td>
              <td class="px-5 py-4 text-[var(--muted)]">
                {{ expense.contact?.name || '—' }}
              </td>
              <td class="px-5 py-4 text-center whitespace-nowrap">
                <span
                  class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold"
                  :class="expense.status === 'posted'
                    ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400'
                    : expense.status === 'cancelled'
                      ? 'bg-rose-500/15 text-rose-700 dark:text-rose-400'
                      : 'bg-amber-500/15 text-amber-700 dark:text-amber-400'"
                >
                  <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
                  {{ $t(`expenses.statuses.${expense.status}`) }}
                </span>
              </td>
              <td class="px-5 py-4 text-center">
                <span class="inline-flex rounded-full bg-[var(--bg)] px-2.5 py-0.5 text-xs font-bold text-[var(--text)] border border-[var(--border)]">
                  {{ expense.items_count ?? 0 }}
                </span>
              </td>
              <td class="px-5 py-4 text-center font-mono text-sm font-black text-[var(--text)] whitespace-nowrap">
                {{ formatAmount(expense.total) }}
                <span class="text-xs font-normal text-[var(--muted)]">{{ $t('common.currency') }}</span>
              </td>
              <td class="px-5 py-4 text-center">
                <div v-if="expense.payment_status" class="inline-flex flex-col items-center gap-1">
                  <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold whitespace-nowrap"
                    :class="paymentStatusBadgeClass(expense.payment_status)"
                  >
                    <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
                    {{ $t(`purchaseInvoices.paymentStatuses.${expense.payment_status}`) }}
                  </span>
                  <span
                    v-if="expense.payment_status === 'partially_paid'"
                    class="font-mono text-[11px] font-semibold text-[var(--muted)] whitespace-nowrap tabular-nums"
                  >
                    {{ $t('purchaseInvoices.remainingShort', { amount: formatAmount(expense.outstanding_amount) }) }}
                    {{ $t('common.currency') }}
                  </span>
                </div>
                <span v-else class="text-[var(--muted)]">—</span>
              </td>
              <td class="px-5 py-4 text-end whitespace-nowrap">
                <div class="flex items-center justify-end gap-1">
                  <button
                    type="button"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] cursor-pointer"
                    :title="$t('expenses.view')"
                    @click="openDetailModal(expense)"
                  >
                    <Eye class="h-4 w-4" />
                  </button>
                  <button
                    v-if="expense.status === 'posted' && Number(expense.outstanding_amount ?? expense.total ?? 0) > 0"
                    type="button"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-[var(--crimson)] hover:bg-[var(--crimson-soft)] cursor-pointer"
                    :title="$t('expenses.payAction')"
                    @click="openPayModal(expense)"
                  >
                    <Banknote class="h-4 w-4" />
                  </button>
                  <button
                    v-if="expense.status === 'draft'"
                    type="button"
                    :disabled="actionLoading"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-emerald-600 hover:bg-emerald-50 dark:text-emerald-400 dark:hover:bg-emerald-950/30 disabled:opacity-50 cursor-pointer"
                    :title="$t('expenses.postAction')"
                    @click="postExpenseAction(expense)"
                  >
                    <CheckCircle2 class="h-4 w-4" />
                  </button>
                  <button
                    v-if="expense.status === 'draft'"
                    type="button"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] cursor-pointer"
                    :title="$t('common.edit')"
                    @click="openEditModal(expense)"
                  >
                    <Pencil class="h-4 w-4" />
                  </button>
                  <button
                    v-if="expense.status === 'draft'"
                    type="button"
                    :disabled="actionLoading"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-amber-600 hover:bg-amber-50 dark:text-amber-400 dark:hover:bg-amber-950/30 disabled:opacity-50 cursor-pointer"
                    :title="$t('expenses.cancelAction')"
                    @click="cancelExpenseAction(expense)"
                  >
                    <XCircle class="h-4 w-4" />
                  </button>
                  <button
                    v-if="expense.status === 'draft'"
                    type="button"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-[var(--muted)] hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/30 cursor-pointer"
                    :title="$t('common.delete')"
                    @click="handleDelete(expense)"
                  >
                    <Trash2 class="h-4 w-4" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <TablePagination
        :meta="meta"
        :items-count="expenses.length"
        :per-page="meta.per_page"
        :loading="loading"
        @update:per-page="meta.per_page = $event"
        @change-per-page="fetchExpenses(1)"
        @change-page="fetchExpenses"
      />
    </div>

    <!-- Create / Edit Form Modal -->
    <ExpenseFormModal
      :show="showFormModal"
      :expense="editingExpense"
      :categories="categories"
      :contacts="contacts"
      @close="closeFormModal"
      @saved="onExpenseSaved"
      @preview-attachment="openAttachmentPreview"
    />

    <!-- Detail Drawer -->
    <ExpenseDetailModal
      :show="showDetailModal"
      :expense="detailExpense"
      :action-loading="actionLoading"
      @close="closeDetailModal"
      @edit="editFromDetail"
      @post="postExpenseAction"
      @cancel="cancelExpenseAction"
      @pay="openPayModal"
      @delete="deleteFromDetail"
      @preview-attachment="openAttachmentPreview"
    />

    <!-- Pay Expense Modal -->
    <PayExpenseModal
      :open="payModalOpen"
      :expense="payingExpense"
      @close="closePayModal"
      @saved="onPaymentSaved"
    />

    <!-- Authenticated Private Attachment Preview Modal -->
    <div
      v-if="previewState.show"
      class="fixed inset-0 z-[60] flex items-center justify-center bg-black/75 backdrop-blur-xs p-4"
      @click.self="closeAttachmentPreview"
    >
      <div class="w-full max-w-4xl max-h-[90vh] rounded-2xl border border-[var(--border)] bg-[var(--card)] shadow-2xl flex flex-col overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-[var(--border)]">
          <div class="font-bold text-sm text-[var(--text)] truncate">
            {{ previewState.name }}
          </div>
          <div class="flex items-center gap-2">
            <a
              v-if="previewState.blobUrl"
              :href="previewState.blobUrl"
              :download="previewState.name"
              class="inline-flex items-center gap-1.5 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-3 py-1.5 text-xs font-semibold text-[var(--text)] hover:bg-[var(--card)]"
            >
              <Download class="w-3.5 h-3.5" />
              <span>{{ $t('expenses.downloadAttachment') }}</span>
            </a>
            <button
              type="button"
              class="p-1.5 rounded-lg text-[var(--muted)] hover:text-[var(--text)] hover:bg-[var(--bg)] cursor-pointer"
              @click="closeAttachmentPreview"
            >
              <X class="w-5 h-5" />
            </button>
          </div>
        </div>

        <div class="flex-1 overflow-auto bg-[var(--bg)] p-4 flex items-center justify-center min-h-[360px]">
          <Loader2 v-if="previewState.loading" class="w-8 h-8 animate-spin text-[var(--crimson)]" />
          <iframe
            v-else-if="previewState.blobUrl && previewState.isPdf"
            :src="previewState.blobUrl"
            class="w-full h-[72vh] rounded-xl border border-[var(--border)] bg-white"
          />
          <img
            v-else-if="previewState.blobUrl"
            :src="previewState.blobUrl"
            :alt="previewState.name"
            class="max-w-full max-h-[72vh] object-contain rounded-xl shadow"
          />
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  ArrowUpDown,
  Banknote,
  CheckCircle2,
  Download,
  Eye,
  Loader2,
  Pencil,
  Plus,
  ReceiptText,
  Tags,
  Trash2,
  X,
  XCircle,
} from 'lucide-vue-next';
import AppCheckbox from '../../components/ui/AppCheckbox.vue';
import BulkActionsBar from '../../components/ui/BulkActionsBar.vue';
import FilterChip from '../../components/ui/FilterChip.vue';
import FilterToolbar from '../../components/ui/FilterToolbar.vue';
import PageHeader from '../../components/ui/PageHeader.vue';
import TablePagination from '../../components/ui/TablePagination.vue';
import SearchableSelect from '../../components/common/SearchableSelect.vue';
import { deleteRecordsSequentially, useBulkSelection } from '../../composables/useBulkSelection';
import { createExpenseCategoryFetcher, createContactFetcher } from '../../utils/selectFetchers';
import ExpenseFormModal from './ExpenseFormModal.vue';
import ExpenseDetailModal from './ExpenseDetailModal.vue';
import PayExpenseModal from './PayExpenseModal.vue';
import api from '../../services/api';
import { confirmAction, confirmDelete, getSwalInstance, showError, showSuccess } from '../../services/alert';
import { formatDateOnly } from '../../utils/date';

const { t } = useI18n();

const loading = ref(false);
const expenses = ref([]);
const categories = ref([]);
const contacts = ref([]);

const meta = reactive({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
});

const filters = reactive({
  search: '',
  expense_category_id: '',
  contact_id: '',
  status: '',
  expense_date_from: '',
  expense_date_to: '',
  sort_by: 'id',
  sort_order: 'desc',
});

let searchTimer = null;
function debouncedSearch() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    fetchExpenses(1);
  }, 300);
}

const showFormModal = ref(false);
const editingExpense = ref(null);
const showDetailModal = ref(false);
const detailExpense = ref(null);
const actionLoading = ref(false);
const payModalOpen = ref(false);
const payingExpense = ref(null);

const previewState = reactive({
  show: false,
  loading: false,
  name: '',
  isPdf: false,
  blobUrl: '',
});

const activeFiltersCount = computed(() => {
  let count = 0;
  if (filters.status) count++;
  if (filters.expense_category_id) count++;
  if (filters.contact_id) count++;
  if (filters.expense_date_from) count++;
  if (filters.expense_date_to) count++;
  return count;
});

const categoryOptions = computed(() =>
  categories.value.map((cat) => ({ value: cat.id, label: cat.name }))
);

const contactOptions = computed(() =>
  contacts.value.map((c) => ({
    value: c.id,
    label: c.name,
  }))
);

function formatAmount(value) {
  const num = Number(value ?? 0);
  return Number.isFinite(num) ? num.toFixed(2) : '0.00';
}

function paymentStatusBadgeClass(status) {
  if (status === 'paid') {
    return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400';
  }
  if (status === 'partially_paid') {
    return 'bg-amber-500/15 text-amber-700 dark:text-amber-400';
  }
  return 'bg-slate-500/15 text-slate-700 dark:text-slate-300';
}

function formatExpenseCategories(expense) {
  const names = (expense?.items || [])
    .map((item) => item.category?.name)
    .filter(Boolean);
  const unique = [...new Set(names)];
  return unique.length > 0 ? unique.join('، ') : '—';
}

function setStatusFilter(status) {
  filters.status = status;
  fetchExpenses(1);
}

async function fetchExpenses(page = 1) {
  clearSelection();
  loading.value = true;
  try {
    const res = await api.get('/expenses', {
      params: {
        page,
        per_page: meta.per_page,
        search: filters.search || undefined,
        expense_category_id: filters.expense_category_id || undefined,
        contact_id: filters.contact_id || undefined,
        status: filters.status || undefined,
        expense_date_from: filters.expense_date_from || undefined,
        expense_date_to: filters.expense_date_to || undefined,
        sort_by: filters.sort_by,
        sort_order: filters.sort_order,
      },
    });
    expenses.value = res.data?.data ?? [];
    if (res.data?.meta) {
      Object.assign(meta, res.data.meta);
    }
  } catch (err) {
    showError({ text: err?.response?.data?.message || t('common.error') });
  } finally {
    loading.value = false;
  }
}

const fetchExpenseCategoryOptions = createExpenseCategoryFetcher();
const fetchContactOptions = createContactFetcher({ activeOnly: false });

function toggleSort(column) {
  if (filters.sort_by === column) {
    filters.sort_order = filters.sort_order === 'asc' ? 'desc' : 'asc';
  } else {
    filters.sort_by = column;
    filters.sort_order = 'desc';
  }
  fetchExpenses(1);
}

function resetFilters() {
  filters.search = '';
  filters.expense_category_id = '';
  filters.contact_id = '';
  filters.status = '';
  filters.expense_date_from = '';
  filters.expense_date_to = '';
  filters.sort_by = 'id';
  filters.sort_order = 'desc';
  fetchExpenses(1);
}

function openCreateModal() {
  editingExpense.value = null;
  showFormModal.value = true;
}

async function openEditModal(expense) {
  if (expense.status !== 'draft') {
    showError({ text: t('expenses.cannotEditPosted') });
    return;
  }
  try {
    const res = await api.get(`/expenses/${expense.id}`);
    editingExpense.value = res.data?.data ?? expense;
    showFormModal.value = true;
  } catch (err) {
    showError({ text: err?.response?.data?.message || t('common.error') });
  }
}

async function openDetailModal(expense) {
  try {
    const res = await api.get(`/expenses/${expense.id}`);
    detailExpense.value = res.data?.data ?? expense;
    showDetailModal.value = true;
  } catch (err) {
    showError({ text: err?.response?.data?.message || t('common.error') });
  }
}

function closeFormModal() {
  showFormModal.value = false;
  editingExpense.value = null;
}

function closeDetailModal() {
  showDetailModal.value = false;
  detailExpense.value = null;
}

function openPayModal(expense) {
  if (!expense || expense.status !== 'posted') return;
  payingExpense.value = expense;
  payModalOpen.value = true;
}

function closePayModal() {
  payModalOpen.value = false;
  payingExpense.value = null;
}

async function onPaymentSaved() {
  if (showDetailModal.value && detailExpense.value?.id) {
    try {
      const res = await api.get(`/expenses/${detailExpense.value.id}`);
      if (res.data?.data) {
        detailExpense.value = res.data.data;
      }
    } catch {
      // Non-blocking: list refresh still runs
    }
  }
  await fetchExpenses(meta.current_page);
}

async function onExpenseSaved(savedExpense) {
  const wasEdit = Boolean(editingExpense.value);
  closeFormModal();
  if (showDetailModal.value && savedExpense?.id && detailExpense.value?.id === savedExpense.id) {
    detailExpense.value = savedExpense;
  }
  await fetchExpenses(wasEdit ? meta.current_page : 1);
}

function editFromDetail(expense) {
  closeDetailModal();
  openEditModal(expense);
}

async function postExpenseAction(expense) {
  if (actionLoading.value || expense.status !== 'draft') return;

  const confirmed = await confirmAction({
    title: t('expenses.postTitle'),
    text: t('expenses.postConfirm', { number: expense.expense_number }),
    icon: 'question',
    confirmButtonText: t('expenses.confirmPostBtn'),
    cancelButtonText: t('common.cancel'),
  });
  if (!confirmed) return;

  actionLoading.value = true;
  try {
    const res = await api.post(`/expenses/${expense.id}/post`);
    const updated = res.data?.data;
    if (showDetailModal.value && detailExpense.value?.id === expense.id && updated) {
      detailExpense.value = updated;
    }
    showSuccess({ text: res.data?.message || t('expenses.posted') });
    await fetchExpenses(meta.current_page);
  } catch (err) {
    showError({ text: err?.response?.data?.message || t('common.error') });
  } finally {
    actionLoading.value = false;
  }
}

async function cancelExpenseAction(expense) {
  if (actionLoading.value || expense.status !== 'draft') return;

  const swal = getSwalInstance();
  const resPrompt = await swal.fire({
    title: t('expenses.cancelTitle'),
    text: t('expenses.cancelConfirm', { number: expense.expense_number }),
    input: 'text',
    inputPlaceholder: t('expenses.cancelReasonPlaceholder'),
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: t('expenses.confirmCancelBtn'),
    cancelButtonText: t('common.cancel'),
    customClass: {
      confirmButton: 'sarh-swal-btn sarh-swal-delete',
      cancelButton: 'sarh-swal-btn sarh-swal-cancel',
    },
  });
  if (!resPrompt.isConfirmed) return;

  actionLoading.value = true;
  try {
    const res = await api.post(`/expenses/${expense.id}/cancel`, {
      reason: resPrompt.value || null,
    });
    const updated = res.data?.data;
    if (showDetailModal.value && detailExpense.value?.id === expense.id && updated) {
      detailExpense.value = updated;
    }
    showSuccess({ text: res.data?.message || t('expenses.cancelled') });
    await fetchExpenses(meta.current_page);
  } catch (err) {
    showError({ text: err?.response?.data?.message || t('common.error') });
  } finally {
    actionLoading.value = false;
  }
}

async function deleteFromDetail(expense) {
  const deleted = await handleDelete(expense);
  if (deleted) {
    closeDetailModal();
  }
}

async function handleDelete(expense) {
  if (actionLoading.value) return false;
  if (expense.status !== 'draft') {
    showError({ text: t('expenses.cannotDeletePosted') });
    return false;
  }

  const confirmed = await confirmDelete({
    text: t('expenses.confirmDeleteExpense', { number: expense.expense_number }),
  });
  if (!confirmed) return false;

  actionLoading.value = true;
  try {
    await api.delete(`/expenses/${expense.id}`);
    removeId(expense.id);
    showSuccess({ text: t('expenses.deleted') });
    await fetchExpenses(meta.current_page);
    return true;
  } catch (err) {
    showError({ text: err?.response?.data?.message || t('common.error') });
    return false;
  } finally {
    actionLoading.value = false;
  }
}

const bulkDeleting = ref(false);
const {
  selectedIds,
  selectableItems,
  allPageSelected,
  somePageSelected,
  isSelected,
  toggleAllOnPage,
  toggleRow,
  clearSelection,
  removeId,
} = useBulkSelection(expenses, { canSelect: (expense) => expense.status === 'draft' });

async function deleteSelectedExpenses() {
  if (!selectedIds.value.length || bulkDeleting.value) return;

  const count = selectedIds.value.length;
  const confirmed = await confirmDelete({
    title: t('common.confirmBulkDeleteTitle'),
    text: t('common.confirmBulkDeleteText', { count }),
    confirmButtonText: t('common.confirmBulkDeleteBtn', { count }),
    cancelButtonText: t('common.cancel'),
  });
  if (!confirmed) return;

  bulkDeleting.value = true;
  const { deletedCount, failedCount, firstErrorMessage } = await deleteRecordsSequentially(
    [...selectedIds.value],
    (id) => api.delete(`/expenses/${id}`)
  );
  bulkDeleting.value = false;

  clearSelection();
  await fetchExpenses(meta.current_page);

  if (deletedCount > 0 && failedCount === 0) {
    showSuccess({ text: t('common.bulkDeleteSuccess', { count: deletedCount }) });
  } else {
    showError({ text: firstErrorMessage || t('common.bulkDeletePartialError', { count: failedCount }) });
  }
}

async function openAttachmentPreview({ expenseId, itemId, attachment }) {
  closeAttachmentPreview();
  previewState.show = true;
  previewState.loading = true;
  previewState.name = attachment.original_name || 'attachment';
  previewState.isPdf = String(attachment.mime_type || '').toLowerCase().includes('pdf');

  try {
    const res = await api.get(
      `/expenses/${expenseId}/items/${itemId}/attachments/${attachment.id}/view`,
      { responseType: 'blob' }
    );
    const mime = attachment.mime_type || res.data?.type || 'application/octet-stream';
    const blob = new Blob([res.data], { type: mime });
    previewState.blobUrl = URL.createObjectURL(blob);
  } catch (err) {
    closeAttachmentPreview();
    showError({ text: err?.response?.data?.message || t('common.error') });
  } finally {
    previewState.loading = false;
  }
}

function closeAttachmentPreview() {
  if (previewState.blobUrl) {
    URL.revokeObjectURL(previewState.blobUrl);
  }
  previewState.show = false;
  previewState.loading = false;
  previewState.name = '';
  previewState.isPdf = false;
  previewState.blobUrl = '';
}

onMounted(() => {
  fetchExpenses(1);
});

onBeforeUnmount(() => {
  closeAttachmentPreview();
});
</script>
