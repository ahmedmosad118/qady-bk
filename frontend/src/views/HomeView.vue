<script setup>
import {
  PhArrowDown,
  PhArrowLeft,
  PhBookBookmark,
  PhBookOpenText,
  PhBuildings,
  PhCaretLeft,
  PhCaretRight,
  PhClock,
  PhColumns,
  PhCrown,
  PhGavel,
  PhListMagnifyingGlass,
  PhMagnifyingGlass,
  PhMapPin,
  PhPackage,
  PhPaperPlaneTilt,
  PhScales,
  PhSealCheck,
  PhSparkle,
} from '@phosphor-icons/vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
import BookCard from '@/components/BookCard.vue'
import BookCover from '@/components/BookCover.vue'
import FilterSelect from '@/components/FilterSelect.vue'
import { SPECIALTY_META } from '@/data/defaultBooks'
import { inquiryService } from '@/services/orderService'
import { useCartStore } from '@/stores/cart'
import { useCatalogStore } from '@/stores/catalog'
import { useSectionsStore } from '@/stores/sections'
import { useUiStore } from '@/stores/ui'
import { sanitizeText } from '@/utils/security'

const router = useRouter()

const catalog = useCatalogStore()
const cart = useCartStore()
const sectionsStore = useSectionsStore()
const ui = useUiStore()

const heroIdx = ref(0)
const selectedCategory = ref('الكل')
const searchQuery = ref('')
const selectedYear = ref('all')
const selectedPublisher = ref('all')
const sortBy = ref('featured')

const yearOptions = computed(() => [
  { value: 'all', label: 'كل السنوات' },
  ...catalog.availableYears.map((y) => ({ value: String(y), label: `سنة ${y}` })),
])

const publisherOptions = computed(() => [
  { value: 'all', label: 'كل الناشرين' },
  ...catalog.availablePublishers.map((pub) => ({ value: pub, label: pub })),
])

const sortOptions = [
  { value: 'featured', label: 'الأكثر طلباً' },
  { value: 'newest', label: 'الأحدث إصداراً' },
  { value: 'price-asc', label: 'السعر: من الأقل للأعلى' },
  { value: 'price-desc', label: 'السعر: من الأعلى للأقل' },
]

const PAGE_SIZE = 12
const visibleCount = ref(PAGE_SIZE)

watch([selectedCategory, searchQuery, selectedYear, selectedPublisher, sortBy], () => {
  visibleCount.value = PAGE_SIZE
})

const inquiry = reactive({ name: '', phone: '', msg: '' })
const inquiryStatus = ref('')
const inquiryError = ref(false)
const inquirySubmitting = ref(false)

const CATEGORY_ICON_MAP = {
  'القانون المدني': PhScales,
  'القانون الجنائي': PhGavel,
  'القانون الإداري والدستوري': PhColumns,
  'القانون التجاري والشركات': PhBuildings,
  'الموسوعات والتشريعات': PhBookOpenText,
}

const PILLAR_ICON_MAP = {
  seal: { icon: PhSealCheck, bg: 'bg-[#9E1B32]/10 text-[#9E1B32]' },
  book: { icon: PhBookBookmark, bg: 'bg-[#C99A3E]/15 text-[#C99A3E]' },
  package: { icon: PhPackage, bg: 'bg-[#1F3A2E]/10 text-[#1F3A2E]' },
  search: { icon: PhListMagnifyingGlass, bg: 'bg-[#162133]/10 text-[#162133]' },
  scales: { icon: PhScales, bg: 'bg-[#9E1B32]/10 text-[#9E1B32]' },
  sparkle: { icon: PhSparkle, bg: 'bg-[#C99A3E]/15 text-[#C99A3E]' },
}

const visibleSections = computed(() => sectionsStore.visibleHomeSections)

function getHeroBooks(sectionData) {
  const ids = Array.isArray(sectionData?.featured_book_ids) ? sectionData.featured_book_ids : []
  if (ids.length > 0) {
    const picked = ids
      .map((id) => catalog.books.find((b) => String(b.id) === String(id)))
      .filter(Boolean)
    if (picked.length > 0) return picked
  }
  return catalog.books.slice(0, 3)
}

