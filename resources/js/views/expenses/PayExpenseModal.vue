<template>
  <AppModal
    :open="open"
    :title="$t('expenses.payModalTitle')"
    :subtitle="modalSubtitle"
    width-class="max-w-xl sm:max-w-2xl"
    @close="emit('close')"
  >
    <div v-if="loadingBalance" class="flex items-center justify-center py-12">
      <div class="inline-flex items-center gap-2 text-sm text-[var(--muted)]">
        <span class="h-4 w-4 animate-spin rounded-full border-2 border-[var(--crimson)] border-t-transparent"></span>
        <span>{{ $t('expenses.loadingOutstanding') }}</span>
      </div>
    </div>

    <div
      v-else-if="loadError"
      class="flex items-center gap-2 rounded-xl border border-[var(--crimson)]/25 bg-[var(--crimson-soft)] px-4 py-3 text-xs font-bold text-[var(--crimson)]"
      role="alert"
    >
      <AlertCircle class="h-4 w-4 shrink-0" />
      <span>{{ loadError }}</span>
    </div>

    <div
      v-else-if="outstandingCents <= 0"
      class="flex items-center gap-2 rounded-xl border border-[var(--gold)]/35 bg-[var(--gold-soft)] px-4 py-3 text-xs font-bold text-[var(--gold-strong)]"
      role="status"
    >
      <Info class="h-4 w-4 shrink-0" />
      <span>{{ $t('expenses.noOutstandingBalance') }}</span>
    </div>

    <form v-else id="pay-expense-form" class="space-y-5" @submit.prevent="submitPayment">
      <!-- Top Error Banner -->
      <div
        v-if="submitError"
        class="flex items-center gap-2 rounded-xl border border-[var(--crimson)]/25 bg-[var(--crimson-soft)] px-4 py-3 text-xs font-bold text-[var(--crimson)]"
        role="alert"
      >
        <AlertCircle class="h-4 w-4 shrink-0" />
        <span>{{ submitError }}</span>
      </div>

      <!-- Remaining Amount Preview Card -->
      <div class="rounded-2xl border border-[var(--border)] bg-[var(--bg)] p-4 space-y-2.5 text-xs">
        <div class="flex items-center justify-between gap-3">
          <span class="text-[var(--muted)]">{{ $t('expenses.expenseTotal') }}</span>
          <span class="font-mono font-bold text-[var(--text)]">
            {{ formatMoney(summary.total) }} {{ $t('common.currency') }}
          </span>
        </div>
        <div class="flex items-center justify-between gap-3">
          <span class="text-[var(--muted)]">{{ $t('expenses.previouslyPaid') }}</span>
          <span class="font-mono font-bold text-[var(--text)]">
            {{ formatMoney(summary.paid_amount) }} {{ $t('common.currency') }}
          </span>
        </div>
        <div class="flex items-center justify-between gap-3 border-t border-[var(--border)] pt-2">
          <span class="font-bold text-[var(--text)]">{{ $t('expenses.outstandingAmount') }}</span>
          <span class="font-mono text-sm font-black text-[var(--text)]">
            {{ formatMoney(summary.outstanding_amount) }} {{ $t('common.currency') }}
          </span>
        </div>
        <div class="flex items-center justify-between gap-3">
          <span class="text-[var(--muted)]">{{ $t('expenses.currentPayment') }}</span>
          <span class="font-mono font-bold text-[var(--crimson)]">
            {{ formatMoney(currentPaymentNumber) }} {{ $t('common.currency') }}
          </span>
        </div>
        <div class="flex items-center justify-between gap-3 border-t border-[var(--border)] pt-2">
          <span class="font-bold text-[var(--text)]">{{ $t('expenses.remainingAmount') }}</span>
          <span
            class="font-mono text-sm font-black"
            :class="remainingCents < 0 ? 'text-[var(--crimson)]' : 'text-[var(--success)]'"
          >
            {{ formatMoney(remainingNumber) }} {{ $t('common.currency') }}
          </span>
        </div>
      </div>

      <!-- Journal, Payment Method, Amount -->
      <div class="space-y-4">
        <!-- 1. Journal (Cash/Bank active only) -->
        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">
            {{ $t('supplierPayments.journal') }} <span class="text-[var(--crimson)]">*</span>
          </label>
          <SearchableSelect
            v-model="form.journal_id"
            :fetch-options="fetchJournalOptions"
            :paginate="15"
            :placeholder="$t('supplierPayments.selectJournal')"
            :search-placeholder="$t('supplierPayments.searchJournals')"
            @change="onJournalChange"
          />
          <p v-if="errors.journal_id" class="mt-1 text-xs text-[var(--crimson)]">
            {{ errors.journal_id[0] }}
          </p>
        </div>

        <!-- 2. Payment Method (Active bank_cash-linked methods matching selected Journal type) -->
        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">
            {{ $t('supplierPayments.paymentMethod') }} <span class="text-[var(--crimson)]">*</span>
          </label>
          <SearchableSelect
            v-model="form.payment_method_id"
            :fetch-options="fetchPaymentMethodOptions"
            :disabled="!selectedJournalType"
            :placeholder="$t('supplierPayments.selectPaymentMethod')"
            :search-placeholder="$t('supplierPayments.searchPaymentMethods')"
          />
          <p v-if="errors.payment_method_id" class="mt-1 text-xs text-[var(--crimson)]">
            {{ errors.payment_method_id[0] }}
          </p>
        </div>

        <!-- 3. Amount -->
        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">
            {{ $t('supplierPayments.amount') }} <span class="text-[var(--crimson)]">*</span>
          </label>
          <input
            v-model="form.amount"
            type="number"
            step="0.01"
            min="0.01"
            :max="summary.outstanding_amount"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 font-mono text-sm font-bold text-[var(--text)] outline-none transition focus:border-[var(--crimson)] focus:ring-4 focus:ring-[var(--crimson-soft)]"
          />
          <p v-if="amountErrorMessage" class="mt-1 text-xs font-semibold text-[var(--crimson)]">
            {{ amountErrorMessage }}
          </p>
        </div>
      </div>

      <!-- Draft Lifecycle Info -->
      <div class="flex items-start gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 py-2.5 text-xs text-[var(--muted)]">
        <Info class="mt-0.5 h-3.5 w-3.5 shrink-0" />
        <span>{{ $t('expenses.draftPaymentNotice') }}</span>
      </div>
    </form>

    <template #footer>
      <div class="flex items-center justify-end gap-2.5">
        <button
          type="button"
          class="inline-flex h-10 items-center justify-center rounded-xl border border-[var(--border)] bg-[var(--card)] px-4 text-sm font-bold text-[var(--text)] hover:bg-[var(--bg)] cursor-pointer"
          @click="emit('close')"
        >
          {{ $t('common.cancel') }}
        </button>
        <button
          v-if="!loadingBalance && !loadError && outstandingCents > 0"
          type="submit"
          form="pay-expense-form"
          :disabled="saving || Boolean(liveAmountValidationError)"
          class="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-[var(--crimson)] px-5 text-sm font-bold text-white shadow-xs transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
        >
          <span
            v-if="saving"
            class="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent"
          ></span>
          <span>{{ $t('common.save') }}</span>
        </button>
      </div>
    </template>
  </AppModal>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { AlertCircle, Info } from 'lucide-vue-next';
