<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-sm" @keydown.esc="$emit('close')">
    <div class="w-full max-w-[640px] max-h-[92vh] overflow-y-auto rounded-3xl bg-[var(--card)] p-6 shadow-2xl border border-[var(--border)] text-[var(--text)]">
      <!-- Title -->
      <div class="flex items-center justify-between border-b border-[var(--border)] pb-3 mb-4">
        <div class="flex items-center gap-2">
          <span class="w-3 h-3 rounded-full bg-emerald-500"></span>
          <h3 class="text-xl font-black">{{ $t('pos.modals.pay.title') }}</h3>
        </div>
        <button
          type="button"
          class="rounded-xl p-1.5 text-[var(--muted)] hover:bg-[var(--border)] hover:text-[var(--text)] transition cursor-pointer"
          @click="$emit('close')"
        >
          <X class="w-5 h-5" />
        </button>
      </div>

      <!-- Total Required -->
      <div class="mb-4 rounded-2xl bg-[var(--soft)] p-4 text-center text-[var(--crimson)] border border-[var(--crimson)]/20 shadow-sm">
        <span class="block text-sm font-bold text-[var(--muted)] mb-1">{{ $t('pos.modals.pay.amountRequired') }}</span>
        <b class="text-3xl font-black tracking-tight">{{ formatNumber(totalAmount) }} <small class="text-base font-normal">{{ $t('common.currency') }}</small></b>
      </div>

      <div v-if="availableMethods.length === 0" class="p-4 rounded-2xl bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-900 text-red-700 dark:text-red-300 text-sm font-bold text-center mb-4">
        {{ $t('pos.modals.pay.noMethodsAvailable') }}
      </div>

      <!-- Payment Lines -->
      <div v-else class="space-y-3 mb-4">
        <div
          v-for="(line, idx) in paymentLines"
          :key="line.uid"
          class="rounded-2xl border border-[var(--border)] bg-[var(--bar)]/60 p-3.5 space-y-3"
        >
          <!-- Method selector row -->
          <div class="flex items-center gap-2">
            <div class="grid flex-1 grid-cols-3 gap-2">
              <button
                v-for="method in availableMethods"
                :key="method.id"
                type="button"
                :class="[
                  'flex items-center justify-center gap-1.5 py-2 px-2 rounded-xl border-2 transition font-bold text-xs cursor-pointer',
                  line.payment_method_id === method.id
                    ? 'border-[var(--crimson)] bg-[var(--soft)] text-[var(--crimson)] shadow-sm'
                    : 'border-[var(--border)] bg-[var(--card)] text-[var(--text)] hover:border-[var(--muted)]'
                ]"
                @click="selectLineMethod(line, method)"
              >
                <Banknote v-if="method.type === 'cash'" class="w-4 h-4 shrink-0" />
                <CreditCard v-else-if="method.type === 'visa'" class="w-4 h-4 shrink-0" />
                <Building2 v-else class="w-4 h-4 shrink-0" />
                <span class="truncate">{{ methodLabel(method) }}</span>
              </button>
            </div>

            <button
              v-if="paymentLines.length > 1"
              type="button"
              class="p-2 rounded-xl border border-[var(--border)] text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30 transition cursor-pointer"
              :title="$t('pos.modals.pay.removeLine')"
              @click="removePaymentLine(idx)"
            >
              <Trash2 class="w-4 h-4" />
            </button>
          </div>

          <!-- Amounts row -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold mb-1 text-[var(--muted)]">{{ $t('pos.modals.pay.allocatedAmount') }}</label>
              <input
                v-model.number="line.amount"
                type="number"
                min="0"
                step="any"
                class="w-full h-10 px-3 text-center text-base font-black rounded-xl border border-[var(--border)] bg-[var(--card)] text-[var(--text)] outline-none focus:border-[var(--crimson)]"
                @input="onAllocatedInput(line)"
              />
            </div>

            <div v-if="isLineCash(line)">
              <label class="block text-xs font-bold mb-1 text-[var(--muted)]">{{ $t('pos.modals.pay.tenderedAmount') }}</label>
              <input
                :ref="idx === 0 ? setFirstTenderedRef : undefined"
                v-model.number="line.tendered_amount"
                type="number"
                min="0"
                step="any"
                class="w-full h-10 px-3 text-center text-base font-black rounded-xl border border-[var(--border)] bg-[var(--card)] text-[var(--text)] outline-none focus:border-[var(--crimson)]"
                @keyup.enter="confirmPayment(true)"
              />
            </div>

            <div v-else>
              <label class="block text-xs font-bold mb-1 text-[var(--muted)]">{{ $t('pos.modals.pay.referenceLabel') }}</label>
              <input
                v-model="line.reference"
                type="text"
                maxlength="255"
                :placeholder="$t('pos.modals.pay.referencePlaceholder')"
                class="w-full h-10 px-3 text-xs rounded-xl border border-[var(--border)] bg-[var(--card)] text-[var(--text)] outline-none focus:border-[var(--crimson)]"
              />
            </div>
          </div>

          <!-- Cash quick denominations & per-line change -->
          <div v-if="isLineCash(line)" class="flex flex-wrap items-center justify-between gap-2 pt-1">
            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="amt in quickAmountsForLine(line)"
                :key="amt"
                type="button"
                class="px-2.5 py-1 rounded-lg border border-[var(--border)] bg-[var(--card)] text-[var(--text)] text-xs font-bold hover:bg-[var(--border)] transition cursor-pointer"
                @click="line.tendered_amount = amt"
              >
                {{ amt === Number(line.amount || 0) ? $t('pos.modals.pay.exactAmount') : `${formatNumber(amt)} ${$t('common.currency')}` }}
              </button>
            </div>

            <div class="text-xs font-bold">
              <span class="text-[var(--muted)] me-1">{{ $t('pos.modals.pay.changeDue') }}</span>
              <span :class="lineTenderedValid(line) ? 'text-emerald-600 dark:text-emerald-400 font-black' : 'text-red-600 font-bold'">
                {{ lineTenderedValid(line) ? `${formatNumber(lineChange(line))} ${$t('common.currency')}` : $t('pos.modals.pay.insufficientAmount') }}
              </span>
            </div>
          </div>
        </div>

        <!-- Add split payment line button -->
        <button
          v-if="availableMethods.length > 1"
          type="button"
          class="w-full h-9 rounded-xl border border-dashed border-[var(--border)] text-xs font-bold text-[var(--muted)] hover:border-[var(--crimson)] hover:text-[var(--crimson)] transition flex items-center justify-center gap-1.5 cursor-pointer"
          @click="addPaymentLine"
        >
          <Plus class="w-4 h-4" />
          <span>{{ $t('pos.modals.pay.addPaymentLine') }}</span>
        </button>

        <!-- Reconciliation summary -->
        <div class="rounded-xl bg-[var(--bar)] border border-[var(--border)] px-3.5 py-2.5 flex items-center justify-between text-xs font-bold">
          <span class="text-[var(--muted)]">{{ $t('pos.modals.pay.totalAllocated') }} <b class="text-[var(--text)] font-mono">{{ formatNumber(totalAllocated) }}</b></span>
          <span :class="isReconciled ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600'">
            {{ $t('pos.modals.pay.remainingDue') }} <b class="font-mono">{{ formatNumber(remainingAmount) }}</b> {{ $t('common.currency') }}
          </span>
        </div>
      </div>

      <!-- Notes Field -->
      <div class="mb-5">
        <label class="block text-xs font-semibold mb-1 text-[var(--muted)]">{{ $t('pos.modals.pay.notesLabel') }}</label>
        <input
          v-model="notes"
          type="text"
          :placeholder="$t('pos.modals.pay.notesPlaceholder')"
          class="w-full h-10 px-3 text-sm rounded-xl border border-[var(--border)] bg-[var(--card)] text-[var(--text)] outline-none focus:border-[var(--crimson)] transition"
          @keyup.enter="confirmPayment(true)"
        />
      </div>

      <!-- Actions -->
      <div class="flex flex-col sm:flex-row gap-3 pt-2 border-t border-[var(--border)]">
        <button
          type="button"
          class="h-12 px-5 rounded-xl border border-[var(--border)] bg-[var(--card)] text-[var(--text)] font-bold text-sm hover:bg-[var(--border)] transition cursor-pointer order-3 sm:order-1"
          :disabled="loading"
          @click="$emit('close')"
        >
          {{ $t('pos.modals.pay.cancelEsc') }}
        </button>

        <button
          type="button"
          class="h-12 px-4 rounded-xl border-2 border-emerald-600 text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40 hover:bg-emerald-100 dark:hover:bg-emerald-900/40 font-bold text-sm transition disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center gap-1.5 cursor-pointer order-2"
          :disabled="!canSubmit"
          :title="$t('pos.modals.pay.saveOnlyTooltip')"
          @click="confirmPayment(false)"
        >
          <Check class="w-4 h-4 text-emerald-600" />
          <span>{{ $t('pos.modals.pay.saveOnly') }}</span>
        </button>

        <button
          type="button"
          class="flex-1 h-12 rounded-xl bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white font-black text-base transition disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center gap-2 shadow-lg shadow-emerald-600/30 cursor-pointer order-1 sm:order-3"
          :disabled="!canSubmit"
          @click="confirmPayment(true)"
        >
          <span v-if="loading" class="animate-spin h-5 w-5 border-2 border-white border-t-transparent rounded-full"></span>
          <Printer v-else class="w-5 h-5" />
          <span>{{ $t('pos.modals.pay.saveAndPrint') }}</span>
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick } from 'vue';
import { useI18n } from 'vue-i18n';
import { X, Banknote, CreditCard, Building2, Printer, Check, Plus, Trash2 } from 'lucide-vue-next';

