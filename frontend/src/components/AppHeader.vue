<script setup>
import {
  PhBookBookmark,
  PhBookOpenText,
  PhCaretDown,
  PhHeart,
  PhList,
  PhMagnifyingGlass,
  PhMapPin,
  PhMoon,
  PhPackage,
  PhPhone,
  PhScales,
  PhSealCheck,
  PhShoppingBag,
  PhSignOut,
  PhSparkle,
  PhSun,
  PhTicket,
  PhTruck,
  PhUser,
  PhUserCircle,
  PhX,
} from '@phosphor-icons/vue'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { bookService } from '@/services/bookService'
import { useAuthStore } from '@/stores/auth'
import { useCartStore } from '@/stores/cart'
import { useCatalogStore } from '@/stores/catalog'
import { useSectionsStore } from '@/stores/sections'
import { useUiStore } from '@/stores/ui'
import { sanitizeText } from '@/utils/security'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const cart = useCartStore()
const catalog = useCatalogStore()
const sectionsStore = useSectionsStore()
const ui = useUiStore()

const TOPBAR_ICON_MAP = {
  truck: PhTruck,
  pin: PhMapPin,
  sparkle: PhSparkle,
  seal: PhSealCheck,
  book: PhBookBookmark,
  package: PhPackage,
  scales: PhScales,
}

const topBar = computed(() => sectionsStore.topBarSection)
const topBarItems = computed(() => {
  const items = topBar.value?.data?.items
  return Array.isArray(items) ? items.filter((i) => i && i.text) : []
})
const topBarPhone = computed(() => String(topBar.value?.data?.phone || '').trim())
const topBarAnimated = computed(() => Boolean(topBar.value?.data?.is_animated))
const logoSrc = `${import.meta.env.BASE_URL}logo.png`

const mobileOpen = ref(false)
const catsMenuOpen = ref(false)
const catFilter = ref('')
const searchedCategories = ref([])
const catsSearching = ref(false)
const userMenuOpen = ref(false)
const searchOpen = ref(false)
const searchInput = ref('')
const searchSuggestions = ref([])
const searchLoading = ref(false)

const catsMenuRef = ref(null)
const userMenuRef = ref(null)
const searchBoxRef = ref(null)

let searchDebounceTimer = null
let searchAbortController = null
let catDebounceTimer = null
let catAbortController = null

const isAllBooksRoute = computed(
  () => route.name === 'category' && !route.params.id && !route.query.cat,
)

const totalCategoriesBadge = computed(
  () => catalog.totalCategoriesCount || catalog.parentCategories.length,
)

const totalBooksBadge = computed(
  () => catalog.totalBooksCount || catalog.books.length,
)

const showCatFilterInput = computed(
  () => totalCategoriesBadge.value > 8 || catalog.categoriesMeta.has_more,
)

const isSearchingCategories = computed(() => sanitizeText(catFilter.value, 60).trim().length > 0)

const displayedNavCategories = computed(() =>
  isSearchingCategories.value ? searchedCategories.value : catalog.parentCategories,
)

watch(catFilter, (raw) => {
  if (catDebounceTimer) clearTimeout(catDebounceTimer)
  if (catAbortController) catAbortController.abort()

  const q = sanitizeText(raw, 60).trim()
  if (!q) {
    searchedCategories.value = []
    catsSearching.value = false
    return
  }

  catsSearching.value = true
  catDebounceTimer = setTimeout(async () => {
    catAbortController = new AbortController()
    try {
      const res = await bookService.listCategoriesPage({
        page: 1,
        perPage: 24,
        search: q,
        signal: catAbortController.signal,
      })
      searchedCategories.value = res.items || []
    } catch (err) {
      if (err?.name !== 'AbortError') {
        searchedCategories.value = []
      }
    } finally {
      catsSearching.value = false
    }
  }, 250)
})

const showSuggestions = computed(
  () => searchOpen.value && sanitizeText(searchInput.value, 100).length >= 2,
)