import SearchableSelect from '../../components/common/SearchableSelect.vue';
import AppModal from '../../components/ui/AppModal.vue';
import api from '../../services/api';
import { createPayment } from '../../services/paymentsApi';
import { useNotificationStore } from '../../stores/notification';
import { getLocalTodayDate } from '../../utils/date';
import { formatMoney } from '../../utils/format';
import { createPaginatedFetcher } from '../../utils/selectFetchers';

const props = defineProps({
  open: { type: Boolean, default: false },
  expense: { type: Object, default: null },
});

const emit = defineEmits(['close', 'saved']);

const { t } = useI18n();
const notificationStore = useNotificationStore();

const loadingBalance = ref(false);
const loadError = ref('');
const saving = ref(false);
const submitError = ref('');
const errors = ref({});
const loadedExpense = ref(null);

const summary = ref({
  total: '0.00',
  paid_amount: '0.00',
  outstanding_amount: '0.00',
});

const form = ref({
  journal_id: null,
  payment_method_id: null,
  amount: '',
});
const selectedJournalType = ref('');

const modalSubtitle = computed(() => {
  const target = loadedExpense.value || props.expense;
  if (!target) return t('expenses.payModalTitle');
  const expNo = target.expense_number || '';
  const contactName = target.contact?.name || '';
  return contactName ? `${expNo} — ${contactName}` : expNo;
});

const toCents = (val) => Math.round((Number(val) || 0) * 100);
const outstandingCents = computed(() => toCents(summary.value.outstanding_amount));
const currentPaymentCents = computed(() => toCents(form.value.amount));
const currentPaymentNumber = computed(() => currentPaymentCents.value / 100);
const remainingCents = computed(() => outstandingCents.value - currentPaymentCents.value);
const remainingNumber = computed(() => remainingCents.value / 100);

const liveAmountValidationError = computed(() => {
  if (form.value.amount === '' || form.value.amount === null || currentPaymentCents.value <= 0) {
    return t('expenses.amountRequired');
  }
  if (currentPaymentCents.value > outstandingCents.value) {
    return t('expenses.amountExceedsOutstanding');
  }
  return '';
});

const amountErrorMessage = computed(() => {
  if (errors.value.amount?.[0]) return errors.value.amount[0];
  if (errors.value['allocations.0.allocated_amount']?.[0]) {
    return errors.value['allocations.0.allocated_amount'][0];
  }
  return liveAmountValidationError.value;
});