const heroSectionData = computed(() => sectionsStore.sections.find((s) => s.type === 'hero')?.data || {})
const featuredBooks = computed(() => getHeroBooks(heroSectionData.value))
const activeHeroBook = computed(() => featuredBooks.value[heroIdx.value] || catalog.books[0] || null)

onMounted(() => {
  sectionsStore.fetchSections()
})

const MAX_VISIBLE_CATEGORIES = 8
const showAllCategories = ref(false)
const failedCategoryImages = ref(new Set())
const markCategoryImageFailed = (catId) => {
  const next = new Set(failedCategoryImages.value)
  next.add(catId)
  failedCategoryImages.value = next
}
const hasCategoryImage = (cat) => Boolean(cat?.image_url) && !failedCategoryImages.value.has(cat.id)
const specialtyCategories = computed(() => catalog.parentCategories)
const visibleCategories = computed(() =>
  showAllCategories.value
    ? specialtyCategories.value
    : specialtyCategories.value.slice(0, MAX_VISIBLE_CATEGORIES),
)
const hasMoreCategories = computed(() => specialtyCategories.value.length > MAX_VISIBLE_CATEGORIES)

const categoryGridClass = computed(() => {
  const count = visibleCategories.value.length
  if (count === 5) return 'sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5'
  if (count === 3 || count === 6) return 'sm:grid-cols-2 lg:grid-cols-3'
  return 'sm:grid-cols-2 lg:grid-cols-4'
})

const filteredBooks = computed(() => {
  const q = sanitizeText(searchQuery.value, 100).toLowerCase()
  const list = catalog.books.filter((b) => {
    if (!catalog.bookMatchesCategory(b, selectedCategory.value)) {
      return false
    }
    if (selectedYear.value !== 'all' && String(b.year) !== selectedYear.value) return false
    if (selectedPublisher.value !== 'all' && b.publisher !== selectedPublisher.value) return false
    if (!q) return true
    return (
      b.title.toLowerCase().includes(q) ||
      b.author.toLowerCase().includes(q) ||
      b.category.toLowerCase().includes(q) ||
      (b.publisher && b.publisher.toLowerCase().includes(q)) ||
      (b.isbn && b.isbn.toLowerCase().includes(q))
    )
  })

  if (sortBy.value === 'newest') return [...list].sort((a, b) => b.year - a.year)
  if (sortBy.value === 'price-asc') return [...list].sort((a, b) => a.price - b.price)
  if (sortBy.value === 'price-desc') return [...list].sort((a, b) => b.price - a.price)
  return list
})

const visibleBooks = computed(() => filteredBooks.value.slice(0, visibleCount.value))
const hasMoreBooks = computed(() => filteredBooks.value.length > visibleCount.value)

function showMoreBooks() {
  visibleCount.value += PAGE_SIZE
}

function countByCategory(cat) {
  return catalog.books.filter((b) => b.category === cat).length
}

function resetFilters() {
  selectedCategory.value = 'الكل'
  searchQuery.value = ''
  selectedYear.value = 'all'
  selectedPublisher.value = 'all'
  sortBy.value = 'featured'
}

function handleAddHeroBook() {
  if (!activeHeroBook.value) return
  cart.addItem(activeHeroBook.value.id)
  ui.showToast(`تمت إضافة "${activeHeroBook.value.title}" إلى السلة`)
}

