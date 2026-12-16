<script setup>
import { PhCaretDown, PhCheck, PhMagnifyingGlass } from '@phosphor-icons/vue'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
  modelValue: {
    type: [String, Number],
    required: true,
  },
  options: {
    type: Array,
    default: () => [],
  },
  ariaLabel: {
    type: String,
    default: '',
  },
  surface: {
    type: String,
    default: 'var(--surface)',
  },
  searchable: {
    type: Boolean,
    default: false,
  },
  searchPlaceholder: {
    type: String,
    default: 'بحث...',
  },
})

const emit = defineEmits(['update:modelValue'])

const isOpen = ref(false)
const rootRef = ref(null)
const filterQuery = ref('')

const selectedLabel = computed(() => {
  const match = props.options.find((opt) => String(opt.value) === String(props.modelValue))
  return match ? match.label : (props.options[0]?.label || '')
})

const showSearch = computed(() => props.searchable && props.options.length > 8)

const filteredOptions = computed(() => {
  const q = filterQuery.value.trim().toLowerCase()
  if (!showSearch.value || !q) return props.options
  return props.options.filter((opt) => String(opt.label || '').toLowerCase().includes(q))
})

watch(isOpen, (open) => {
  if (!open) {
    filterQuery.value = ''
  }
})

function selectOption(value) {
  emit('update:modelValue', value)
  isOpen.value = false
}

function handleClickOutside(e) {
  if (rootRef.value && !rootRef.value.contains(e.target)) {
    isOpen.value = false
  }
}

function handleEscape(e) {
  if (e.key === 'Escape') {
    isOpen.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
  document.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  document.removeEventListener('click', handleClickOutside)
  document.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <div ref="rootRef" class="relative">
    <button
      type="button"
      :aria-label="ariaLabel"
      :aria-expanded="isOpen"
      aria-haspopup="listbox"
      class="cursor-pointer flex min-w-[132px] max-w-[220px] items-center justify-between gap-2.5 rounded-xl border px-3.5 py-2.5 text-sm font-medium transition-colors focus:outline-none"
      :class="isOpen ? 'border-[#9E1B32] ring-2 ring-[#9E1B32]/15' : 'hover:border-[#9E1B32]'"
      :style="{
        borderColor: isOpen ? '#9E1B32' : 'var(--rule-strong)',
        backgroundColor: surface,
        color: 'var(--ink)',
      }"
      @click="isOpen = !isOpen"
    >
      <span class="truncate">{{ selectedLabel }}</span>
      <PhCaretDown
        class="shrink-0 text-sm transition-transform duration-200"
        :class="isOpen ? 'rotate-180 text-[#9E1B32]' : 'opacity-65'"
        aria-hidden="true"
      />
    </button>

    <div
      v-if="isOpen"
      role="listbox"
      :aria-label="ariaLabel"
      class="absolute start-0 top-full z-30 mt-1.5 min-w-full w-max max-w-[280px] overflow-hidden rounded-2xl border p-1.5 shadow-2xl"
      style="border-color: var(--rule); background-color: var(--surface); color: var(--ink);"
    >
      <div v-if="showSearch" class="mb-1.5 border-b px-1 pb-1.5" style="border-color: var(--rule);">
        <div class="relative">
          <PhMagnifyingGlass
            class="pointer-events-none absolute start-2.5 top-1/2 -translate-y-1/2 text-xs"
            style="color: var(--muted);"
            aria-hidden="true"
          />
          <input
            v-model="filterQuery"
            type="search"
            :placeholder="searchPlaceholder"
            class="h-8 w-full rounded-lg border ps-7 pe-2.5 text-xs focus:border-[#9E1B32] focus:outline-none"
            style="border-color: var(--rule-strong); background-color: var(--paper); color: var(--ink);"
            @click.stop
          />
        </div>
      </div>

      <div class="max-h-60 overflow-y-auto space-y-0.5">
        <button
          v-for="opt in filteredOptions"
          :key="String(opt.value)"
          type="button"
          role="option"
          :aria-selected="String(modelValue) === String(opt.value)"
          class="cursor-pointer flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2 text-start text-xs font-semibold transition-colors whitespace-nowrap"
          :class="
            String(modelValue) === String(opt.value)
              ? 'bg-[#9E1B32]/10 text-[#9E1B32]'
              : 'hover:bg-black/5'
          "
          @click="selectOption(opt.value)"
        >
          <span class="truncate">{{ opt.label }}</span>
          <PhCheck
            v-if="String(modelValue) === String(opt.value)"
            weight="bold"
            class="shrink-0 text-xs text-[#9E1B32]"
            aria-hidden="true"
          />
        </button>

        <p v-if="filteredOptions.length === 0" class="px-3 py-3 text-center text-xs" style="color: var(--muted);">
          لا توجد نتائج مطابقة
        </p>
      </div>
    </div>
  </div>
</template>
