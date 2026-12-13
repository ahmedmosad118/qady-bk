<script setup>
import { PhArrowRight, PhCaretLeft, PhFolderOpen, PhMagnifyingGlass } from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
import BookCard from '@/components/BookCard.vue'
import FilterSelect from '@/components/FilterSelect.vue'
import { SPECIALTY_META } from '@/data/defaultBooks'
import { useCatalogStore } from '@/stores/catalog'
import { sanitizeText } from '@/utils/security'

const route = useRoute()
const router = useRouter()
const catalog = useCatalogStore()

const searchQuery = ref(sanitizeText(String(route.query.q || ''), 100))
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

watch(
  () => route.query.q,
  (val) => {
    searchQuery.value = sanitizeText(String(val || ''), 100)
  },
)

const activeCategoryName = computed(() => {
  const paramId = String(route.params.id || '').trim()
  if (paramId === 'saved') return 'المحفوظة'
  if (paramId === 'all') return 'الكل'
  if (paramId) {
    const parent = catalog.findParentCategory(paramId)
    return parent ? parent.name : paramId
  }
  return String(route.query.cat || 'الكل')
})

const activeSubName = computed(() => {
  const paramSubId = String(route.params.subId || '').trim()
  if (paramSubId) {
    const sub = catalog.findSubcategory(paramSubId)
    return sub ? sub.child.name : paramSubId
  }
  return String(route.query.sub || '')
})

const isBrowsingAll = computed(
  () => activeCategoryName.value === 'الكل' || activeCategoryName.value === 'المحفوظة',
)

const activeParent = computed(() => catalog.findParentCategory(activeCategoryName.value))
const subcategories = computed(() => activeParent.value?.children || [])

const effectiveCategory = computed(() => {
  if (activeSubName.value) return activeSubName.value
  return activeCategoryName.value
})

const categoryMeta = computed(
  () =>
    SPECIALTY_META[activeCategoryName.value] || {
      desc: 'استعرض الكتب والمراجع المتاحة في هذا القسم والأقسام الفرعية التابعة له.',
    },
)

const filteredBooks = computed(() => {
  const q = sanitizeText(searchQuery.value, 100).toLowerCase()
  const list = catalog.books.filter((b) => {
    if (!catalog.bookMatchesCategory(b, effectiveCategory.value)) {
      return false
    }
    if (selectedYear.value !== 'all' && String(b.year) !== selectedYear.value) return false
    if (selectedPublisher.value !== 'all' && b.publisher !== selectedPublisher.value) return false
    if (!q) return true
    return (
      b.title.toLowerCase().includes(q) ||
      b.author.toLowerCase().includes(q) ||
      (b.publisher && b.publisher.toLowerCase().includes(q)) ||
      (b.isbn && b.isbn.toLowerCase().includes(q))
    )
  })

  if (sortBy.value === 'newest') return [...list].sort((a, b) => b.year - a.year)
  if (sortBy.value === 'price-asc') return [...list].sort((a, b) => a.price - b.price)
  if (sortBy.value === 'price-desc') return [...list].sort((a, b) => b.price - a.price)
  return list
})

watch(
  effectiveCategory,
  (cat) => {
    document.title = `${cat} | مكتبة دار القاضي للإصدارات القانونية`
  },
  { immediate: true },
)

function resetFacets() {
  searchQuery.value = ''
  selectedYear.value = 'all'
  selectedPublisher.value = 'all'
  sortBy.value = 'featured'
}

function goCategory(cat) {
  router.push(catalog.categoryRoute(cat))
}

function goSubcategory(subIdOrName) {
  if (!subIdOrName) {
    router.push(catalog.categoryRoute(activeParent.value?.id || activeCategoryName.value))
  } else {
    router.push(catalog.categoryRoute(activeParent.value?.id || activeCategoryName.value, subIdOrName))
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
              {{ filteredBooks.length }} إصدارات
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
        <div v-if="isBrowsingAll" class="mt-6 flex flex-wrap gap-2">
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
        </div>

        <!-- Search + Year + Publisher + Sort -->
        <div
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
            />

            <FilterSelect
              v-model="selectedPublisher"
              :options="publisherOptions"
              surface="var(--paper)"
              aria-label="تصفية حسب الناشر"
            />

            <FilterSelect
              v-model="sortBy"
              :options="sortOptions"
              surface="var(--paper)"
              aria-label="ترتيب الكتب"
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

        <div v-if="filteredBooks.length > 0" class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
          <BookCard v-for="book in filteredBooks" :key="book.id" :book="book" />
        </div>

        <div v-else class="mt-8 rounded-2xl border px-6 py-14 text-center" style="border-color: var(--rule); background-color: var(--surface);">
          <p class="text-lg font-bold">لا توجد إصدارات مطابقة للفلاتر المختارة</p>
          <button
            type="button"
            class="btn-press cursor-pointer mt-4 rounded-xl bg-[#9E1B32] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7D1426]"
            @click="resetFacets"
          >
            مسح الفلاتر
          </button>
        </div>
      </div>
    </main>

    <AppFooter />
  </div>
</template>
