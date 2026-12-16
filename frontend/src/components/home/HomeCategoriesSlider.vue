<script setup>
import { PhArrowLeft, PhBookOpenText, PhCaretLeft, PhCaretRight } from '@phosphor-icons/vue'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { useCatalogStore } from '@/stores/catalog'

const props = defineProps({
  categories: {
    type: Array,
    default: () => [],
  },
  title: {
    type: String,
    default: 'الأقسام الرئيسية',
  },
  subtitle: {
    type: String,
    default: 'تصفح حسب التخصص القانوني',
  },
  hasMore: {
    type: Boolean,
    default: false,
  },
  loadingMore: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['load-more'])

const catalog = useCatalogStore()
const sliderRef = ref(null)
const failedImages = ref(new Set())
const canScrollPrev = ref(false)
const canScrollNext = ref(true)

const markImageFailed = (id) => {
  const next = new Set(failedImages.value)
  next.add(id)
  failedImages.value = next
}

const hasImage = (cat) => Boolean(cat?.image_url) && !failedImages.value.has(cat.id)

const updateScrollState = () => {
  const el = sliderRef.value
  if (!el) return
  const maxScroll = Math.max(0, el.scrollWidth - el.clientWidth)
  const current = Math.abs(el.scrollLeft)
  canScrollPrev.value = current > 8
  canScrollNext.value = current < maxScroll - 8 || props.hasMore

  if (props.hasMore && !props.loadingMore && maxScroll > 0 && current >= maxScroll - 160) {
    emit('load-more')
  }
}

const scrollSlider = (direction) => {
  const el = sliderRef.value
  if (!el) return
  const maxScroll = Math.max(0, el.scrollWidth - el.clientWidth)
  const current = Math.abs(el.scrollLeft)

  if (direction === 'next' && props.hasMore && !props.loadingMore && current >= maxScroll - 220) {
    emit('load-more')
  }

  const step = Math.max(240, Math.floor(el.clientWidth * 0.75))
  el.scrollBy({ left: direction === 'next' ? -step : step, behavior: 'smooth' })
}

const showControls = computed(() => props.categories.length > 4 || props.hasMore)

watch(
  () => [props.categories.length, props.hasMore],
  async () => {
    await nextTick()
    updateScrollState()
  },
)

onMounted(updateScrollState)
</script>

<template>
  <section id="categories" class="mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-14">
    <div class="flex items-end justify-between gap-4">
      <div>
        <h2 class="text-xl font-black tracking-tight sm:text-2xl">{{ title }}</h2>
        <p v-if="subtitle" class="mt-1 text-xs sm:text-sm" style="color: var(--muted);">
          {{ subtitle }}
        </p>
      </div>

      <div v-if="showControls" class="hidden items-center gap-2 sm:flex">
        <button
          type="button"
          :disabled="!canScrollPrev"
          aria-label="الأقسام السابقة"
          class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full border transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32] disabled:cursor-not-allowed disabled:opacity-35"
          style="border-color: var(--rule-strong); background-color: var(--surface);"
          @click="scrollSlider('prev')"
        >
          <PhCaretRight class="text-sm" aria-hidden="true" />
        </button>
        <button
          type="button"
          :disabled="!canScrollNext"
          aria-label="الأقسام التالية"
          class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full border transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32] disabled:cursor-not-allowed disabled:opacity-35"
          style="border-color: var(--rule-strong); background-color: var(--surface);"
          @click="scrollSlider('next')"
        >
          <PhCaretLeft class="text-sm" aria-hidden="true" />
        </button>
      </div>
    </div>

    <div
      ref="sliderRef"
      class="no-scrollbar mt-6 flex snap-x snap-mandatory gap-4 overflow-x-auto scroll-smooth pb-1 sm:gap-5"
      @scroll="updateScrollState"
    >
      <article
        v-for="cat in categories"
        :key="cat.id"
        class="w-[calc((100%-1rem)/2)] min-w-[calc((100%-1rem)/2)] shrink-0 snap-start sm:w-[calc((100%-2.5rem)/3)] sm:min-w-[calc((100%-2.5rem)/3)] lg:w-[calc((100%-3.75rem)/4)] lg:min-w-[calc((100%-3.75rem)/4)]"
      >
        <RouterLink
          :to="catalog.categoryRoute(cat.id)"
          class="group block overflow-hidden rounded-2xl border shadow-[0_2px_10px_rgba(24,24,27,0.04)] transition-all duration-300 hover:-translate-y-1 hover:border-[#9E1B32]/50 hover:shadow-md focus:outline-none"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <div class="aspect-[4/3] w-full overflow-hidden bg-[#F3EFE6]">
            <img
              v-if="hasImage(cat)"
              :src="cat.image_url"
              :alt="cat.name"
              loading="lazy"
              decoding="async"
              class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
              @error="markImageFailed(cat.id)"
            />
            <div
              v-else
              class="flex h-full w-full items-center justify-center bg-gradient-to-br from-[#FAF8F4] via-[#F3EFE6] to-[#E8E2D5] p-6"
            >
              <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#9E1B32]/10 text-[#9E1B32]">
                <PhBookOpenText class="text-3xl" aria-hidden="true" />
              </span>
            </div>
          </div>

          <div class="flex items-center justify-between gap-2 px-4 py-3.5">
            <h3 class="truncate text-sm font-bold transition-colors group-hover:text-[#9E1B32] sm:text-[15px]">
              {{ cat.name }}
            </h3>
            <PhArrowLeft
              class="shrink-0 text-sm transition-transform duration-300 group-hover:-translate-x-1 group-hover:text-[#9E1B32]"
              style="color: var(--muted);"
              aria-hidden="true"
            />
          </div>
        </RouterLink>
      </article>

      <div
        v-if="loadingMore"
        aria-label="جارٍ تحميل المزيد من الأقسام"
        class="w-[calc((100%-1rem)/2)] min-w-[calc((100%-1rem)/2)] shrink-0 snap-start sm:w-[calc((100%-2.5rem)/3)] sm:min-w-[calc((100%-2.5rem)/3)] lg:w-[calc((100%-3.75rem)/4)] lg:min-w-[calc((100%-3.75rem)/4)]"
      >
        <div
          class="h-full animate-pulse overflow-hidden rounded-2xl border"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <div class="aspect-[4/3] w-full bg-[#E8E2D5]/70" />
          <div class="px-4 py-4">
            <div class="h-4 w-2/3 rounded bg-[#E8E2D5]" />
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