async function submitInquiry() {
  inquiryStatus.value = ''
  inquiryError.value = false
  inquirySubmitting.value = true
  try {
    await inquiryService.submit({
      name: inquiry.name,
      phone: inquiry.phone,
      message: inquiry.msg,
    })
    inquiry.name = ''
    inquiry.phone = ''
    inquiry.msg = ''
    inquiryStatus.value = 'تم استلام استفسارك بنجاح، سيتواصل معك فريق مكتبة دار القاضي قريباً.'
    ui.showToast(inquiryStatus.value)
  } catch (err) {
    inquiryError.value = true
    inquiryStatus.value = err.message || 'تعذر إرسال الاستفسار حالياً.'
    ui.showToast(inquiryStatus.value)
  } finally {
    inquirySubmitting.value = false
  }
}
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <AppHeader />

    <main class="flex-1">
      <template v-for="section in visibleSections" :key="section.id">
        <!-- Hero -->
        <section
          v-if="section.type === 'hero'"
          id="top"
          class="editorial-grid-bg relative overflow-hidden border-b px-4 py-12 sm:px-6 md:py-20"
          style="border-color: var(--rule);"
        >
          <div class="mx-auto grid max-w-7xl items-center gap-12 lg:grid-cols-12">
            <div class="lg:col-span-7">
              <div
                v-if="section.data?.badge_text"
                class="inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-semibold"
                style="border-color: rgba(201, 154, 62, 0.5); background-color: var(--surface); color: var(--accent);"
              >
                <PhSparkle weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
                <span>{{ section.data.badge_text }}</span>
              </div>

              <h1 class="mt-5 text-4xl font-bold leading-tight sm:text-5xl md:text-6xl">
                {{ section.data?.title_prefix }}
                <span class="text-[#9E1B32]">{{ section.data?.title_highlight }}</span>
                {{ section.data?.title_suffix }}
              </h1>

              <p class="mt-5 max-w-2xl text-base leading-relaxed" style="color: var(--muted);">
                {{ section.data?.description }}
              </p>

              <div class="mt-8 flex flex-wrap items-center gap-3.5">
                <a
                  v-if="section.data?.primary_cta_text"
                  :href="section.data?.primary_cta_href || '#catalog'"
                  class="btn-press cursor-pointer inline-flex items-center gap-2.5 rounded-xl bg-[#9E1B32] px-6 py-3.5 text-base font-semibold text-white shadow-lg shadow-[#9E1B32]/20 hover:bg-[#7D1426]"
                >
                  <span>{{ section.data.primary_cta_text }}</span>
                  <PhArrowDown class="text-lg" aria-hidden="true" />
                </a>
                <a
                  v-if="section.data?.secondary_cta_text"
                  :href="section.data?.secondary_cta_href || '#categories'"
                  class="btn-press cursor-pointer inline-flex items-center gap-2.5 rounded-xl border px-6 py-3.5 text-base font-semibold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32]"
                  style="border-color: var(--rule-strong); background-color: var(--surface);"
                >
                  <PhScales class="text-lg text-[#C99A3E]" aria-hidden="true" />
                  <span>{{ section.data.secondary_cta_text }}</span>
                </a>
              </div>

              <div
                v-if="Array.isArray(section.data?.stats) && section.data.stats.length"
                class="mt-10 grid grid-cols-3 gap-4 border-t pt-6 sm:max-w-xl"
                style="border-color: var(--rule);"
              >
                <div v-for="(stat, sIdx) in section.data.stats" :key="sIdx">
                  <p class="text-2xl font-bold sm:text-3xl" :class="sIdx === 0 ? 'text-[#9E1B32]' : sIdx === 2 ? 'text-[#C99A3E]' : ''">
                    {{ stat.value }}
                  </p>
                  <p class="mt-1 text-xs" style="color: var(--muted);">{{ stat.label }}</p>
                </div>
              </div>
            </div>

            <!-- Spotlight Card -->
            <div v-if="activeHeroBook" class="lg:col-span-5">
              <div
                class="relative rounded-3xl border p-6 shadow-xl sm:p-8"
                style="border-color: var(--rule); background-color: var(--surface);"
              >
                <div class="flex items-center justify-between gap-2">
                  <span class="inline-flex items-center gap-1.5 rounded-lg bg-[#C99A3E]/15 px-3 py-1 text-xs font-bold text-[#9E1B32]">
                    <PhCrown weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
                    <span>{{ section.data?.featured_badge_text || 'إصدار مختار' }}</span>
                  </span>
                  <div class="flex items-center gap-1.5" aria-label="تبديل الكتاب المميز">
                    <button
                      v-for="(b, idx) in featuredBooks"
                      :key="b.id"
                      type="button"
                      :aria-label="`عرض ${b.title}`"
                      class="cursor-pointer h-2.5 rounded-full transition-all"
                      :class="idx === heroIdx ? 'w-7 bg-[#9E1B32]' : 'w-2.5 bg-[#C99A3E]/40 hover:bg-[#C99A3E]'"
                      @click="heroIdx = idx"
                    />
                  </div>
                </div>

                <div class="mt-6 grid items-center gap-6 sm:grid-cols-12">
                  <div class="sm:col-span-5 cursor-pointer" @click="router.push({ name: 'book-detail', params: { id: activeHeroBook.id } })">
                    <BookCover :book="activeHeroBook" size-class="h-56 w-40" />
                  </div>
                  <div class="sm:col-span-7">
                    <span class="text-xs font-bold text-[#C99A3E]">{{ activeHeroBook.category }}</span>
                    <h2 class="mt-1 text-xl font-bold leading-snug">{{ activeHeroBook.title }}</h2>
                    <p class="mt-1 text-xs" style="color: var(--muted);">{{ activeHeroBook.author }}</p>
                    <p class="mt-3 line-clamp-3 text-sm" style="color: var(--muted);">{{ activeHeroBook.description }}</p>

                    <div class="mt-5 flex items-baseline gap-2.5">
                      <span class="text-2xl font-bold text-[#9E1B32]">{{ cart.formatPrice(activeHeroBook.price) }}</span>
                      <span v-if="activeHeroBook.oldPrice" class="text-sm line-through" style="color: var(--muted);">
                        {{ cart.formatPrice(activeHeroBook.oldPrice) }}
                      </span>
                    </div>

                    <div class="mt-4 flex flex-wrap gap-2.5">
                      <button
                        type="button"
                        class="btn-press cursor-pointer flex-1 rounded-xl bg-[#9E1B32] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#7D1426]"
                        @click="handleAddHeroBook"
                      >
                        أضف للسلة
                      </button>
                      <button
                        type="button"
                        class="btn-press cursor-pointer rounded-xl border px-4 py-2.5 text-sm font-semibold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32]"
                        style="border-color: var(--rule-strong);"
                        @click="router.push({ name: 'book-detail', params: { id: activeHeroBook.id } })"
                      >
                        عرض التفاصيل
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- Trust Pillars -->
        <section
          v-else-if="section.type === 'trust_pillars'"
          class="border-b px-4 py-10 sm:px-6"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <div class="mx-auto grid max-w-7xl gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="(item, pIdx) in (section.data?.items || [])" :key="pIdx" class="flex items-start gap-3.5">
              <div
                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl"
                :class="(PILLAR_ICON_MAP[item.icon] || PILLAR_ICON_MAP.seal).bg"
              >
                <component :is="(PILLAR_ICON_MAP[item.icon] || PILLAR_ICON_MAP.seal).icon" weight="fill" class="text-2xl" aria-hidden="true" />
              </div>
              <div>
                <h2 class="text-sm font-bold">{{ item.title }}</h2>
                <p class="mt-1 text-xs leading-relaxed" style="color: var(--muted);">{{ item.description }}</p>
              </div>
            </div>
          </div>
        </section>

        <!-- Specialty Categories (Dynamic from Catalog) -->
        <div v-else-if="section.type === 'categories'">
        <section id="categories" class="px-4 py-16 sm:px-6 md:py-20">
          <div class="mx-auto max-w-7xl">
            <div class="flex flex-col justify-between gap-4 md:flex-row md:items-end">
              <div>
                <span class="text-xs font-bold" style="color: var(--accent);">{{ section.data?.eyebrow || 'تصفح حسب التخصص' }}</span>
                <h2 class="mt-2 text-3xl font-bold sm:text-4xl">{{ section.data?.title || 'الأقسام والفروع القانونية' }}</h2>
              </div>
              <p class="max-w-md text-sm" style="color: var(--muted);">
                {{ section.data?.subtitle || 'اختر التخصص القانوني للانتقال لصفحة القسم واستعراض الكتب مع فلاتر السنة والناشر.' }}
              </p>
            </div>

          <div class="mt-8 grid gap-4" :class="categoryGridClass">
            <RouterLink
              v-for="cat in visibleCategories"
              :key="cat.id"
              :to="catalog.categoryRoute(cat.id)"
              class="group relative flex aspect-[16/10] flex-col justify-between overflow-hidden rounded-2xl border text-start transition-all duration-300 hover:-translate-y-1 hover:border-[#9E1B32] hover:shadow-xl"
              style="border-color: var(--rule); background-color: var(--surface);"
            >
              <!-- Image Card (when category has image_url) -->
              <template v-if="hasCategoryImage(cat)">
                <img
                  :src="cat.image_url"
                  :alt="cat.name"
                  loading="lazy"
                  class="absolute inset-0 h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
                  @error="markCategoryImageFailed(cat.id)"
                />
                <div
                  class="absolute inset-0 bg-gradient-to-t from-[#0F172A]/90 via-[#0F172A]/35 to-black/15 transition-opacity duration-300 group-hover:from-[#0F172A]/95"
                  aria-hidden="true"
                />
                <div class="relative z-10 flex items-center justify-end p-3.5">
                  <span
                    v-if="cat.books_count > 0"
                    class="rounded-full bg-black/45 px-2.5 py-0.5 text-[11px] font-semibold text-white/95 backdrop-blur-sm ring-1 ring-white/15"
                  >
                    {{ cat.books_count }} إصدارات
                  </span>
                </div>
                <div class="relative z-10 flex items-end justify-between gap-2 p-4">
                  <div class="min-w-0">
                    <h3 class="truncate text-base font-bold text-white drop-shadow-sm">{{ cat.name }}</h3>
                    <p v-if="cat.children && cat.children.length > 0" class="mt-0.5 text-[11px] text-white/75">
                      {{ cat.children.length }} أقسام فرعية
                    </p>
                  </div>
                  <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-white/15 text-white backdrop-blur-sm transition-transform duration-300 group-hover:-translate-x-1 group-hover:bg-[#9E1B32]">
                    <PhArrowLeft class="text-sm" aria-hidden="true" />
                  </span>
                </div>
              </template>

              <!-- Icon Fallback Card (when category has no image) -->
              <template v-else>
                <div class="relative z-10 flex h-full flex-col justify-between p-4">
                  <div class="flex items-center justify-between">
                    <div
                      class="flex h-11 w-11 items-center justify-center rounded-xl text-white shadow-sm transition-transform duration-300 group-hover:scale-105"
                      :style="{ backgroundColor: SPECIALTY_META[cat.name]?.color || '#9E1B32' }"
                    >
                      <component :is="CATEGORY_ICON_MAP[cat.name] || PhBookOpenText" class="text-xl" aria-hidden="true" />
                    </div>
                    <span
                      v-if="cat.books_count > 0"
                      class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                      style="background-color: var(--sheet); color: var(--muted);"
                    >
                      {{ cat.books_count }} إصدارات
                    </span>
                  </div>
                  <div class="flex items-end justify-between gap-2">
                    <div class="min-w-0">
                      <h3 class="truncate text-base font-bold">{{ cat.name }}</h3>
                      <p class="mt-0.5 truncate text-[11px]" style="color: var(--muted);">
                        <template v-if="cat.children && cat.children.length > 0">
                          {{ cat.children.length }} أقسام فرعية
                        </template>
                        <template v-else>
                          تصفح القسم
                        </template>
                      </p>
                    </div>
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#9E1B32]/10 text-[#9E1B32] transition-transform duration-300 group-hover:-translate-x-1 group-hover:bg-[#9E1B32] group-hover:text-white">
                      <PhArrowLeft class="text-sm" aria-hidden="true" />
                    </span>
                  </div>
                </div>
              </template>
            </RouterLink>
          </div>

          <div v-if="hasMoreCategories" class="mt-8 text-center">
            <button
              type="button"
              class="btn-press cursor-pointer inline-flex items-center gap-2 rounded-xl border px-6 py-3 text-sm font-bold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32]"
              style="border-color: var(--rule-strong); background-color: var(--surface); color: var(--ink);"
              @click="showAllCategories = !showAllCategories"
            >
              <span>
                {{
                  showAllCategories
                    ? 'عرض عدد أقل'
                    : `عرض جميع الأقسام (${specialtyCategories.length})`
                }}
              </span>
            </button>
          </div>
        </div>
      </section>
        </div>

        <!-- Full Catalog (Dynamic Books) -->
        <section
          v-else-if="section.type === 'catalog'"
          id="catalog"
          class="border-t px-4 py-16 sm:px-6 md:py-24"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <div class="mx-auto max-w-7xl">
            <div class="flex flex-col justify-between gap-4 md:flex-row md:items-end">
              <div>
                <span class="text-xs font-bold" style="color: var(--accent);">{{ section.data?.eyebrow || 'الفهرس الكامل' }}</span>
                <h2 class="mt-2 text-3xl font-bold sm:text-4xl">{{ section.data?.title || 'الإصدارات والمراجع القانونية' }}</h2>
              </div>
            <p class="text-sm font-semibold" style="color: var(--muted);">عرض {{ filteredBooks.length }} إصدارات</p>
          </div>

          <!-- Search + Year + Publisher + Sort -->
          <div class="mt-8 flex flex-col gap-4 rounded-2xl border p-4 sm:p-5" style="border-color: var(--rule); background-color: var(--paper);">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
              <div class="relative flex-1">
                <PhMagnifyingGlass class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-lg" style="color: var(--muted);" aria-hidden="true" />
                <input
                  v-model="searchQuery"
                  type="search"
                  placeholder="ابحث باسم الكتاب، المؤلف، الناشر، أو ISBN..."
                  aria-label="بحث في الكتب"
                  class="w-full rounded-xl border py-2.5 ps-10 pe-4 text-sm focus:outline-none"
                  style="border-color: var(--rule-strong); background-color: var(--surface); color: var(--ink);"
                />
              </div>

              <div class="flex flex-wrap items-center gap-2">
                <FilterSelect
                  v-model="selectedYear"
                  :options="yearOptions"
                  aria-label="تصفية حسب السنة"
                />

                <FilterSelect
                  v-model="selectedPublisher"
                  :options="publisherOptions"
                  aria-label="تصفية حسب الناشر"
                />

                <FilterSelect
                  v-model="sortBy"
                  :options="sortOptions"
                  aria-label="ترتيب الكتب"
                />
              </div>
            </div>

            <div class="flex flex-wrap gap-2" role="tablist" aria-label="تصنيفات الكتب">
              <button
                v-for="cat in catalog.categories"
                :key="cat"
                type="button"
                role="tab"
                :aria-selected="selectedCategory === cat"
                class="btn-press cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold transition-colors"
                :class="selectedCategory === cat ? 'border-[#9E1B32] bg-[#9E1B32] text-white' : 'hover:border-[#9E1B32]'"
                :style="selectedCategory === cat ? {} : { borderColor: 'var(--rule-strong)', backgroundColor: 'var(--surface)', color: 'var(--ink)' }"
                @click="selectedCategory = cat"
              >
                {{ cat === 'المحفوظة' ? `المحفوظة (${catalog.wishlist.length})` : cat }}
              </button>
            </div>
          </div>

          <div
            v-if="catalog.loading && catalog.books.length === 0"
            class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4"
            aria-label="جارٍ تحميل الإصدارات"
          >
            <div
              v-for="n in 8"
              :key="n"
              class="animate-pulse rounded-2xl border p-5"
              style="border-color: var(--rule); background-color: var(--paper);"
            >
              <div class="flex items-center justify-between">
                <div class="h-5 w-24 rounded-lg" style="background-color: var(--sheet);" />
                <div class="h-6 w-6 rounded-lg" style="background-color: var(--sheet);" />
              </div>
              <div class="mx-auto my-5 h-52 w-36 rounded-lg" style="background-color: var(--sheet);" />
              <div class="h-3 w-20 rounded" style="background-color: var(--sheet);" />
              <div class="mt-2 h-4 w-full rounded" style="background-color: var(--sheet);" />
              <div class="mt-1.5 h-3 w-2/3 rounded" style="background-color: var(--sheet);" />
              <div class="mt-6 flex gap-2">
                <div class="h-9 flex-1 rounded-xl" style="background-color: var(--sheet);" />
                <div class="h-9 w-16 rounded-xl" style="background-color: var(--sheet);" />
              </div>
            </div>
          </div>

          <template v-else-if="filteredBooks.length > 0">
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
              <BookCard v-for="book in visibleBooks" :key="book.id" :book="book" />
            </div>

            <div v-if="hasMoreBooks" class="mt-10 text-center">
              <button
                type="button"
                class="btn-press cursor-pointer inline-flex items-center gap-2 rounded-xl border px-6 py-3 text-sm font-bold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32]"
                style="border-color: var(--rule-strong); background-color: var(--paper); color: var(--ink);"
                @click="showMoreBooks"
              >
                <span>عرض المزيد ({{ filteredBooks.length - visibleBooks.length }} إصدار متبقي)</span>
                <PhArrowDown class="text-base" aria-hidden="true" />
              </button>
            </div>
          </template>

          <div v-else class="mt-8 rounded-2xl border px-6 py-14 text-center" style="border-color: var(--rule); background-color: var(--paper);">
            <p class="text-lg font-bold">لا توجد إصدارات مطابقة لبحثك</p>
            <button
              type="button"
              class="btn-press cursor-pointer mt-4 rounded-xl bg-[#9E1B32] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7D1426]"
              @click="resetFilters"
            >
              عرض جميع الكتب
            </button>
          </div>
        </div>
      </section>

        <!-- About & Inquiry -->
        <section
          v-else-if="section.type === 'about_inquiry'"
          id="about"
          class="border-t px-4 py-16 sm:px-6 md:py-24"
          style="border-color: var(--rule);"
        >
          <div class="mx-auto grid max-w-7xl items-center gap-10 lg:grid-cols-12">
            <div :class="section.data?.show_inquiry_form !== false ? 'lg:col-span-6' : 'lg:col-span-12'">
              <span class="text-xs font-bold" style="color: var(--accent);">{{ section.data?.eyebrow || 'عن مكتبة دار القاضي' }}</span>
              <h2 class="mt-2 text-3xl font-bold sm:text-4xl">{{ section.data?.title || 'في قلب وسط البلد، على بُعد خطوات من دور القضاء' }}</h2>
              <p class="mt-4 text-sm leading-relaxed" style="color: var(--muted);">
                {{ section.data?.description }}
              </p>
              <div class="mt-6 grid gap-4 sm:grid-cols-2">
                <div class="rounded-2xl border p-4" style="border-color: var(--rule); background-color: var(--surface);">
                  <div class="flex items-center gap-2 font-bold">
                    <PhMapPin weight="fill" class="text-lg text-[#9E1B32]" aria-hidden="true" />
                    <span>{{ section.data?.address_title || 'المقر الرئيسي' }}</span>
                  </div>
                  <p class="mt-2 text-xs" style="color: var(--muted);">{{ section.data?.address_text || '29 شارع عبد الخالق ثروت، وسط البلد، القاهرة' }}</p>
                </div>
                <div class="rounded-2xl border p-4" style="border-color: var(--rule); background-color: var(--surface);">
                  <div class="flex items-center gap-2 font-bold">
                    <PhClock weight="fill" class="text-lg text-[#C99A3E]" aria-hidden="true" />
                    <span>{{ section.data?.hours_title || 'مواعيد العمل' }}</span>
                  </div>
                  <p class="mt-2 text-xs" style="color: var(--muted);">{{ section.data?.hours_text || 'السبت – الخميس: 9:30 صباحاً حتى 9:30 مساءً' }}</p>
                </div>
              </div>
            </div>

            <div v-if="section.data?.show_inquiry_form !== false" class="lg:col-span-6">
              <div class="rounded-3xl border p-6 shadow-sm sm:p-8" style="border-color: var(--rule); background-color: var(--surface);">
                <h3 class="text-xl font-bold">{{ section.data?.form_title || 'استفسر عن كتاب أو اطلب قائمة الإصدارات' }}</h3>
                <div
                  v-if="inquiryStatus"
                  role="alert"
                  class="mt-4 rounded-xl border px-4 py-3 text-xs font-semibold"
                  :class="inquiryError ? 'border-red-300 bg-red-50 text-red-800' : 'border-emerald-300 bg-emerald-50 text-emerald-800'"
                >
                  {{ inquiryStatus }}
                </div>
                <form class="mt-6 space-y-4" @submit.prevent="submitInquiry">
                  <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                      <label for="inq-name" class="mb-1.5 block text-xs font-bold">الاسم / اسم المكتب</label>
                      <input id="inq-name" v-model="inquiry.name" type="text" required minlength="2" maxlength="100" autocomplete="name" class="w-full rounded-xl border px-3.5 py-2.5 text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
                    </div>
                    <div>
                      <label for="inq-phone" class="mb-1.5 block text-xs font-bold">رقم الهاتف / واتساب</label>
                      <input id="inq-phone" v-model="inquiry.phone" type="tel" dir="ltr" required maxlength="24" autocomplete="tel" class="w-full rounded-xl border px-3.5 py-2.5 text-end text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
                    </div>
                  </div>
                  <div>
                    <label for="inq-msg" class="mb-1.5 block text-xs font-bold">الكتاب أو التخصص المطلوب</label>
                    <textarea id="inq-msg" v-model="inquiry.msg" rows="3" required minlength="10" maxlength="1000" class="w-full rounded-xl border px-3.5 py-2.5 text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
                  </div>
                  <button type="submit" :disabled="inquirySubmitting" class="btn-press cursor-pointer flex w-full items-center justify-center gap-2 rounded-xl bg-[#162133] py-3 text-sm font-bold text-white hover:bg-[#1E2E47] disabled:opacity-60">
                    <PhPaperPlaneTilt weight="fill" aria-hidden="true" />
                    <span>{{ inquirySubmitting ? 'جارٍ الإرسال...' : 'إرسال الاستفسار' }}</span>
                  </button>
                </form>
              </div>
            </div>
          </div>
        </section>

        <!-- Custom CTA Banner -->
        <section
          v-else-if="section.type === 'custom_cta'"
          class="border-t px-4 py-14 sm:px-6 md:py-20"
          style="border-color: var(--rule); background-color: var(--sheet);"
        >
          <div class="mx-auto max-w-5xl rounded-3xl border p-8 sm:p-12 text-center shadow-sm" style="border-color: var(--rule); background-color: var(--surface);">
            <span v-if="section.data?.eyebrow" class="text-xs font-bold" style="color: var(--accent);">{{ section.data.eyebrow }}</span>
            <h2 class="mt-2 text-2xl font-bold sm:text-4xl">{{ section.data?.title }}</h2>
            <p v-if="section.data?.description" class="mx-auto mt-3 max-w-2xl text-sm leading-relaxed" style="color: var(--muted);">
              {{ section.data.description }}
            </p>
            <div v-if="section.data?.button_text" class="mt-6">
              <a
                :href="section.data?.button_href || '#catalog'"
                class="btn-press cursor-pointer inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-6 py-3 text-sm font-bold text-white hover:bg-[#7D1426]"
              >
                <span>{{ section.data.button_text }}</span>
                <PhArrowLeft aria-hidden="true" />
              </a>
            </div>
          </div>
        </section>

        <!-- Custom Cards Grid -->
        <section
          v-else-if="section.type === 'custom_cards'"
          class="border-t px-4 py-14 sm:px-6 md:py-20"
          style="border-color: var(--rule);"
        >
          <div class="mx-auto max-w-7xl">
            <div class="text-center max-w-2xl mx-auto">
              <span v-if="section.data?.eyebrow" class="text-xs font-bold" style="color: var(--accent);">{{ section.data.eyebrow }}</span>
              <h2 class="mt-2 text-2xl font-bold sm:text-4xl">{{ section.data?.title }}</h2>
              <p v-if="section.data?.subtitle" class="mt-2 text-sm" style="color: var(--muted);">{{ section.data.subtitle }}</p>
            </div>
            <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
              <div
                v-for="(card, cIdx) in (section.data?.items || [])"
                :key="cIdx"
                class="rounded-2xl border p-6"
                style="border-color: var(--rule); background-color: var(--surface);"
              >
                <div
                  class="flex h-11 w-11 items-center justify-center rounded-xl"
                  :class="(PILLAR_ICON_MAP[card.icon] || PILLAR_ICON_MAP.sparkle).bg"
                >
                  <component :is="(PILLAR_ICON_MAP[card.icon] || PILLAR_ICON_MAP.sparkle).icon" weight="fill" class="text-2xl" aria-hidden="true" />
                </div>
                <h3 class="mt-4 text-base font-bold">{{ card.title }}</h3>
                <p class="mt-1.5 text-xs leading-relaxed" style="color: var(--muted);">{{ card.description }}</p>
              </div>
            </div>
          </div>
        </section>
      </template>
    </main>

    <AppFooter />
  </div>
</template>
