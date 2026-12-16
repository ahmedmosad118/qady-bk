<script setup>
import { PhCaretLeft, PhCaretRight } from '@phosphor-icons/vue'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import HomeBookCard from './HomeBookCard.vue'

const props = defineProps({
  section: {
    type: Object,
    required: true,
  },
})

const activeCategoryId = ref('all')
const sliderRef = ref(null)
const scrollProgress = ref(0)
const canScrollPrev = ref(false)
const canScrollNext = ref(false)

const categories = computed(() => (Array.isArray(props.section.categories) ? props.section.categories : []))
const showTabs = computed(() => Boolean(props.section.enable_category_filter) && categories.value.length > 0)

const filteredProducts = computed(() => {
  const list = Array.isArray(props.section.products) ? props.section.products : []
  if (activeCategoryId.value === 'all') {
    return list
  }
  const targetId = Number(activeCategoryId.value)
  return list.filter(
    (book) => Number(book.category_id) === targetId || Number(book.parent_category_id) === targetId,
  )
})

const updateScrollState = () => {
  const el = sliderRef.value
  if (!el) return
  const maxScroll = Math.max(0, el.scrollWidth - el.clientWidth)
  const current = Math.abs(el.scrollLeft)
  scrollProgress.value = maxScroll > 0 ? Math.min(1, current / maxScroll) : 1
  canScrollPrev.value = current > 8
  canScrollNext.value = maxScroll > 8 && current < maxScroll - 8
}

const progressWidth = computed(() => {
  if (filteredProducts.value.length <= 1) return 100
  return Math.round(28 + scrollProgress.value * 72)
})

const scrollSlider = (direction) => {
  const el = sliderRef.value
  if (!el) return
  const step = Math.max(260, Math.floor(el.clientWidth * 0.8))
  el.scrollBy({ left: direction === 'next' ? -step : step, behavior: 'smooth' })
}

watch(activeCategoryId, async () => {
  await nextTick()
  if (sliderRef.value) {
    sliderRef.value.scrollTo({ left: 0, behavior: 'smooth' })
  }
  updateScrollState()
})

watch(
  () => filteredProducts.value.length,
  async () => {
    await nextTick()
    updateScrollState()
  },
)

onMounted(updateScrollState)
</script>

<template>
  <section class="mx-auto my-10 max-w-7xl px-4 sm:my-14 sm:px-6">
    <!-- Centered Heading + Delicate Gold Ornamental Divider + Filter Pills -->
    <div class="mb-7 text-center sm:mb-9">
      <h2 class="text-2xl font-black tracking-tight sm:text-3xl">
        {{ section.title }}
      </h2>

      <!-- Gold ornamental divider -->
      <div class="mx-auto mt-2.5 flex items-center justify-center gap-2" aria-hidden="true">
        <span class="h-px w-10 bg-[#C99A3E]/55" />
        <span class="h-1.5 w-1.5 rotate-45 bg-[#C99A3E]" />
        <span class="h-px w-10 bg-[#C99A3E]/55" />
      </div>

      <p v-if="section.subtitle" class="mx-auto mt-2 max-w-2xl text-xs sm:text-sm" style="color: var(--muted);">
        {{ section.subtitle }}
      </p>

      <div
        v-if="showTabs"
        role="tablist"
        :aria-label="`${section.title} - تصنيف الأقسام`"
        class="no-scrollbar mt-4 flex snap-x snap-mandatory items-center justify-start gap-2 overflow-x-auto px-1 pb-1 sm:justify-center"
      >
        <button
          type="button"
          role="tab"
          :aria-selected="activeCategoryId === 'all'"
          class="shrink-0 snap-start cursor-pointer whitespace-nowrap rounded-full border px-4 py-1.5 text-xs font-bold transition-all sm:px-5"
          :class="activeCategoryId === 'all'
            ? 'border-[#9E1B32] bg-[#9E1B32] text-white shadow-sm'
            : 'hover:border-[#9E1B32]/50'"
          :style="activeCategoryId === 'all' ? {} : { borderColor: 'var(--rule-strong)', backgroundColor: 'var(--surface)', color: 'var(--ink)' }"
          @click="activeCategoryId = 'all'"
        >
          الكل
        </button>
        <button
          v-for="cat in categories"
          :key="cat.id"
          type="button"
          role="tab"
          :aria-selected="activeCategoryId === cat.id"
          class="shrink-0 snap-start cursor-pointer whitespace-nowrap rounded-full border px-4 py-1.5 text-xs font-bold transition-all sm:px-5"
          :class="activeCategoryId === cat.id
            ? 'border-[#9E1B32] bg-[#9E1B32] text-white shadow-sm'
            : 'hover:border-[#9E1B32]/50'"
          :style="activeCategoryId === cat.id ? {} : { borderColor: 'var(--rule-strong)', backgroundColor: 'var(--surface)', color: 'var(--ink)' }"
          @click="activeCategoryId = cat.id"
        >
          {{ cat.name }}
        </button>
      </div>
    </div>

    <!-- Horizontal Product Slider -->
    <div v-if="filteredProducts.length > 0">
      <div
        ref="sliderRef"
        class="no-scrollbar flex snap-x snap-mandatory gap-4 overflow-x-auto scroll-smooth pb-2 sm:gap-5"
        @scroll="updateScrollState"
      >
        <div
          v-for="book in filteredProducts"
          :key="book.id"
          class="w-[calc((100%-1rem)/2)] min-w-[calc((100%-1rem)/2)] shrink-0 snap-start sm:w-[calc((100%-1.25rem)/2)] sm:min-w-[calc((100%-1.25rem)/2)] lg:w-[calc((100%-3.75rem)/4)] lg:min-w-[calc((100%-3.75rem)/4)]"
        >
          <HomeBookCard :book="book" class="h-full" />
        </div>
      </div>

      <!-- Centered Gold Progress Track & Arrows -->
      <div class="mt-6 flex items-center justify-center gap-3">
        <button
          type="button"
          :disabled="!canScrollPrev"
          aria-label="الكتب السابقة"
          class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full border transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32] disabled:cursor-not-allowed disabled:opacity-35"
          style="border-color: var(--rule-strong); background-color: var(--surface);"
          @click="scrollSlider('prev')"
        >
          <PhCaretRight class="text-sm" aria-hidden="true" />
        </button>

        <div class="relative h-1 w-40 overflow-hidden rounded-full sm:w-56" style="background-color: var(--rule);">
          <span
            class="absolute start-0 top-0 block h-full rounded-full bg-[#C99A3E] transition-[width] duration-200 ease-out"
            :style="{ width: `${progressWidth}%` }"
          />
        </div>

        <button
          type="button"
          :disabled="!canScrollNext"
          aria-label="الكتب التالية"
          class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full border transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32] disabled:cursor-not-allowed disabled:opacity-35"
          style="border-color: var(--rule-strong); background-color: var(--surface);"
          @click="scrollSlider('next')"
        >
          <PhCaretLeft class="text-sm" aria-hidden="true" />
        </button>
      </div>
    </div>

    <div
      v-else
      class="rounded-2xl border px-6 py-10 text-center text-sm"
      style="border-color: var(--rule); background-color: var(--surface); color: var(--muted);"
    >
      لا توجد كتب متاحة في هذا القسم حالياً.
    </div>
  </section>
</template>
