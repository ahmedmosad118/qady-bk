<script setup>
import { PhCheckCircle } from '@phosphor-icons/vue'
import { useUiStore } from '@/stores/ui'

const ui = useUiStore()
</script>

<template>
  <Transition
    enter-active-class="transition duration-200 ease-out"
    enter-from-class="translate-y-4 opacity-0"
    enter-to-class="translate-y-0 opacity-100"
    leave-active-class="transition duration-150 ease-in"
    leave-from-class="translate-y-0 opacity-100"
    leave-to-class="translate-y-4 opacity-0"
  >
    <div
      v-if="ui.toastVisible"
      role="status"
      aria-live="polite"
      class="fixed bottom-6 start-1/2 z-50 flex -translate-x-1/2 items-center gap-2.5 rounded-2xl bg-[#162133] px-5 py-3 text-sm font-semibold text-white shadow-2xl ring-1 ring-[#C99A3E]/40"
    >
      <PhCheckCircle weight="fill" class="text-lg text-[#C99A3E]" aria-hidden="true" />
      <span>{{ ui.toastMessage }}</span>
    </div>
  </Transition>
</template>
