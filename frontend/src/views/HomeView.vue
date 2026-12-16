<script setup>
import { computed, onMounted } from 'vue'
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
import HomeCategoriesSlider from '@/components/home/HomeCategoriesSlider.vue'
import HomeProductCollectionSection from '@/components/home/HomeProductCollectionSection.vue'
import HomePromoBannerSection from '@/components/home/HomePromoBannerSection.vue'
import { useCatalogStore } from '@/stores/catalog'
import { useSectionsStore } from '@/stores/sections'

const catalog = useCatalogStore()
const sectionsStore = useSectionsStore()

const FALLBACK_HERO_BANNER = {
  id: 'default-hero-banner',
  section_type: 'promo_banner',
  title: 'المرجع الشامل والجامع للقضاة والمحامين ورجال القانون',
  headline: 'موسوعات القانون المصري ٢٠٢٦',
  cta_label: 'تسوق الآن',
  media_type: 'image',
  banner_image_url: null,
  banner_video_url: null,
  resolved_link: '/category',
}

onMounted(() => {
  sectionsStore.fetchSections()
  sectionsStore.fetchHomeSections()
})

const isReady = computed(() => sectionsStore.homeSectionsLoaded)
const modularSections = computed(() => sectionsStore.homeSections || [])

const firstModularBanner = computed(
  () => modularSections.value.find((s) => s.section_type === 'promo_banner') || null,
)

const heroBannerSection = computed(() => firstModularBanner.value || FALLBACK_HERO_BANNER)

const remainingModularSections = computed(() =>
  modularSections.value.filter((s) => !firstModularBanner.value || s.id !== firstModularBanner.value.id),
)

const hasProductCollections = computed(() =>
  modularSections.value.some((s) => s.section_type === 'product_collection'),
)

const fallbackCollectionSection = computed(() => ({
  id: 'default-most-demanded',
  section_type: 'product_collection',
  title: 'الأكثر طلباً',
  subtitle: '',
  enable_category_filter: false,
  categories: [],
  products: catalog.books.slice(0, 8),
}))
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <AppHeader />

    <main class="flex-1">
      <!-- Clean Skeleton Matching Approved Layout While Fetching -->
      <template v-if="!isReady">
        <div class="min-h-[340px] w-full animate-pulse bg-[#162133]/85 sm:min-h-[420px] lg:min-h-[470px]" />

        <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-14">
          <div class="h-6 w-40 animate-pulse rounded bg-[#E8E2D5]" />
          <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 lg:gap-5">
            <div
              v-for="n in 4"
              :key="`cat-skel-${n}`"
              class="aspect-[4/3] animate-pulse rounded-2xl border bg-white/70"
              style="border-color: var(--rule);"
            />
          </div>
        </div>

        <div class="mx-auto max-w-7xl px-4 pb-14 sm:px-6">
          <div class="mx-auto h-7 w-36 animate-pulse rounded bg-[#E8E2D5]" />
          <div class="mt-8 grid grid-cols-2 gap-4 lg:grid-cols-4 lg:gap-5">
            <div
              v-for="n in 4"
              :key="`book-skel-${n}`"
              class="h-80 animate-pulse rounded-2xl border bg-white/70"
              style="border-color: var(--rule);"
            />
          </div>
        </div>
      </template>

      <!-- Approved Modular Homepage Layout -->
      <template v-else>
        <HomePromoBannerSection :section="heroBannerSection" is-hero />

        <HomeCategoriesSlider
          v-if="catalog.parentCategories.length > 0"
          :categories="catalog.parentCategories"
        />

        <template v-for="section in remainingModularSections" :key="section.id">
          <HomePromoBannerSection
            v-if="section.section_type === 'promo_banner'"
            :section="section"
          />
          <HomeProductCollectionSection
            v-else
            :section="section"
          />
        </template>

        <HomeProductCollectionSection
          v-if="!hasProductCollections && catalog.books.length > 0"
          :section="fallbackCollectionSection"
        />
      </template>
    </main>

    <AppFooter />
  </div>
</template>
