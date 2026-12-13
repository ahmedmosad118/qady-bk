<script setup>
import { PhCaretDown, PhCheck, PhMagnifyingGlass } from '@phosphor-icons/vue'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { sanitizeText } from '@/utils/security'

const props = defineProps({
  modelValue: {
    type: [Number, String],
    default: '',
  },
  governorates: {
    type: Array,
    default: () => [],
  },
  placeholder: {
    type: String,
    default: 'اختر المحافظة',
  },
  invalid: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue'])

const isOpen = ref(false)
const search = ref('')
const rootRef = ref(null)

const selectedName = computed(() => {
  const found = props.governorates.find((g) => String(g.id) === String(props.modelValue))
  return found ? found.name : ''
})

const filteredGovernorates = computed(() => {
  const q = sanitizeText(search.value, 60).toLowerCase()
  if (!q) return props.governorates
  return props.governorates.filter((g) => g.name.toLowerCase().includes(q))
})

function selectGov(id) {
  emit('update:modelValue', id)
  isOpen.value = false
  search.value = ''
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
      :aria-expanded="isOpen"
      aria-haspopup="listbox"
      class="cursor-pointer flex w-full items-center justify-between rounded-xl border px-3.5 py-2.5 text-sm transition-colors focus:border-[#9E1B32] focus:outline-none"
      :class="invalid ? 'border-red-500 ring-2 ring-red-500/15' : ''"
      style="border-color: var(--rule-strong); background-color: var(--paper); color: var(--ink);"
      @click="isOpen = !isOpen"
    >
      <span :style="selectedName ? {} : { color: 'var(--muted)' }">
        {{ selectedName || placeholder }}
      </span>
      <PhCaretDown
        class="text-sm transition-transform duration-200"
        :class="isOpen ? 'rotate-180 text-[#9E1B32]' : 'opacity-60'"
        aria-hidden="true"
      />
    </button>

    <div
      v-if="isOpen"
      class="absolute start-0 end-0 top-full z-30 mt-1.5 overflow-hidden rounded-2xl border shadow-2xl"
      style="border-color: var(--rule); background-color: var(--surface); color: var(--ink);"
      role="listbox"
    >
      <div class="border-b p-2" style="border-color: var(--rule); background-color: var(--paper);">
        <div class="relative flex items-center">
          <PhMagnifyingGlass class="pointer-events-none absolute start-2.5 text-sm" style="color: var(--muted);" aria-hidden="true" />
          <input
            v-model="search"
            type="search"
            maxlength="60"
            placeholder="ابحث عن المحافظة..."
            aria-label="بحث في المحافظات"
            class="w-full rounded-lg border py-1.5 ps-8 pe-3 text-xs focus:border-[#9E1B32] focus:outline-none"
            style="border-color: var(--rule-strong); background-color: var(--surface); color: var(--ink);"
          />
        </div>
      </div>

      <div class="max-h-52 overflow-y-auto p-1.5">
        <button
          v-for="gov in filteredGovernorates"
          :key="gov.id"
          type="button"
          role="option"
          :aria-selected="String(modelValue) === String(gov.id)"
          class="cursor-pointer flex w-full items-center justify-between rounded-xl px-3 py-2 text-start text-xs font-semibold transition-colors"
          :class="String(modelValue) === String(gov.id) ? 'bg-[#9E1B32] text-white' : 'hover:bg-[#9E1B32]/10'"
          @click="selectGov(gov.id)"
        >
          <span>{{ gov.name }}</span>
          <PhCheck v-if="String(modelValue) === String(gov.id)" weight="bold" class="text-sm" aria-hidden="true" />
        </button>

        <p v-if="filteredGovernorates.length === 0" class="py-4 text-center text-xs" style="color: var(--muted);">
          لا توجد محافظة مطابقة
        </p>
      </div>
    </div>
  </div>
</template>
