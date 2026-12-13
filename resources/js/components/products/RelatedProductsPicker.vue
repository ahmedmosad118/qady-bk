<template>
  <div class="mb-3.5 text-start">
    <div class="mb-1.5 flex items-center justify-between gap-2">
      <label :for="inputId" class="block text-sm font-bold text-gray-700 dark:text-gray-300">
        {{ $t('products.related.title') }}
      </label>
      <span class="text-xs font-semibold tabular-nums text-[var(--muted)]">
        {{ modelValue.length }} / {{ max }}
      </span>
    </div>
    <p class="mb-2 text-xs text-[var(--muted)]">{{ $t('products.related.hint') }}</p>

    <!-- Search -->
    <div ref="containerRef" class="relative">
      <Search
        class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--muted)]"
        aria-hidden="true"
      />
      <input
        :id="inputId"
        v-model="query"
        type="text"
        autocomplete="off"
        :disabled="loading || isFull"
        :placeholder="isFull ? $t('products.related.maxReached', { max }) : $t('products.related.searchPlaceholder')"
        class="w-full rounded-xl border py-2.5 pe-3.5 ps-9 text-sm font-medium text-gray-900 outline-hidden transition-all placeholder:text-gray-400 disabled:cursor-not-allowed disabled:opacity-60 dark:text-white dark:placeholder:text-gray-500"
        :class="error
          ? 'border-rose-500 bg-rose-50/40 dark:border-rose-500 dark:bg-rose-950/20'
          : 'border-gray-200 bg-gray-50 focus:border-[#A3162B] focus:bg-white focus:ring-2 focus:ring-[#A3162B]/20 dark:border-gray-700 dark:bg-gray-800 dark:focus:bg-gray-800'"
        @focus="open = query.trim() !== ''"
        @keydown.esc="open = false"
      />

      <div
        v-if="open"
        class="absolute inset-x-0 top-full z-20 mt-1 max-h-64 overflow-y-auto rounded-xl border border-[var(--border)] bg-[var(--card)] p-1.5 shadow-lg"
        role="listbox"
      >
        <p v-if="searching" class="px-2.5 py-2 text-xs text-[var(--muted)]">{{ $t('products.related.searching') }}</p>
        <p v-else-if="searchFailed" class="px-2.5 py-2 text-xs text-rose-500">{{ $t('products.related.searchError') }}</p>
        <p v-else-if="!results.length" class="px-2.5 py-2 text-xs text-[var(--muted)]">{{ $t('products.related.noResults') }}</p>
        <button
          v-for="product in results"
          v-else
          :key="product.id"
          type="button"
          role="option"
          class="flex w-full items-center justify-between gap-3 rounded-lg px-2.5 py-2 text-start text-sm transition-colors hover:bg-[var(--bg)]"
          @click="addProduct(product)"
        >
          <span class="min-w-0">
            <span class="block truncate font-semibold text-[var(--text)]">{{ product.name }}</span>
            <span v-if="product.author" class="block truncate text-xs text-[var(--muted)]">{{ product.author }}</span>
          </span>
          <span v-if="product.barcode" dir="ltr" class="shrink-0 font-mono text-xs text-[var(--muted)]">{{ product.barcode }}</span>
        </button>
      </div>
    </div>

    <!-- Selected books, in display order -->
    <p v-if="loading" class="mt-2 text-xs text-[var(--muted)]">{{ $t('products.related.loading') }}</p>
    <p v-else-if="!modelValue.length" class="mt-2 text-xs text-[var(--muted)]">{{ $t('products.related.empty') }}</p>
    <ol v-else class="mt-2 divide-y divide-[var(--border)] overflow-hidden rounded-xl border border-[var(--border)]">
      <li
        v-for="(product, index) in modelValue"
        :key="product.id"
        class="flex items-center gap-2 bg-[var(--card)] px-3 py-2"
      >
        <span class="w-5 shrink-0 text-center text-xs font-bold tabular-nums text-[var(--muted)]">{{ index + 1 }}</span>
        <span class="min-w-0 flex-1">
          <span class="block truncate text-sm font-semibold text-[var(--text)]">{{ product.name }}</span>
          <span v-if="product.barcode" dir="ltr" class="block truncate text-start font-mono text-xs text-[var(--muted)]">{{ product.barcode }}</span>
        </span>
        <button
          type="button"
          class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-[var(--muted)] transition-colors hover:bg-[var(--bg)] hover:text-[var(--text)] disabled:opacity-30"
          :disabled="index === 0"
          :title="$t('products.related.moveUp')"
          :aria-label="$t('products.related.moveUp')"
          @click="move(index, -1)"
        >
          <ArrowUp class="h-4 w-4" aria-hidden="true" />
        </button>
        <button
          type="button"
          class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-[var(--muted)] transition-colors hover:bg-[var(--bg)] hover:text-[var(--text)] disabled:opacity-30"
          :disabled="index === modelValue.length - 1"
          :title="$t('products.related.moveDown')"
          :aria-label="$t('products.related.moveDown')"
          @click="move(index, 1)"
        >
          <ArrowDown class="h-4 w-4" aria-hidden="true" />
        </button>
        <button
          type="button"
          class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-[var(--muted)] transition-colors hover:bg-[var(--crimson-soft)] hover:text-[var(--crimson)]"
          :title="$t('products.related.remove')"
          :aria-label="$t('products.related.remove')"
          @click="remove(index)"
        >
          <X class="h-4 w-4" aria-hidden="true" />
        </button>
      </li>
    </ol>

    <p v-if="error" class="mt-1.5 text-xs font-semibold text-rose-500">{{ error }}</p>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowDown, ArrowUp, Search, X } from 'lucide-vue-next';