watch(searchInput, (raw) => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  if (searchAbortController) searchAbortController.abort()

  const q = sanitizeText(raw, 100)
  if (q.length < 2) {
    searchSuggestions.value = []
    searchLoading.value = false
    return
  }

  searchLoading.value = true
  searchDebounceTimer = setTimeout(async () => {
    searchAbortController = new AbortController()
    try {
      const res = await bookService.listBooksPage({
        page: 1,
        perPage: 5,
        search: q,
        signal: searchAbortController.signal,
      })
      const items = res.items || []
      catalog.registerBooks(items)
      searchSuggestions.value = items
    } catch (err) {
      if (err?.name !== 'AbortError') {
        searchSuggestions.value = []
      }
    } finally {
      searchLoading.value = false
    }
  }, 300)
})

function submitHeaderSearch() {
  const q = sanitizeText(searchInput.value, 100)
  searchOpen.value = false
  router.push({
    name: 'category',
    query: { ...(q ? { q } : {}) },
  })
}

function selectBookFromSearch(bookId) {
  searchOpen.value = false
  router.push({ name: 'book-detail', params: { id: bookId } })
}

function handleClickOutside(e) {
  if (catsMenuRef.value && !catsMenuRef.value.contains(e.target)) {
    catsMenuOpen.value = false
  }
  if (userMenuRef.value && !userMenuRef.value.contains(e.target)) {
    userMenuOpen.value = false
  }
  if (searchBoxRef.value && !searchBoxRef.value.contains(e.target)) {
    searchOpen.value = false
  }
}

function handleEscape(e) {
  if (e.key === 'Escape') {
    catsMenuOpen.value = false
    userMenuOpen.value = false
    searchOpen.value = false
    mobileOpen.value = false
  }
}

onMounted(() => {
  sectionsStore.fetchSections()
  document.addEventListener('click', handleClickOutside)
  document.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
  if (searchAbortController) searchAbortController.abort()
  if (catDebounceTimer) clearTimeout(catDebounceTimer)
  if (catAbortController) catAbortController.abort()
  document.removeEventListener('click', handleClickOutside)
  document.removeEventListener('keydown', handleEscape)
})

async function handleLogout() {
  await auth.logout()
  userMenuOpen.value = false
  mobileOpen.value = false
  ui.showToast('تم تسجيل الخروج بنجاح')
  router.push('/')
}
</script>

