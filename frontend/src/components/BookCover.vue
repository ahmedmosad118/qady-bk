<script setup>
import {
  PhBookOpenText,
  PhBuildings,
  PhColumns,
  PhGavel,
  PhHandshake,
  PhScales,
  PhScroll,
  PhShieldCheck,
} from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'

const props = defineProps({
  book: {
    type: Object,
    required: true,
  },
  sizeClass: {
    type: String,
    default: 'h-52 w-36',
  },
})

const THEME_BG = {
  crimson: 'bg-[#9E1B32]',
  navy: 'bg-[#162133]',
  forest: 'bg-[#1F3A2E]',
}

const ICON_MAP = {
  scales: PhScales,
  gavel: PhGavel,
  columns: PhColumns,
  book: PhBookOpenText,
  buildings: PhBuildings,
  scroll: PhScroll,
  shield: PhShieldCheck,
  handshake: PhHandshake,
}

const bgClass = computed(() => THEME_BG[props.book.coverTheme] || THEME_BG.crimson)
const IconComponent = computed(() => ICON_MAP[props.book.icon] || PhBookOpenText)

const imageFailed = ref(false)
watch(
  () => props.book?.cover_image,
  () => {
    imageFailed.value = false
  },
)
const showCoverImage = computed(() => Boolean(props.book?.cover_image) && !imageFailed.value)
</script>

<template>
  <img
    v-if="showCoverImage"
    :src="book.cover_image"
    :alt="book.title"
    loading="lazy"
    class="mx-auto rounded-lg object-cover shadow-md"
    :class="sizeClass"
    @error="imageFailed = true"
  />
  <div
    v-else
    class="book-cover-3d mx-auto flex flex-col justify-between rounded-lg p-2.5 text-white select-none"
    :class="[sizeClass, bgClass]"
  >
    <div v-if="book.badge" class="book-ribbon" />
    <div class="book-inner-frame flex h-full flex-col justify-between rounded p-2.5">
      <div class="flex items-center justify-between">
        <component :is="IconComponent" class="text-base text-[#C99A3E]" weight="fill" aria-hidden="true" />
        <span class="text-[11px] text-white/80">{{ book.year }}</span>
      </div>
      <div class="text-center">
        <p class="line-clamp-3 text-xs font-bold leading-snug text-white">{{ book.title }}</p>
        <p class="mt-1.5 line-clamp-1 text-[11px] text-[#C99A3E]">{{ book.author }}</p>
      </div>
      <div class="border-t border-[#C99A3E]/40 pt-1.5 text-center">
        <p class="text-[11px] text-white/85">{{ book.volumes }}</p>
      </div>
    </div>
  </div>
</template>