import api from '../../services/api';

const props = defineProps({
  /** Selected books in display order: [{ id, name, barcode?, author? }] */
  modelValue: { type: Array, default: () => [] },
  /** The product being edited; it can't be related to itself. */
  excludeId: { type: [Number, String], default: null },
  max: { type: Number, default: 20 },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue']);

const inputId = `related-products-${Math.random().toString(36).slice(2, 8)}`;
const containerRef = ref(null);
const query = ref('');
const results = ref([]);
const open = ref(false);
const searching = ref(false);
const searchFailed = ref(false);

let debounceTimer = null;
let requestSeq = 0;

const isFull = computed(() => props.modelValue.length >= props.max);

const search = async (term) => {
  const seq = ++requestSeq;
  searching.value = true;
  searchFailed.value = false;

  try {
    const response = await api.get('/products', {
      params: { search: term, per_page: 10, sort_by: 'name', sort_order: 'asc' },
    });
    if (seq !== requestSeq) return;

    const selectedIds = new Set(props.modelValue.map((p) => p.id));
    results.value = (response.data?.data || []).filter(
      (p) => !selectedIds.has(p.id) && String(p.id) !== String(props.excludeId)
    );
  } catch {
    if (seq === requestSeq) {
      results.value = [];
      searchFailed.value = true;
    }
  } finally {
    if (seq === requestSeq) searching.value = false;
  }
};

watch(query, (value) => {
  clearTimeout(debounceTimer);
  const term = value.trim();

  if (term === '') {
    open.value = false;
    results.value = [];
    return;
  }

  open.value = true;
  searching.value = true;
  debounceTimer = setTimeout(() => search(term), 300);
});

const addProduct = (product) => {
  if (isFull.value) return;
  emit('update:modelValue', [
    ...props.modelValue,
    { id: product.id, name: product.name, barcode: product.barcode ?? null, author: product.author ?? null },
  ]);
  query.value = '';
};

const remove = (index) => {
  emit('update:modelValue', props.modelValue.filter((_, i) => i !== index));
};

const move = (index, step) => {
  const target = index + step;
  if (target < 0 || target >= props.modelValue.length) return;
  const next = [...props.modelValue];
  [next[index], next[target]] = [next[target], next[index]];
  emit('update:modelValue', next);
};

const onDocumentClick = (event) => {
  if (containerRef.value && !containerRef.value.contains(event.target)) {
    open.value = false;
  }
};

onMounted(() => document.addEventListener('mousedown', onDocumentClick));
onBeforeUnmount(() => {
  document.removeEventListener('mousedown', onDocumentClick);
  clearTimeout(debounceTimer);
});
</script>
