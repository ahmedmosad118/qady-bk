<script setup>
import { PhCaretLeft, PhCaretRight } from '@phosphor-icons/vue'
import { computed } from 'vue'

const props = defineProps({
  currentPage: {
    type: Number,
    required: true,
  },
  lastPage: {
    type: Number,
    required: true,
  },
  total: {
    type: Number,
    default: 0,
  },
  perPage: {
    type: Number,
    default: 12,
  },
  loading: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['change'])

const fromItem = computed(() => {
  if (props.total <= 0) return 0
  return (props.currentPage - 1) * props.perPage + 1
})

const toItem = computed(() => {
  if (props.total <= 0) return 0
  return Math.min(props.total, props.currentPage * props.perPage)
})

const pageTokens = computed(() => {
  const total = Math.max(1, props.lastPage)
  const current = Math.min(Math.max(1, props.currentPage), total)
  if (total <= 7) {
    return Array.from({ length: total }, (_, idx) => idx + 1)
  }

  const tokens = [1]
  const start = Math.max(2, current - 1)
  const end = Math.min(total - 1, current + 1)

  if (start > 2) tokens.push('ellipsis-start')
  for (let p = start; p <= end; p += 1) {
    tokens.push(p)
  }
  if (end < total - 1) tokens.push('ellipsis-end')
  tokens.push(total)

  return tokens
})

function goTo(page) {
  if (props.loading) return
  if (page < 1 || page > props.lastPage || page === props.currentPage) return
  emit('change', page)
}
</script>

<template>
  <div
    v-if="lastPage > 1 || total > 0"
    class="mt-10 flex flex-col items-center justify-between gap-4 border-t pt-6 sm:flex-row"
    style="border-color: var(--rule);"
  >
    <p class="text-xs font-semibold" style="color: var(--muted);">
      <template v-if="total > 0">
        عرض <span style="color: var(--ink);">{{ fromItem }}–{{ toItem }}</span> من أصل
        <span style="color: var(--ink);">{{ total }}</span> إصدار
      </template>
    </p>

    <nav v-if="lastPage > 1" aria-label="تصفح الصفحات" class="flex flex-wrap items-center justify-center gap-1.5">
      <button
        type="button"
        :disabled="currentPage <= 1 || loading"
        aria-label="الصفحة السابقة"
        class="inline-flex h-9 items-center gap-1 rounded-xl border px-3 text-xs font-bold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32] disabled:cursor-not-allowed disabled:opacity-40 cursor-pointer"
        style="border-color: var(--rule-strong); background-color: var(--surface); color: var(--ink);"
        @click="goTo(currentPage - 1)"
      >
        <PhCaretRight class="text-sm" aria-hidden="true" />
        <span>السابق</span>
      </button>

      <template v-for="token in pageTokens" :key="String(token)">
        <span
          v-if="typeof token === 'string'"
          class="px-1.5 text-xs font-bold"
          style="color: var(--muted);"
          aria-hidden="true"
        >
          ...
        </span>
        <button
          v-else
          type="button"
          :disabled="loading"
          :aria-current="token === currentPage ? 'page' : undefined"
          class="inline-flex h-9 min-w-[36px] cursor-pointer items-center justify-center rounded-xl border px-2.5 text-xs font-bold transition-colors"
          :class="
            token === currentPage
              ? 'border-[#9E1B32] bg-[#9E1B32] text-white shadow-sm'
              : 'hover:border-[#9E1B32] hover:text-[#9E1B32]'
          "
          :style="
            token === currentPage
              ? {}
              : { borderColor: 'var(--rule-strong)', backgroundColor: 'var(--surface)', color: 'var(--ink)' }
          "
          @click="goTo(token)"
        >
          {{ token }}
        </button>
      </template>

      <button
        type="button"
        :disabled="currentPage >= lastPage || loading"
        aria-label="الصفحة التالية"
        class="inline-flex h-9 items-center gap-1 rounded-xl border px-3 text-xs font-bold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32] disabled:cursor-not-allowed disabled:opacity-40 cursor-pointer"
        style="border-color: var(--rule-strong); background-color: var(--surface); color: var(--ink);"
        @click="goTo(currentPage + 1)"
      >
        <span>التالي</span>
        <PhCaretLeft class="text-sm" aria-hidden="true" />
      </button>
    </nav>
  </div>
</template>