const { t, te } = useI18n();

const props = defineProps({
  totalAmount: {
    type: Number,
    required: true,
  },
  paymentMethods: {
    type: Array,
    default: () => [],
  },
  loading: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['close', 'confirm']);

const firstTenderedRef = ref(null);
const setFirstTenderedRef = (el) => {
  firstTenderedRef.value = el;
};

let lineUid = 0;
const paymentLines = ref([]);
const notes = ref('');

const availableMethods = computed(() => {
  return (props.paymentMethods || []).filter((m) => m && m.id && m.type);
});

function methodById(id) {
  return availableMethods.value.find((m) => m.id === id) || null;
}

function methodLabel(method) {
  if (!method) return '';
  if (method.name) return method.name;
  if (method.type && te(`pos.paymentMethods.${method.type}`)) {
    return t(`pos.paymentMethods.${method.type}`);
  }
  return '';
}

function isLineCash(line) {
  return methodById(line.payment_method_id)?.type === 'cash';
}

function lineChange(line) {
  if (!isLineCash(line)) return 0;
  const diff = Number(line.tendered_amount || 0) - Number(line.amount || 0);
  return Math.max(0, Math.round(diff * 100) / 100);
}

function lineTenderedValid(line) {
  const amt = Number(line.amount || 0);
  if (amt <= 0) return false;
  if (!isLineCash(line)) return true;
  return Math.round(Number(line.tendered_amount || 0) * 100) >= Math.round(amt * 100);
}

function quickAmountsForLine(line) {
  const amt = Math.round(Number(line.amount || 0) * 100) / 100;
  const standard = [amt, 100, 200, 500, 1000, 2000];
  return Array.from(new Set(standard.filter((v) => v >= amt && v > 0))).slice(0, 5);
}

function onAllocatedInput(line) {
  if (!isLineCash(line)) {
    line.tendered_amount = Number(line.amount || 0);
  }
}

function selectLineMethod(line, method) {
  line.payment_method_id = method.id;
  if (method.type !== 'cash') {
    line.tendered_amount = Number(line.amount || 0);
  } else {
    line.tendered_amount = Number(line.amount || 0);
    line.reference = '';
  }
}

const totalAllocated = computed(() => {
  const sum = paymentLines.value.reduce((acc, l) => acc + Number(l.amount || 0), 0);
  return Math.round(sum * 100) / 100;
});

const remainingAmount = computed(() => {
  return Math.round((props.totalAmount - totalAllocated.value) * 100) / 100;
});

const isReconciled = computed(() => {
  return Math.round(totalAllocated.value * 100) === Math.round(props.totalAmount * 100);
});

const canSubmit = computed(() => {
  if (props.loading || availableMethods.value.length === 0 || paymentLines.value.length === 0) {
    return false;
  }
  if (!isReconciled.value) return false;
  return paymentLines.value.every((l) => lineTenderedValid(l));
});

function addPaymentLine() {
  if (availableMethods.value.length === 0) return;
  const usedIds = new Set(paymentLines.value.map((l) => l.payment_method_id));
  const nextMethod = availableMethods.value.find((m) => !usedIds.has(m.id)) || availableMethods.value[0];
  const rem = Math.max(0, remainingAmount.value);

  paymentLines.value.push({
    uid: ++lineUid,
    payment_method_id: nextMethod.id,
    amount: rem,
    tendered_amount: rem,
    reference: '',
  });
}

function removePaymentLine(idx) {
  if (paymentLines.value.length <= 1) return;
  paymentLines.value.splice(idx, 1);
}

function formatNumber(num) {
  return Number(num || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function confirmPayment(autoPrint = true) {
  if (!canSubmit.value) return;

  const payments = paymentLines.value.map((line) => {
    const isCash = isLineCash(line);
    const amount = Math.round(Number(line.amount || 0) * 100) / 100;
    const tendered = isCash ? Math.round(Number(line.tendered_amount || 0) * 100) / 100 : amount;
    const change = isCash ? Math.max(0, Math.round((tendered - amount) * 100) / 100) : 0;

    return {
      payment_method_id: line.payment_method_id,
      amount,
      tendered_amount: tendered,
      change_amount: change,
      reference: !isCash && line.reference ? line.reference.trim() : null,
    };
  });

  emit('confirm', {
    payments,
    notes: notes.value,
    autoPrint,
  });
}

function onModalKeyDown(e) {
  if (e.key === 'F10') {
    e.preventDefault();
    confirmPayment(true);
  }
}

onMounted(() => {
  window.addEventListener('keydown', onModalKeyDown);
  if (availableMethods.value.length > 0) {
    const first = availableMethods.value[0];
    paymentLines.value = [{
      uid: ++lineUid,
      payment_method_id: first.id,
      amount: props.totalAmount,
      tendered_amount: props.totalAmount,
      reference: '',
    }];
  }
  nextTick(() => {
    firstTenderedRef.value?.focus();
    firstTenderedRef.value?.select();
  });
});

onUnmounted(() => {
  window.removeEventListener('keydown', onModalKeyDown);
});
</script>
