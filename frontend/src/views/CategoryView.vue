<script setup>
import { PhArrowRight, PhCaretLeft, PhFolderOpen, PhMagnifyingGlass } from '@phosphor-icons/vue'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
import BookCard from '@/components/BookCard.vue'
import FilterSelect from '@/components/FilterSelect.vue'
import PaginationBar from '@/components/PaginationBar.vue'
import { SPECIALTY_META } from '@/data/defaultBooks'
import { bookService } from '@/services/bookService'
import { useCatalogStore } from '@/stores/catalog'
import { sanitizeText } from '@/utils/security'

const PER_PAGE = 12
const VALID_SORTS = new Set([
  'most_demanded',
  'latest',
  'newest',
  'discounted',
  'price-asc',
  'price-desc',
  'featured',
])

const route = useRoute()
const router = useRouter()
const catalog = useCatalogStore()

const normalizeSort = (val) => {
  const s = String(val || '').trim()
  if (s === 'featured') return 'most_demanded'
  return VALID_SORTS.has(s) ? s : 'most_demanded'
}

const parsePage = (val) => {
  const n = Number.parseInt(String(val || '1'), 10)
  return Number.isFinite(n) && n > 0 ? n : 1
}

const searchQuery = ref(sanitizeText(String(route.query.q || ''), 100))
const debouncedSearch = ref(searchQuery.value)
const selectedYear = ref(String(route.query.year || 'all'))
const selectedPublisher = ref(String(route.query.publisher || 'all'))
const selectedAuthor = ref(String(route.query.author || 'all'))
const sortBy = ref(normalizeSort(route.query.sort))
const currentPage = ref(parsePage(route.query.page))

const books = ref([])
const loadingBooks = ref(false)
const paginationMeta = ref({
  current_page: 1,
  last_page: 1,
  per_page: PER_PAGE,
  total: 0,
  has_more: false,
})
const gridTopRef = ref(null)

let searchDebounceTimer = null
let activeAbort = null

const yearOptions = computed(() => [
  { value: 'all', label: 'كل السنوات' },
  ...catalog.availableYears.map((y) => ({ value: String(y), label: `سنة ${y}` })),
])

const publisherOptions = computed(() => [
  { value: 'all', label: 'كل الناشرين' },
  ...catalog.availablePublishers.map((pub) => ({ value: pub, label: pub })),
])

const authorOptions = computed(() => [
  { value: 'all', label: 'كل المؤلفين' },
  ...catalog.availableAuthors.map((author) => ({ value: author, label: author })),
])

const sortOptions = [
  { value: 'most_demanded', label: 'الأكثر طلباً' },
  { value: 'latest', label: 'أضيف حديثاً' },
  { value: 'newest', label: 'الأحدث إصداراً' },
  { value: 'discounted', label: 'العروض والخصومات' },
  { value: 'price-asc', label: 'السعر: من الأقل للأعلى' },
  { value: 'price-desc', label: 'السعر: من الأعلى للأقل' },
]

const activeCategoryName = computed(() => {
  const paramId = String(route.params.id || '').trim()
  if (paramId === 'saved') return 'المحفوظة'
  if (paramId === 'all') return 'الكل'
  if (paramId) {
    const parent = catalog.findParentCategory(paramId)
    return parent ? parent.name : 'القسم'
  }
  return String(route.query.cat || 'الكل')
})

const activeSubName = computed(() => {
  const paramSubId = String(route.params.subId || '').trim()
  if (paramSubId) {
    const sub = catalog.findSubcategory(paramSubId)
    return sub ? sub.child.name : ''
  }
  return String(route.query.sub || '')
})

const isSavedMode = computed(() => activeCategoryName.value === 'المحفوظة')

const isBrowsingAll = computed(
  () => activeCategoryName.value === 'الكل' || activeCategoryName.value === 'المحفوظة',
)

const activeParent = computed(() => {
  const paramId = String(route.params.id || '').trim()
  if (paramId && paramId !== 'saved' && paramId !== 'all') {
    return catalog.findParentCategory(paramId)
  }
  return catalog.findParentCategory(activeCategoryName.value)
})

