<script setup>
import {
  PhArrowDown,
  PhArrowLeft,
  PhBookBookmark,
  PhBookOpenText,
  PhBuildings,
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
import { computed, reactive, ref, watch } from 'vue'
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
import { useUiStore } from '@/stores/ui'

const router = useRouter()
import { sanitizeText } from '@/utils/security'

const catalog = useCatalogStore()
const cart = useCartStore()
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

const featuredBooks = computed(() => catalog.books.slice(0, 3))
const activeHeroBook = computed(() => featuredBooks.value[heroIdx.value] || catalog.books[0] || null)

const MAX_VISIBLE_CATEGORIES = 8
const showAllCategories = ref(false)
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

    <!-- Hero -->
    <section
      id="top"
      class="editorial-grid-bg relative overflow-hidden border-b px-4 py-12 sm:px-6 md:py-20"
      style="border-color: var(--rule);"
    >
      <div class="mx-auto grid max-w-7xl items-center gap-12 lg:grid-cols-12">
        <div class="lg:col-span-7">
          <div
            class="inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-semibold"
            style="border-color: rgba(201, 154, 62, 0.5); background-color: var(--surface); color: var(--accent);"
          >
            <PhSparkle weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
            <span>إصدارات قانونية محققة · تحديثات ٢٠٢٥ – ٢٠٢٦</span>
          </div>

          <h1 class="mt-5 text-4xl font-bold leading-tight sm:text-5xl md:text-6xl">
            مرجعك الأول للموسوعات
            <span class="text-[#9E1B32]">والإصدارات القانونية</span>
            في مصر والعالم العربي
          </h1>

          <p class="mt-5 max-w-2xl text-base leading-relaxed" style="color: var(--muted);">
            نضع بين يدي السادة القضاة والمحامين والباحثين القانونيين أمهات الكتب الفقهية، شروح القوانين المصرية والعربية، وصيغ المذكرات والدعاوى في طبعات محققة وتجليد فاخر يليق بمكتبتك القانونية.
          </p>

          <div class="mt-8 flex flex-wrap items-center gap-3.5">
            <a
              href="#catalog"
              class="btn-press cursor-pointer inline-flex items-center gap-2.5 rounded-xl bg-[#9E1B32] px-6 py-3.5 text-base font-semibold text-white shadow-lg shadow-[#9E1B32]/20 hover:bg-[#7D1426]"
            >
              <span>تصفح الفهرس الكامل</span>
              <PhArrowDown class="text-lg" aria-hidden="true" />
            </a>
            <a
              href="#categories"
              class="btn-press cursor-pointer inline-flex items-center gap-2.5 rounded-xl border px-6 py-3.5 text-base font-semibold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32]"
              style="border-color: var(--rule-strong); background-color: var(--surface);"
            >
              <PhScales class="text-lg text-[#C99A3E]" aria-hidden="true" />
              <span>تصفح الأقسام القانونية</span>
            </a>
          </div>

          <div class="mt-10 grid grid-cols-3 gap-4 border-t pt-6 sm:max-w-xl" style="border-color: var(--rule);">
            <div>
              <p class="text-2xl font-bold text-[#9E1B32] sm:text-3xl">+30</p>
              <p class="mt-1 text-xs" style="color: var(--muted);">عاماً من النشر القانوني</p>
            </div>
            <div>
              <p class="text-2xl font-bold sm:text-3xl">100%</p>
              <p class="mt-1 text-xs" style="color: var(--muted);">طبعات محققة ومعتمدة</p>
            </div>
            <div>
              <p class="text-2xl font-bold text-[#C99A3E] sm:text-3xl">27</p>
              <p class="mt-1 text-xs" style="color: var(--muted);">محافظة شحن سريع ومؤمّن</p>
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
                <span>إصدار مختار</span>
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
    <section class="border-b px-4 py-10 sm:px-6" style="border-color: var(--rule); background-color: var(--surface);">
      <div class="mx-auto grid max-w-7xl gap-6 sm:grid-cols-2 lg:grid-cols-4">
        <div class="flex items-start gap-3.5">
          <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#9E1B32]/10 text-[#9E1B32]">
            <PhSealCheck weight="fill" class="text-2xl" aria-hidden="true" />
          </div>
          <div>
            <h2 class="text-sm font-bold">تحقيق ومراجعة قضائية</h2>
            <p class="mt-1 text-xs leading-relaxed" style="color: var(--muted);">نصوص مدققة ومزودة بأحدث مبادئ محكمة النقض والإدارية العليا.</p>
          </div>
        </div>
        <div class="flex items-start gap-3.5">
          <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#C99A3E]/15 text-[#C99A3E]">
            <PhBookBookmark weight="fill" class="text-2xl" aria-hidden="true" />
          </div>
          <div>
            <h2 class="text-sm font-bold">تجليد فاخر بغلاف مقوى</h2>
            <p class="mt-1 text-xs leading-relaxed" style="color: var(--muted);">طباعة واضحة على ورق كريمي مريح للعين وتذهيب حراري للغلاف.</p>
          </div>
        </div>
        <div class="flex items-start gap-3.5">
          <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#162133]/10 text-[#162133]">
            <PhListMagnifyingGlass weight="fill" class="text-2xl" aria-hidden="true" />
          </div>
          <div>
            <h2 class="text-sm font-bold">معاينة الفصول قبل الطلب</h2>
            <p class="mt-1 text-xs leading-relaxed" style="color: var(--muted);">اطّلع على الفهرس التفصيلي وعدد الصفحات والمجلدات لكل مرجع.</p>
          </div>
        </div>
        <div class="flex items-start gap-3.5">
          <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#1F3A2E]/10 text-[#1F3A2E]">
            <PhPackage weight="fill" class="text-2xl" aria-hidden="true" />
          </div>
          <div>
            <h2 class="text-sm font-bold">توصيل لمصر والدول العربية</h2>
            <p class="mt-1 text-xs leading-relaxed" style="color: var(--muted);">تغليف محكم يحمي المجلدات مع خيارات الدفع عند الاستلام أو أونلاين.</p>
          </div>
        </div>
      </div>
    </section>

    <main class="flex-1">
      <!-- Specialty Categories (Link to /category?cat=...) -->
      <section id="categories" class="px-4 py-16 sm:px-6 md:py-20">
        <div class="mx-auto max-w-7xl">
          <div class="flex flex-col justify-between gap-4 md:flex-row md:items-end">
            <div>
              <span class="text-xs font-bold" style="color: var(--accent);">تصفح حسب التخصص</span>
              <h2 class="mt-2 text-3xl font-bold sm:text-4xl">الأقسام والفروع القانونية</h2>
            </div>
            <p class="max-w-md text-sm" style="color: var(--muted);">
              اختر التخصص القانوني للانتقال لصفحة القسم واستعراض الكتب مع فلاتر السنة والناشر.
            </p>
          </div>

          <div class="mt-8 grid gap-4" :class="categoryGridClass">
            <RouterLink
              v-for="cat in visibleCategories"
              :key="cat.id"
              :to="catalog.categoryRoute(cat.id)"
              class="flex flex-col justify-between rounded-2xl border p-5 text-start transition-all hover:-translate-y-1 hover:border-[#9E1B32] hover:shadow-lg"
              style="border-color: var(--rule); background-color: var(--surface);"
            >
              <div>
                <div class="flex items-center justify-between">
                  <div
                    class="flex h-11 w-11 items-center justify-center rounded-xl text-white"
                    :style="{ backgroundColor: SPECIALTY_META[cat.name]?.color || '#9E1B32' }"
                  >
                    <component :is="CATEGORY_ICON_MAP[cat.name] || PhBookOpenText" class="text-xl" aria-hidden="true" />
                  </div>
                  <span
                    class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                    style="background-color: var(--sheet); color: var(--muted);"
                  >
                    {{ cat.books_count }} إصدارات
                  </span>
                </div>
                <h3 class="mt-4 text-base font-bold">{{ cat.name }}</h3>
                <p class="mt-1.5 text-xs leading-relaxed" style="color: var(--muted);">
                  <template v-if="cat.children && cat.children.length > 0">
                    يضم {{ cat.children.length }} أقسام فرعية متخصصة
                  </template>
                  <template v-else>
                    {{ SPECIALTY_META[cat.name]?.desc || 'استعرض الكتب والمراجع المتاحة في هذا القسم.' }}
                  </template>
                </p>
              </div>
              <span class="mt-4 inline-flex items-center gap-1 text-xs font-semibold text-[#9E1B32]">
                <span>تصفح القسم</span>
                <PhArrowLeft aria-hidden="true" />
              </span>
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

      <!-- Full Catalog -->
      <section
        id="catalog"
        class="border-t px-4 py-16 sm:px-6 md:py-24"
        style="border-color: var(--rule); background-color: var(--surface);"
      >
        <div class="mx-auto max-w-7xl">
          <div class="flex flex-col justify-between gap-4 md:flex-row md:items-end">
            <div>
              <span class="text-xs font-bold" style="color: var(--accent);">الفهرس الكامل</span>
              <h2 class="mt-2 text-3xl font-bold sm:text-4xl">الإصدارات والمراجع القانونية</h2>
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
      <section id="about" class="border-t px-4 py-16 sm:px-6 md:py-24" style="border-color: var(--rule);">
        <div class="mx-auto grid max-w-7xl items-center gap-10 lg:grid-cols-12">
          <div class="lg:col-span-6">
            <span class="text-xs font-bold" style="color: var(--accent);">عن مكتبة دار القاضي</span>
            <h2 class="mt-2 text-3xl font-bold sm:text-4xl">في قلب وسط البلد، على بُعد خطوات من دور القضاء</h2>
            <p class="mt-4 text-sm leading-relaxed" style="color: var(--muted);">
              منذ تأسيسها في شارع عبد الخالق ثروت بوسط القاهرة، تحرص مكتبة دار القاضي على تقديم أمهات المراجع القانونية وموسوعات كبار فقهاء القانون المصري والعربي، مع متابعة مستمرة لأحدث التشريعات وأحكام محكمة النقض ومجلس الدولة.
            </p>
            <div class="mt-6 grid gap-4 sm:grid-cols-2">
              <div class="rounded-2xl border p-4" style="border-color: var(--rule); background-color: var(--surface);">
                <div class="flex items-center gap-2 font-bold">
                  <PhMapPin weight="fill" class="text-lg text-[#9E1B32]" aria-hidden="true" />
                  <span>المقر الرئيسي</span>
                </div>
                <p class="mt-2 text-xs" style="color: var(--muted);">29 شارع عبد الخالق ثروت، وسط البلد، القاهرة</p>
              </div>
              <div class="rounded-2xl border p-4" style="border-color: var(--rule); background-color: var(--surface);">
                <div class="flex items-center gap-2 font-bold">
                  <PhClock weight="fill" class="text-lg text-[#C99A3E]" aria-hidden="true" />
                  <span>مواعيد العمل</span>
                </div>
                <p class="mt-2 text-xs" style="color: var(--muted);">السبت – الخميس: 9:30 صباحاً حتى 9:30 مساءً</p>
              </div>
            </div>
          </div>

          <div class="lg:col-span-6">
            <div class="rounded-3xl border p-6 shadow-sm sm:p-8" style="border-color: var(--rule); background-color: var(--surface);">
              <h3 class="text-xl font-bold">استفسر عن كتاب أو اطلب قائمة الإصدارات</h3>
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
    </main>

    <AppFooter />
  </div>
</template>