const fetchJournalOptions = createPaginatedFetcher(
  '/accounting/journals',
  () => ({ is_active: 1, type: 'cash,bank' }),
  (j) => ({
    value: j.id,
    label: j.code ? `${j.code} — ${j.name}` : j.name,
    raw: j,
  })
);

const fetchPaymentMethodOptions = async ({ search = '' } = {}) => {
  if (!selectedJournalType.value) {
    return {
      options: [],
      hasMore: false,
      total: 0,
      currentPage: 1,
      lastPage: 1,
    };
  }

  try {
    const res = await api.get('/payment-methods');
    const rows = Array.isArray(res.data?.data) ? res.data.data : [];
    const active = rows.filter((pm) => {
      if (
        pm.is_active === false
        || pm.is_active === 0
        || !pm.account
        || pm.account.is_active === false
        || pm.account.is_active === 0
        || pm.account.account_type?.code !== 'bank_cash'
      ) {
        return false;
      }

      if (selectedJournalType.value === 'cash') {
        return pm.type === 'cash';
      }
      if (selectedJournalType.value === 'bank') {
        return pm.type === 'bank_transfer' || pm.type === 'visa';
      }
      return false;
    });
    const query = search.trim().toLowerCase();
    const filtered = query
      ? active.filter((pm) => {
          const name = String(pm.name || '').toLowerCase();
          const acc = String(pm.account?.name || '').toLowerCase();
          return name.includes(query) || acc.includes(query);
        })
      : active;

    const options = filtered.map((pm) => ({
      value: pm.id,
      label: pm.account?.name ? `${pm.name} (${pm.account.name})` : pm.name,
      raw: pm,
    }));

    return {
      options,
      hasMore: false,
      total: options.length,
      currentPage: 1,
      lastPage: 1,
    };
  } catch (err) {
    submitError.value = err.response?.data?.message || t('common.error');
    return {
      options: [],
      hasMore: false,
      total: 0,
      currentPage: 1,
      lastPage: 1,
    };
  }
};

const initModal = async () => {
  loadError.value = '';
  submitError.value = '';
  errors.value = {};
  loadedExpense.value = null;
  form.value = {
    journal_id: null,
    payment_method_id: null,
    amount: '',
  };
  selectedJournalType.value = '';
  summary.value = {
    total: '0.00',
    paid_amount: '0.00',
    outstanding_amount: '0.00',
  };

  if (!props.expense?.id) {
    loadError.value = t('expenses.outstandingLoadError');
    return;
  }

  loadingBalance.value = true;
  try {
    const res = await api.get(`/expenses/${props.expense.id}`);
    const fresh = res.data?.data;
    if (!fresh) {
      loadError.value = t('expenses.outstandingLoadError');
      return;
    }

    loadedExpense.value = fresh;
    summary.value = {
      total: fresh.total ?? '0.00',
      paid_amount: fresh.paid_amount ?? '0.00',
      outstanding_amount: fresh.outstanding_amount ?? fresh.total ?? '0.00',
    };
    form.value.amount = Number(summary.value.outstanding_amount || 0).toFixed(2);
  } catch (err) {
    loadError.value = err.response?.data?.message || t('expenses.outstandingLoadError');
  } finally {
    loadingBalance.value = false;
  }
};

const onJournalChange = (_val, opt) => {
  selectedJournalType.value = String(opt?.raw?.type || '').toLowerCase();
  form.value.payment_method_id = null;
};

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      initModal();
    }
  }
);

const submitPayment = async () => {
  if (saving.value) return;

  errors.value = {};
  submitError.value = '';

  if (!form.value.journal_id) {
    errors.value.journal_id = [t('supplierPayments.validation.journalRequired')];
    return;
  }

  if (!form.value.payment_method_id) {
    errors.value.payment_method_id = [t('supplierPayments.validation.paymentMethodRequired')];
    return;
  }

  if (liveAmountValidationError.value) {
    errors.value.amount = [liveAmountValidationError.value];
    return;
  }

  const target = loadedExpense.value || props.expense;
  saving.value = true;
  const amountStr = Number(form.value.amount).toFixed(2);

  const payload = {
    payment_type: 'send',
    related_type: 'supplier',
    contact_id: target.contact_id ?? null,
    account_id: null,
    payment_method_id: form.value.payment_method_id,
    journal_id: form.value.journal_id,
    payment_date: getLocalTodayDate(),
    amount: amountStr,
    allocations: [
      {
        expense_id: target.id,
        allocated_amount: amountStr,
      },
    ],
  };

  try {
    const res = await createPayment(payload);
    notificationStore.success(t('expenses.paymentCreatedSuccess'));
    emit('saved', res.data?.data);
    emit('close');
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      errors.value = err.response.data.errors;
    }
    submitError.value = err.response?.data?.message || t('common.error');
  } finally {
    saving.value = false;
  }
};
</script>