const subcategories = computed(() => activeParent.value?.children || [])

const effectiveCategory = computed(() => {
  if (activeSubName.value) return activeSubName.value
  return activeCategoryName.value
})

const effectiveCategoryId = computed(() => {
  if (isSavedMode.value) return 0
  const paramSubId = String(route.params.subId || '').trim()
  if (paramSubId && /^\d+$/.test(paramSubId)) {
    return Number(paramSubId)
  }
  const paramId = String(route.params.id || '').trim()
  if (paramId && /^\d+$/.test(paramId)) {
    return Number(paramId)
  }
  if (activeSubName.value) {
    const sub = catalog.findSubcategory(activeSubName.value)
    if (sub?.child?.id) return Number(sub.child.id)
  }
  if (activeParent.value?.id) {
    return Number(activeParent.value.id)
  }
  return 0
})

const categoryMeta = computed(
  () =>
    SPECIALTY_META[activeCategoryName.value] || {
      desc: 'استعرض الكتب والمراجع المتاحة في هذا القسم والأقسام الفرعية التابعة له.',
    },
)

const displayTotal = computed(() => Number(paginationMeta.value?.total ?? books.value.length))

watch(
  () => [route.params.id, route.params.subId],
  async ([id, subId]) => {
    if (id && id !== 'all' && id !== 'saved') {
      await catalog.ensureCategoryLoaded(id)
    } else if (subId) {
      await catalog.ensureCategoryLoaded(subId)
    }
  },
  { immediate: true },
)

watch(
  () => route.query,
  (q) => {
    const nextSearch = sanitizeText(String(q.q || ''), 100)
    if (nextSearch !== searchQuery.value) {
      searchQuery.value = nextSearch
      debouncedSearch.value = nextSearch
    }
    const nextYear = String(q.year || 'all')
    if (nextYear !== selectedYear.value) selectedYear.value = nextYear

    const nextPublisher = String(q.publisher || 'all')
    if (nextPublisher !== selectedPublisher.value) selectedPublisher.value = nextPublisher

    const nextAuthor = String(q.author || 'all')
    if (nextAuthor !== selectedAuthor.value) selectedAuthor.value = nextAuthor

    const nextSort = normalizeSort(q.sort)
    if (nextSort !== sortBy.value) sortBy.value = nextSort

    const nextPage = parsePage(q.page)
    if (nextPage !== currentPage.value) currentPage.value = nextPage
  },
)

watch(searchQuery, (val) => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  const sanitized = sanitizeText(val, 100)
  searchDebounceTimer = setTimeout(() => {
    if (debouncedSearch.value !== sanitized) {
      debouncedSearch.value = sanitized
      currentPage.value = 1
      syncQueryParams()
    }
  }, 300)
})

function syncQueryParams() {
  const nextQuery = {}
  if (route.query.cat && !route.params.id) {
    nextQuery.cat = String(route.query.cat)
  }
  if (debouncedSearch.value) nextQuery.q = debouncedSearch.value
  if (selectedYear.value !== 'all') nextQuery.year = selectedYear.value
  if (selectedPublisher.value !== 'all') nextQuery.publisher = selectedPublisher.value
  if (selectedAuthor.value !== 'all') nextQuery.author = selectedAuthor.value
  if (sortBy.value !== 'most_demanded') nextQuery.sort = sortBy.value
  if (currentPage.value > 1) nextQuery.page = String(currentPage.value)

  const currentSerialized = JSON.stringify(route.query)
  const nextSerialized = JSON.stringify(nextQuery)
  if (currentSerialized !== nextSerialized) {
    router.replace({ query: nextQuery })
  }
}

function onFilterChange() {
  currentPage.value = 1
  syncQueryParams()
}

