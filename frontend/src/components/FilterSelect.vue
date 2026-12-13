<script setup>
import { PhCaretDown, PhCheck } from '@phosphor-icons/vue'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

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
})

const emit = defineEmits(['update:modelValue'])

const isOpen = ref(false)
const rootRef = ref(null)

const selectedLabel = computed(() => {
  const match = props.options.find((opt) => String(opt.value) === String(props.modelValue))
  return match ? match.label : ''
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
      class="cursor-pointer flex min-w-[132px] items-center justify-between gap-2.5 rounded-xl border px-3.5 py-2.5 text-sm font-medium transition-colors focus:outline-none"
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
      class="absolute start-0 top-full z-30 mt-1.5 min-w-full w-max max-w-[260px] overflow-hidden rounded-2xl border p-1.5 shadow-2xl"
      style="border-color: var(--rule); background-color: var(--surface); color: var(--ink);"
    >
      <div class="max-h-60 overflow-y-auto space-y-0.5">
        <button
          v-for="opt in options"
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
      </div>
    </div>
  </div>
</template>