<template>
  <div class="sticky top-0 z-40">
    <!-- Slim Top Utility Strip -->
    <div
      v-if="topBar && topBar.is_visible !== false && (topBarItems.length > 0 || topBarPhone)"
      class="border-b px-4 py-1 text-[11px]"
      style="background-color: #162133; border-color: rgba(201, 154, 62, 0.25); color: #FAF8F4;"
    >
      <div class="mx-auto flex max-w-7xl items-center justify-between gap-3">
        <!-- Animated Marquee Mode (includes items + phone together) -->
        <div v-if="topBarAnimated && (topBarItems.length > 0 || topBarPhone)" class="topbar-marquee min-w-0 flex-1 overflow-hidden">
          <div class="topbar-marquee-track items-center gap-6">
            <template v-for="copy in 2" :key="`copy_${copy}`">
              <span
                v-for="(item, idx) in topBarItems"
                :key="`t_${copy}_${idx}`"
                class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap"
              >
                <component :is="TOPBAR_ICON_MAP[item.icon] || PhSparkle" weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
                <span>{{ item.text }}</span>
              </span>
              <a
                v-if="topBarPhone"
                :href="`tel:${topBarPhone}`"
                dir="ltr"
                class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap font-semibold text-white/95 transition-colors hover:text-[#C99A3E]"
              >
                <span>{{ topBarPhone }}</span>
                <PhPhone weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
              </a>
            </template>
          </div>
        </div>

        <!-- Static Mode -->
        <template v-else>
          <div class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-1">
            <span
              v-for="(item, idx) in topBarItems"
              :key="`s_${idx}`"
              class="inline-flex items-center gap-1.5"
              :class="idx > 0 ? 'hidden text-white/80 md:inline-flex' : ''"
            >
              <component :is="TOPBAR_ICON_MAP[item.icon] || PhSparkle" weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
              <span>{{ item.text }}</span>
            </span>
          </div>

          <a
            v-if="topBarPhone"
            :href="`tel:${topBarPhone}`"
            dir="ltr"
            class="inline-flex shrink-0 items-center gap-1.5 font-semibold text-white/90 transition-colors hover:text-[#C99A3E]"
          >
            <span>{{ topBarPhone }}</span>
            <PhPhone weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
          </a>
        </template>
      </div>
    </div>

    <!-- Single Compact Main Header -->
    <header
      class="border-b backdrop-blur-md"
      style="background-color: color-mix(in srgb, var(--paper) 94%, transparent); border-color: var(--rule);"
    >
      <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-2.5 sm:px-6">
        <!-- Brand -->
        <RouterLink to="/" class="flex shrink-0 items-center gap-2.5 cursor-pointer">
          <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white p-1.5 shadow-sm ring-1 ring-[#C99A3E]/40">
            <img :src="logoSrc" alt="شعار مكتبة دار القاضي" class="h-full w-full object-contain" />
          </div>
          <div class="hidden sm:block">
            <span class="block text-base font-bold leading-tight">مكتبة دار القاضي</span>
            <span class="block text-[11px] font-medium" style="color: var(--muted);">
              للإصدارات القانونية
            </span>
          </div>
        </RouterLink>

        <!-- Compact Desktop Navigation -->
        <nav aria-label="التنقل الرئيسي" class="hidden items-center gap-6 lg:flex">
          <RouterLink
            to="/"
            class="text-sm font-semibold transition-colors hover:text-[#9E1B32]"
            :class="route.name === 'home' ? 'text-[#9E1B32]' : ''"
          >
            الرئيسية
          </RouterLink>

          <!-- Categories Mega-Menu -->
          <div ref="catsMenuRef" class="relative">
            <button
              type="button"
              :aria-expanded="catsMenuOpen"
              class="cursor-pointer inline-flex items-center gap-1 text-sm font-semibold transition-colors hover:text-[#9E1B32]"
              :class="route.name === 'category' && !isAllBooksRoute ? 'text-[#9E1B32]' : ''"
              @click="catsMenuOpen = !catsMenuOpen; if (!catsMenuOpen) catFilter = ''"
            >
              <span>الأقسام القانونية</span>
              <PhCaretDown
                class="text-xs transition-transform duration-200"
                :class="catsMenuOpen ? 'rotate-180 text-[#9E1B32]' : 'opacity-70'"
                aria-hidden="true"
              />
            </button>

            <div
              v-if="catsMenuOpen"
              class="absolute start-0 top-full z-50 mt-3 w-[660px] max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border shadow-2xl"
              style="border-color: var(--rule); background-color: var(--surface); color: var(--ink);"
            >
              <!-- Mega-Menu Header -->
              <div class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3" style="border-color: var(--rule); background-color: color-mix(in srgb, var(--paper) 60%, var(--surface));">
                <div class="flex items-center gap-2">
                  <span class="text-xs font-bold">الأقسام القانونية</span>
                  <span class="rounded-full bg-[#9E1B32]/10 px-2 py-0.5 text-[11px] font-bold text-[#9E1B32]">
                    {{ totalCategoriesBadge }}
                  </span>
                </div>

                <div class="flex items-center gap-2">
                  <div v-if="showCatFilterInput" class="relative">
                    <PhMagnifyingGlass class="pointer-events-none absolute start-2.5 top-1/2 -translate-y-1/2 text-xs" style="color: var(--muted);" aria-hidden="true" />
                    <input
                      v-model="catFilter"
                      type="search"
                      placeholder="تصفية الأقسام..."
                      class="h-8 w-44 rounded-lg border ps-8 pe-2.5 text-xs focus:border-[#9E1B32] focus:outline-none"
                      style="border-color: var(--rule-strong); background-color: var(--surface); color: var(--ink);"
                    />
                  </div>

                  <RouterLink
                    :to="catalog.categoryRoute('الكل')"
                    class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#9E1B32] px-3 text-xs font-bold text-white transition-colors hover:bg-[#821528]"
                    @click="catsMenuOpen = false; catFilter = ''"
                  >
                    <PhBookOpenText class="text-sm" aria-hidden="true" />
                    <span>جميع الإصدارات ({{ totalBooksBadge }})</span>
                  </RouterLink>
                </div>
              </div>

              <!-- Multi-Column Categories Grid -->
              <div class="max-h-[min(62vh,400px)] overflow-y-auto p-3">
                <p v-if="catsSearching" class="py-6 text-center text-xs font-semibold" style="color: var(--muted);">
                  جارٍ البحث في الأقسام...
                </p>

                <template v-else-if="displayedNavCategories.length > 0">
                  <div class="grid grid-cols-2 gap-1.5 md:grid-cols-3">
                    <RouterLink
                      v-for="cat in displayedNavCategories"
                      :key="cat.id"
                      :to="catalog.categoryRoute(cat.id)"
                      class="flex items-center justify-between gap-2 rounded-xl px-3 py-2 text-xs font-semibold transition-colors hover:bg-[#9E1B32]/10 hover:text-[#9E1B32]"
                      :class="String(route.params.id) === String(cat.id) ? 'bg-[#9E1B32]/10 text-[#9E1B32]' : ''"
                      @click="catsMenuOpen = false; catFilter = ''"
                    >
                      <span class="truncate">{{ cat.name }}</span>
                      <span v-if="cat.books_count != null" class="shrink-0 text-[10px] opacity-65">
                        {{ cat.books_count }}
                      </span>
                    </RouterLink>
                  </div>

                  <div
                    v-if="!isSearchingCategories && catalog.categoriesMeta.has_more"
                    class="mt-3 border-t pt-2.5 text-center"
                    style="border-color: var(--rule);"
                  >
                    <button
                      type="button"
                      :disabled="catalog.categoriesLoading"
                      class="cursor-pointer inline-flex items-center gap-1.5 rounded-xl border px-4 py-1.5 text-xs font-bold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32] disabled:opacity-50"
                      style="border-color: var(--rule-strong); background-color: var(--paper);"
                      @click="catalog.loadMoreCategories()"
                    >
                      {{ catalog.categoriesLoading ? 'جارٍ التحميل...' : 'تحميل المزيد من الأقسام' }}
                    </button>
                  </div>
                </template>

                <p v-else class="py-6 text-center text-xs" style="color: var(--muted);">
                  لا توجد أقسام مطابقة للبحث
                </p>
              </div>
            </div>
          </div>

          <RouterLink
            :to="catalog.categoryRoute('الكل')"
            class="text-sm font-semibold transition-colors hover:text-[#9E1B32]"
            :class="isAllBooksRoute ? 'text-[#9E1B32]' : ''"
          >
            الإصدارات
          </RouterLink>

          <RouterLink
            to="/about-us"
            class="text-sm font-semibold transition-colors hover:text-[#9E1B32]"
            :class="route.name === 'about-us' ? 'text-[#9E1B32]' : ''"
          >
            عن المكتبة
          </RouterLink>

          <RouterLink
            to="/contact-us"
            class="text-sm font-semibold transition-colors hover:text-[#9E1B32]"
            :class="route.name === 'contact-us' ? 'text-[#9E1B32]' : ''"
          >
            تواصل معنا
          </RouterLink>
        </nav>

        <!-- Actions (Compact Search + Auth + Wishlist + Theme + Cart) -->
        <div class="flex shrink-0 items-center gap-2">
          <!-- Compact Search Icon / Popover -->
          <div ref="searchBoxRef" class="relative hidden md:block">
            <button
              type="button"
              aria-label="بحث في الكتب"
              :aria-expanded="searchOpen"
              class="btn-press cursor-pointer inline-flex h-9 items-center gap-2 rounded-xl border px-3 text-xs font-semibold transition-colors hover:border-[#9E1B32]"
              style="border-color: var(--rule-strong); background-color: var(--surface); color: var(--muted);"
              @click="searchOpen = !searchOpen"
            >
              <PhMagnifyingGlass class="text-base text-[#9E1B32]" aria-hidden="true" />
              <span class="hidden xl:inline">بحث سريع...</span>
            </button>

            <div
              v-if="searchOpen"
              class="absolute end-0 top-full mt-2.5 w-80 overflow-hidden rounded-2xl border shadow-2xl sm:w-96"
              style="border-color: var(--rule); background-color: var(--surface); color: var(--ink);"
            >
              <form class="flex items-center gap-2 border-b p-2.5" style="border-color: var(--rule); background-color: var(--paper);" @submit.prevent="submitHeaderSearch">
                <PhMagnifyingGlass class="ms-1 shrink-0 text-base" style="color: var(--muted);" aria-hidden="true" />
                <input
                  v-model="searchInput"
                  type="search"
                  autofocus
                  maxlength="100"
                  placeholder="ابحث باسم الكتاب، المؤلف، أو ISBN..."
                  aria-label="البحث السريع في الكتب"
                  class="w-full bg-transparent text-xs focus:outline-none"
                />
                <button
                  type="submit"
                  class="cursor-pointer shrink-0 rounded-lg bg-[#9E1B32] px-3 py-1.5 text-xs font-bold text-white hover:bg-[#7D1426]"
                >
                  بحث
                </button>
              </form>

              <div v-if="showSuggestions">
                <div v-if="searchLoading" class="px-4 py-3 text-center text-xs" style="color: var(--muted);">
                  جارٍ البحث...
                </div>
                <div v-else-if="searchSuggestions.length > 0" class="divide-y" style="border-color: var(--rule);">
                  <button
                    v-for="book in searchSuggestions"
                    :key="book.id"
                    type="button"
                    class="cursor-pointer flex w-full items-center justify-between gap-3 px-4 py-2.5 text-start transition-colors hover:bg-[#9E1B32]/5"
                    @click="selectBookFromSearch(book.id)"
                  >
                    <div class="min-w-0">
                      <p class="truncate text-xs font-bold">{{ book.title }}</p>
                      <p class="truncate text-[11px]" style="color: var(--muted);">{{ book.author }}</p>
                    </div>
                    <span class="shrink-0 text-xs font-bold text-[#9E1B32]">{{ cart.formatPrice(book.price) }}</span>
                  </button>
                  <button
                    type="button"
                    class="cursor-pointer block w-full py-2 text-center text-xs font-bold text-[#9E1B32] hover:bg-[#9E1B32]/5"
                    @click="submitHeaderSearch"
                  >
                    عرض جميع النتائج
                  </button>
                </div>
                <div v-else class="px-4 py-3 text-center text-xs" style="color: var(--muted);">
                  لا توجد نتائج مطابقة.
                </div>
              </div>
            </div>
          </div>

          <!-- Auth Dropdown / Buttons -->
          <div ref="userMenuRef" class="relative hidden md:block">
            <template v-if="auth.isAuthenticated">
              <button
                type="button"
                :aria-expanded="userMenuOpen"
                class="btn-press cursor-pointer inline-flex h-9 items-center gap-2 rounded-xl border px-2.5 text-xs font-semibold transition-colors hover:border-[#9E1B32]"
                style="border-color: var(--rule-strong); background-color: var(--surface);"
                @click="userMenuOpen = !userMenuOpen"
              >
                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-[#9E1B32] text-[10px] font-bold text-white">
                  {{ auth.initials }}
                </span>
                <span class="max-w-[95px] truncate">{{ auth.user?.name }}</span>
                <PhCaretDown class="text-xs opacity-70" aria-hidden="true" />
              </button>

              <div
                v-if="userMenuOpen"
                class="absolute end-0 top-full mt-2 w-48 overflow-hidden rounded-2xl border p-1.5 shadow-xl"
                style="border-color: var(--rule); background-color: var(--surface); color: var(--ink);"
              >
                <RouterLink
                  to="/profile"
                  class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold hover:bg-[#9E1B32]/10"
                  @click="userMenuOpen = false"
                >
                  <PhUser class="text-base text-[#9E1B32]" aria-hidden="true" />
                  <span>حسابي والطلبات</span>
                </RouterLink>
                <RouterLink
                  :to="{ path: '/profile', query: { tab: 'coupons' } }"
                  class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold hover:bg-[#9E1B32]/10"
                  @click="userMenuOpen = false"
                >
                  <PhTicket class="text-base text-[#C99A3E]" aria-hidden="true" />
                  <span>كوبوناتي ({{ auth.availableCoupons?.length ?? 0 }})</span>
                </RouterLink>
                <div class="my-1 border-t" style="border-color: var(--rule);" />
                <button
                  type="button"
                  class="cursor-pointer flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50"
                  @click="handleLogout"
                >
                  <PhSignOut class="text-base" aria-hidden="true" />
                  <span>تسجيل الخروج</span>
                </button>
              </div>
            </template>

            <template v-else>
              <div class="flex items-center gap-1.5">
                <RouterLink
                  to="/auth?mode=login"
                  class="btn-press inline-flex h-9 items-center gap-1.5 rounded-xl border px-3 text-xs font-semibold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32]"
                  style="border-color: var(--rule-strong); background-color: var(--surface);"
                >
                  <PhUserCircle class="text-base" aria-hidden="true" />
                  <span>دخول</span>
                </RouterLink>
                <RouterLink
                  to="/auth?mode=register"
                  class="btn-press inline-flex h-9 items-center rounded-xl bg-[#162133] px-3 text-xs font-semibold text-white transition-colors hover:bg-[#1E2E47]"
                >
                  حساب جديد
                </RouterLink>
              </div>
            </template>
          </div>

          <!-- Wishlist -->
          <RouterLink
            :to="catalog.categoryRoute('المحفوظة')"
            aria-label="عرض الكتب المحفوظة"
            class="btn-press relative inline-flex h-9 w-9 items-center justify-center rounded-xl border transition-colors hover:border-[#9E1B32]"
            style="border-color: var(--rule-strong); background-color: var(--surface);"
          >
            <PhHeart class="text-base" aria-hidden="true" />
            <span
              v-if="catalog.wishlist.length > 0"
              class="absolute -top-1.5 -start-1.5 inline-flex h-4 min-w-[16px] items-center justify-center rounded-full bg-[#C99A3E] px-1 text-[10px] font-bold text-[#141414]"
            >
              {{ catalog.wishlist.length }}
            </span>
          </RouterLink>

          <!-- Theme Toggle -->
          <button
            type="button"
            aria-label="تبديل المظهر الفاتح والداكن"
            class="btn-press cursor-pointer inline-flex h-9 w-9 items-center justify-center rounded-xl border transition-colors hover:border-[#9E1B32]"
            style="border-color: var(--rule-strong); background-color: var(--surface);"
            @click="ui.toggleTheme"
          >
            <PhSun v-if="ui.theme === 'dark'" class="text-base text-[#C99A3E]" aria-hidden="true" />
            <PhMoon v-else class="text-base" aria-hidden="true" />
          </button>

          <!-- Cart Button -->
          <button
            type="button"
            aria-label="فتح سلة المشتريات"
            class="btn-press cursor-pointer inline-flex h-9 items-center gap-2 rounded-xl bg-[#9E1B32] px-3 text-white shadow-sm hover:bg-[#7D1426]"
            @click="cart.drawerOpen = true"
          >
            <PhShoppingBag weight="fill" class="text-base" aria-hidden="true" />
            <span class="hidden text-xs font-bold sm:inline">السلة</span>
            <span class="inline-flex h-5 min-w-[20px] items-center justify-center rounded-md bg-[#C99A3E] px-1.5 text-[11px] font-bold text-[#141414]">
              {{ cart.totalCount }}
            </span>
          </button>

          <!-- Mobile Drawer Trigger -->
          <button
            type="button"
            aria-label="فتح القائمة"
            class="btn-press cursor-pointer inline-flex h-9 w-9 items-center justify-center rounded-xl border lg:hidden"
            style="border-color: var(--rule-strong); background-color: var(--surface);"
            @click="mobileOpen = true"
          >
            <PhList class="text-lg" aria-hidden="true" />
          </button>
        </div>
      </div>
    </header>

    <!-- Mobile Menu Drawer -->
    <div v-if="mobileOpen" class="fixed inset-0 z-50">
      <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" @click="mobileOpen = false" />
      <aside
        class="relative flex h-full w-80 max-w-[85vw] flex-col justify-between overflow-y-auto p-6 shadow-2xl"
        style="background-color: var(--surface); color: var(--ink);"
      >
        <div>
          <div class="flex items-center justify-between border-b pb-4" style="border-color: var(--rule);">
            <div class="flex items-center gap-2.5">
              <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-white p-1 ring-1 ring-[#C99A3E]/40">
                <img :src="logoSrc" alt="شعار مكتبة دار القاضي" class="h-full w-full object-contain" />
              </div>
              <span class="font-bold">مكتبة دار القاضي</span>
            </div>
            <button
              type="button"
              aria-label="إغلاق القائمة"
              class="cursor-pointer rounded-lg p-2 hover:bg-black/5"
              @click="mobileOpen = false"
            >
              <PhX class="text-xl" aria-hidden="true" />
            </button>
          </div>

          <form class="mt-4 flex gap-2" @submit.prevent="submitHeaderSearch(); mobileOpen = false">
            <input
              v-model="searchInput"
              type="search"
              maxlength="100"
              placeholder="ابحث عن كتاب..."
              class="flex-1 rounded-xl border px-3 py-2 text-xs"
              style="border-color: var(--rule-strong); background-color: var(--paper);"
            />
            <button type="submit" class="rounded-xl bg-[#9E1B32] px-3 py-2 text-xs font-bold text-white">بحث</button>
          </form>

          <nav aria-label="القائمة الجانبية" class="mt-5 flex flex-col gap-1.5">
            <RouterLink to="/" class="rounded-xl px-3 py-2 text-sm font-semibold hover:bg-[#9E1B32]/10" @click="mobileOpen = false">
              الرئيسية
            </RouterLink>
            <RouterLink
              :to="catalog.categoryRoute('الكل')"
              class="rounded-xl px-3 py-2 text-sm font-bold text-[#9E1B32] hover:bg-[#9E1B32]/10"
              @click="mobileOpen = false"
            >
              جميع الإصدارات ({{ totalBooksBadge }})
            </RouterLink>
            <RouterLink
              v-for="cat in catalog.parentCategories"
              :key="cat.id"
              :to="catalog.categoryRoute(cat.id)"
              class="flex items-center justify-between rounded-xl px-3 py-2 text-sm font-semibold hover:bg-[#9E1B32]/10"
              @click="mobileOpen = false"
            >
              <span class="truncate">{{ cat.name }}</span>
              <span class="text-xs opacity-65">{{ cat.books_count }}</span>
            </RouterLink>
            <button
              v-if="catalog.categoriesMeta.has_more"
              type="button"
              :disabled="catalog.categoriesLoading"
              class="cursor-pointer rounded-xl border px-3 py-2 text-center text-xs font-bold hover:border-[#9E1B32] hover:text-[#9E1B32]"
              style="border-color: var(--rule-strong);"
              @click="catalog.loadMoreCategories()"
            >
              {{ catalog.categoriesLoading ? 'جارٍ التحميل...' : 'المزيد من الأقسام' }}
            </button>
            <RouterLink to="/about-us" class="rounded-xl px-3 py-2 text-sm font-semibold hover:bg-[#9E1B32]/10" @click="mobileOpen = false">
              عن المكتبة
            </RouterLink>
            <RouterLink to="/contact-us" class="rounded-xl px-3 py-2 text-sm font-semibold hover:bg-[#9E1B32]/10" @click="mobileOpen = false">
              تواصل معنا
            </RouterLink>
            <RouterLink to="/terms-and-conditions" class="rounded-xl px-3 py-2 text-xs font-semibold hover:bg-[#9E1B32]/10" @click="mobileOpen = false">
              الشروط والأحكام
            </RouterLink>
            <RouterLink to="/delivery-policy" class="rounded-xl px-3 py-2 text-xs font-semibold hover:bg-[#9E1B32]/10" @click="mobileOpen = false">
              سياسة الشحن والتوصيل
            </RouterLink>
            <RouterLink to="/refund-policy" class="rounded-xl px-3 py-2 text-xs font-semibold hover:bg-[#9E1B32]/10" @click="mobileOpen = false">
              سياسة الاستبدال والاسترجاع
            </RouterLink>

            <div class="mt-3 grid grid-cols-2 gap-2 border-t pt-4" style="border-color: var(--rule);">
              <template v-if="auth.isAuthenticated">
                <RouterLink
                  to="/profile"
                  class="col-span-2 rounded-xl border px-3 py-2 text-center text-xs font-semibold"
                  style="border-color: var(--rule-strong);"
                  @click="mobileOpen = false"
                >
                  {{ auth.user?.name }} (حسابي)
                </RouterLink>
                <button
                  type="button"
                  class="col-span-2 cursor-pointer rounded-xl bg-[#9E1B32]/10 px-3 py-2 text-xs font-semibold text-[#9E1B32]"
                  @click="handleLogout"
                >
                  تسجيل الخروج
                </button>
              </template>
              <template v-else>
                <RouterLink
                  to="/auth?mode=login"
                  class="rounded-xl border px-3 py-2 text-center text-xs font-semibold"
                  style="border-color: var(--rule-strong);"
                  @click="mobileOpen = false"
                >
                  تسجيل الدخول
                </RouterLink>
                <RouterLink
                  to="/auth?mode=register"
                  class="rounded-xl bg-[#9E1B32] px-3 py-2 text-center text-xs font-semibold text-white"
                  @click="mobileOpen = false"
                >
                  حساب جديد
                </RouterLink>
              </template>
            </div>
          </nav>
        </div>
      </aside>
    </div>
  </div>
</template>