function handlePageChange(page) {
  currentPage.value = page
  syncQueryParams()
  gridTopRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

async function fetchPage() {
  if (activeAbort) activeAbort.abort()

  if (isSavedMode.value && catalog.wishlist.length === 0) {
    books.value = []
    paginationMeta.value = {
      current_page: 1,
      last_page: 1,
      per_page: PER_PAGE,
      total: 0,
      has_more: false,
    }
    loadingBooks.value = false
    return
  }

  activeAbort = new AbortController()
  loadingBooks.value = true

  try {
    const res = await bookService.listBooksPage({
      page: currentPage.value,
      perPage: PER_PAGE,
      categoryId: effectiveCategoryId.value,
      search: debouncedSearch.value,
      year: selectedYear.value,
      publisher: selectedPublisher.value,
      author: selectedAuthor.value,
      sort: sortBy.value,
      ids: isSavedMode.value ? catalog.wishlist : null,
      signal: activeAbort.signal,
    })
    const items = res.items || []
    books.value = items
    catalog.registerBooks(items)
    paginationMeta.value = res.meta || {
      current_page: currentPage.value,
      last_page: 1,
      per_page: PER_PAGE,
      total: items.length,
      has_more: false,
    }
  } catch (err) {
    if (err?.name !== 'AbortError') {
      books.value = []
    }
  } finally {
    loadingBooks.value = false
  }
}

watch(
  [
    effectiveCategoryId,
    isSavedMode,
    debouncedSearch,
    selectedYear,
    selectedPublisher,
    selectedAuthor,
    sortBy,
    currentPage,
    () => (isSavedMode.value ? catalog.wishlist.join(',') : ''),
  ],
  () => {
    fetchPage()
  },
  { immediate: true },
)

watch(
  effectiveCategory,
  (cat) => {
    const label = cat === 'الكل' ? 'جميع الإصدارات والمراجع' : cat
    document.title = `${label} | مكتبة دار القاضي للإصدارات القانونية`
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  if (activeAbort) activeAbort.abort()
})

function resetFacets() {
  searchQuery.value = ''
  debouncedSearch.value = ''
  selectedYear.value = 'all'
  selectedPublisher.value = 'all'
  selectedAuthor.value = 'all'
  sortBy.value = 'most_demanded'
  currentPage.value = 1
  syncQueryParams()
}

function goCategory(cat) {
  currentPage.value = 1
  router.push(catalog.categoryRoute(cat))
}

function goSubcategory(subIdOrName) {
  currentPage.value = 1
  if (!subIdOrName) {
    router.push(catalog.categoryRoute(activeParent.value?.id || route.params.id || activeCategoryName.value))
  } else {
    router.push(catalog.categoryRoute(activeParent.value?.id || route.params.id || activeCategoryName.value, subIdOrName))
  }
}
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <AppHeader />

    <main class="flex-1 px-4 py-10 sm:px-6 md:py-14">
      <div class="mx-auto max-w-7xl">
        <!-- Breadcrumb -->
        <nav aria-label="مسار الصفحة" class="flex flex-wrap items-center gap-2 text-xs font-medium" style="color: var(--muted);">
          <RouterLink to="/" class="hover:text-[#9E1B32]">الرئيسية</RouterLink>
          <PhCaretLeft aria-hidden="true" />
          <RouterLink to="/#categories" class="hover:text-[#9E1B32]">الأقسام الرئيسية</RouterLink>
          <PhCaretLeft aria-hidden="true" />
          <button
            type="button"
            class="cursor-pointer hover:text-[#9E1B32]"
            :class="!activeSubName ? 'font-bold text-[var(--ink)]' : ''"
            @click="goSubcategory('')"
          >
            {{ activeCategoryName }}
          </button>
          <template v-if="activeSubName">
            <PhCaretLeft aria-hidden="true" />
            <span class="font-bold" style="color: var(--ink);">{{ activeSubName }}</span>
          </template>
        </nav>

        <!-- Category Header -->
        <div
          class="mt-6 flex flex-col justify-between gap-6 rounded-3xl border p-6 sm:p-8 md:flex-row md:items-center"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <div>
            <span class="text-xs font-bold text-[#C99A3E]">
              {{ activeSubName ? `قسم فرعي · ${activeCategoryName}` : 'قسم رئيسي' }}
            </span>
            <h1 class="mt-1 text-3xl font-bold">
              {{ effectiveCategory === 'الكل' ? 'جميع الإصدارات والمراجع' : effectiveCategory }}
            </h1>
            <p class="mt-1.5 text-sm" style="color: var(--muted);">{{ categoryMeta.desc }}</p>
          </div>
          <div class="flex flex-wrap items-center gap-3">
            <span class="rounded-xl border px-4 py-2 text-sm font-bold" style="border-color: var(--rule-strong); background-color: var(--paper);">
              {{ displayTotal }} إصدارات
            </span>
            <RouterLink
              v-if="!isBrowsingAll"
              :to="catalog.categoryRoute('الكل')"
              class="btn-press inline-flex items-center gap-1.5 rounded-xl bg-[#9E1B32] px-4 py-2 text-sm font-semibold text-white hover:bg-[#7D1426]"
            >
              <PhFolderOpen aria-hidden="true" />
              <span>تصفح كل الأقسام</span>
            </RouterLink>
            <RouterLink
              to="/"
              class="btn-press inline-flex items-center gap-1.5 rounded-xl border px-4 py-2 text-sm font-semibold hover:border-[#9E1B32] hover:text-[#9E1B32]"
              style="border-color: var(--rule-strong);"
            >
              <PhArrowRight aria-hidden="true" />
              <span>العودة للرئيسية</span>
            </RouterLink>
          </div>
        </div>

        <!-- Subcategories Section (shown when viewing a parent category with children) -->
        <div
          v-if="subcategories.length > 0"
          class="mt-6 rounded-2xl border p-4 sm:p-5"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <div class="flex items-center gap-2 text-xs font-bold" style="color: var(--muted);">
            <PhFolderOpen class="text-base text-[#C99A3E]" aria-hidden="true" />
            <span>الأقسام الفرعية داخل {{ activeParent?.name }}</span>
          </div>

          <div class="mt-3 flex flex-wrap gap-2">
            <button
              type="button"
              class="btn-press cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-bold transition-colors"
              :class="!activeSubName ? 'border-[#9E1B32] bg-[#9E1B32] text-white' : 'hover:border-[#9E1B32]'"
              :style="!activeSubName ? {} : { borderColor: 'var(--rule-strong)', backgroundColor: 'var(--paper)', color: 'var(--ink)' }"
              @click="goSubcategory('')"
            >
              الكل في القسم ({{ activeParent?.books_count ?? 0 }})
            </button>

            <button
              v-for="sub in subcategories"
              :key="sub.id"
              type="button"
              class="btn-press cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold transition-colors"
              :class="activeSubName === sub.name ? 'border-[#9E1B32] bg-[#9E1B32] text-white' : 'hover:border-[#9E1B32]'"
              :style="activeSubName === sub.name ? {} : { borderColor: 'var(--rule-strong)', backgroundColor: 'var(--paper)', color: 'var(--ink)' }"
              @click="goSubcategory(sub.id)"
            >
              {{ sub.name }} ({{ sub.books_count }})
            </button>
          </div>
        </div>

        <!-- Parent Category Switcher (shown only when browsing all/saved) -->
        <div v-if="isBrowsingAll" class="mt-6 flex flex-wrap items-center gap-2">
          <button
            v-for="cat in catalog.categories"
            :key="cat"
            type="button"
            class="btn-press cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold transition-colors"
            :class="activeCategoryName === cat ? 'border-[#9E1B32] bg-[#9E1B32] text-white' : 'hover:border-[#9E1B32]'"
            :style="activeCategoryName === cat ? {} : { borderColor: 'var(--rule-strong)', backgroundColor: 'var(--surface)', color: 'var(--ink)' }"
            @click="goCategory(cat)"
          >
            {{ cat === 'المحفوظة' ? `المحفوظة (${catalog.wishlist.length})` : cat }}
          </button>

          <button
            v-if="catalog.categoriesMeta.has_more"
            type="button"
            :disabled="catalog.categoriesLoading"
            class="btn-press cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-bold text-[#9E1B32] transition-colors hover:border-[#9E1B32] disabled:opacity-50"
            style="border-color: var(--rule-strong); background-color: var(--paper);"
            @click="catalog.loadMoreCategories()"
          >
            {{ catalog.categoriesLoading ? 'جارٍ التحميل...' : '+ المزيد من الأقسام' }}
          </button>
        </div>

        <!-- Search + Year + Publisher + Author + Sort -->
        <div
          ref="gridTopRef"
          class="mt-6 flex flex-col gap-3 rounded-2xl border p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <div class="relative flex-1">
            <PhMagnifyingGlass class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-lg" style="color: var(--muted);" aria-hidden="true" />
            <input
              v-model="searchQuery"
              type="search"
              placeholder="ابحث باسم الكتاب، المؤلف، الناشر، أو ISBN..."
              aria-label="بحث في القسم"
              class="w-full rounded-xl border py-2.5 ps-10 pe-4 text-sm focus:outline-none"
              style="border-color: var(--rule-strong); background-color: var(--paper); color: var(--ink);"
            />
          </div>

          <div class="flex flex-wrap items-center gap-2.5">
            <FilterSelect
              v-model="selectedYear"
              :options="yearOptions"
              surface="var(--paper)"
              aria-label="تصفية حسب السنة"
              @update:model-value="onFilterChange"
            />

            <FilterSelect
              v-model="selectedPublisher"
              :options="publisherOptions"
              surface="var(--paper)"
              searchable
              search-placeholder="ابحث عن ناشر..."
              aria-label="تصفية حسب الناشر"
              @update:model-value="onFilterChange"
            />

            <FilterSelect
              v-model="selectedAuthor"
              :options="authorOptions"
              surface="var(--paper)"
              searchable
              search-placeholder="ابحث عن مؤلف..."
              aria-label="تصفية حسب المؤلف"
              @update:model-value="onFilterChange"
            />

            <FilterSelect
              v-model="sortBy"
              :options="sortOptions"
              surface="var(--paper)"
              aria-label="ترتيب الكتب"
              @update:model-value="onFilterChange"
            />

            <button
              type="button"
              class="btn-press cursor-pointer rounded-xl border px-3.5 py-2.5 text-xs font-semibold hover:border-[#9E1B32] hover:text-[#9E1B32]"
              style="border-color: var(--rule-strong);"
              @click="resetFacets"
            >
              إعادة ضبط
            </button>
          </div>
        </div>

        <!-- Loading Skeleton -->
        <div
          v-if="loadingBooks"
          class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4"
          aria-label="جارٍ تحميل الإصدارات"
        >
          <div
            v-for="n in 8"
            :key="`cat-book-skel-${n}`"
            class="animate-pulse rounded-2xl border p-5"
            style="border-color: var(--rule); background-color: var(--surface);"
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

        <template v-else-if="books.length > 0">
          <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <BookCard v-for="book in books" :key="book.id" :book="book" />
          </div>

          <PaginationBar
            :current-page="paginationMeta.current_page"
            :last-page="paginationMeta.last_page"
            :total="paginationMeta.total"
            :per-page="paginationMeta.per_page"
            :loading="loadingBooks"
            @change="handlePageChange"
          />
        </template>

        <div v-else class="mt-8 rounded-2xl border px-6 py-14 text-center" style="border-color: var(--rule); background-color: var(--surface);">
          <p class="text-lg font-bold">
            {{ isSavedMode ? 'لا توجد كتب محفوظة في المفضلة حالياً' : 'لا توجد إصدارات مطابقة للفلاتر المختارة' }}
          </p>
          <button
            v-if="!isSavedMode"
            type="button"
            class="btn-press cursor-pointer mt-4 rounded-xl bg-[#9E1B32] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7D1426]"
            @click="resetFacets"
          >
            مسح الفلاتر
          </button>
          <RouterLink
            v-else
            :to="{ name: 'category' }"
            class="btn-press mt-4 inline-flex rounded-xl bg-[#9E1B32] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7D1426]"
          >
            تصفح الإصدارات
          </RouterLink>
        </div>
      </div>
    </main>

    <AppFooter />
  </div>
</template>
