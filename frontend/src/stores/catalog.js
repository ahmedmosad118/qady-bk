import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { bookService } from '@/services/bookService'
import { safeParseJson, safeStorageGet, safeStorageSet } from '@/utils/security'

const WISHLIST_KEY = 'qady_vue_wishlist_v1'
const FACETS_STORAGE_KEY = 'qady_store_facets_v1'
const FACETS_TTL_MS = 15 * 60 * 1000

function readCachedFacets() {
  try {
    if (typeof window === 'undefined' || !window.sessionStorage) return null
    const raw = window.sessionStorage.getItem(FACETS_STORAGE_KEY)
    if (!raw) return null
    const parsed = safeParseJson(raw, null)
    if (!parsed || typeof parsed.cachedAt !== 'number') return null
    if (Date.now() - parsed.cachedAt > FACETS_TTL_MS) return null
    return parsed
  } catch {
    return null
  }
}

function writeCachedFacets(payload) {
  try {
    if (typeof window === 'undefined' || !window.sessionStorage) return
    window.sessionStorage.setItem(
      FACETS_STORAGE_KEY,
      JSON.stringify({
        years: payload.years || [],
        publishers: payload.publishers || [],
        authors: payload.authors || [],
        total_books: Number(payload.total_books || 0),
        total_categories: Number(payload.total_categories || 0),
        cachedAt: Date.now(),
      }),
    )
  } catch {
    // Ignore storage quota/access errors
  }
}

export const useCatalogStore = defineStore('catalog', () => {
  const booksById = ref({})
  const books = computed(() => Object.values(booksById.value))
  const parentCategories = ref([])
  const categoriesMeta = ref({
    current_page: 0,
    last_page: 1,
    per_page: 12,
    total: 0,
    has_more: false,
  })
  const categoriesLoading = ref(false)
  const wishlist = ref(safeStorageGet(WISHLIST_KEY, []))
  const loading = ref(false)
  const activeModalBookId = ref(null)

  const availableYears = ref([])
  const availablePublishers = ref([])
  const availableAuthors = ref([])
  const totalBooksCount = ref(0)
  const totalCategoriesCount = ref(0)
  const facetsLoaded = ref(false)

  let pendingInit = null
  let pendingFacets = null
  let pendingCategories = null

  function registerBooks(list) {
    if (!Array.isArray(list) || list.length === 0) return
    const next = { ...booksById.value }
    let changed = false
    for (const item of list) {
      if (!item || item.id == null) continue
      const key = String(item.id)
      next[key] = next[key] ? { ...next[key], ...item } : item
      changed = true
    }
    if (changed) {
      booksById.value = next
    }
  }

  function mergeParentCategories(items, { replace = false } = {}) {
    if (!Array.isArray(items)) return
    if (replace) {
      parentCategories.value = items
      return
    }
    const existingMap = new Map(parentCategories.value.map((c) => [String(c.id), c]))
    for (const item of items) {
      if (!item || item.id == null) continue
      existingMap.set(String(item.id), item)
    }
    parentCategories.value = Array.from(existingMap.values())
  }

  function applyFacetsPayload(data) {
    availableYears.value = Array.isArray(data.years) ? data.years : []
    availablePublishers.value = Array.isArray(data.publishers) ? data.publishers : []
    availableAuthors.value = Array.isArray(data.authors) ? data.authors : []
    totalBooksCount.value = Number(data.total_books || 0)
    totalCategoriesCount.value = Number(data.total_categories || 0)
    facetsLoaded.value = true
  }

  async function fetchFacets({ force = false } = {}) {
    if (!force && facetsLoaded.value) return
    if (!force) {
      const cached = readCachedFacets()
      if (cached) {
        applyFacetsPayload(cached)
        return
      }
    }
    if (pendingFacets) return pendingFacets
    pendingFacets = (async () => {
      try {
        const data = await bookService.getCatalogFilters()
        applyFacetsPayload(data)
        writeCachedFacets(data)
      } catch {
        // Keep existing facets if request fails
      } finally {
        pendingFacets = null
      }
    })()
    return pendingFacets
  }

  async function fetchCategoriesPage(page = 1, { perPage = 12, append = false } = {}) {
    if (pendingCategories && !append && page === 1 && parentCategories.value.length > 0) {
      return pendingCategories
    }
    categoriesLoading.value = true
    const run = (async () => {
      try {
        const res = await bookService.listCategoriesPage({ page, perPage })
        mergeParentCategories(res.items || [], { replace: !append && page === 1 })
        if (res.meta) {
          categoriesMeta.value = res.meta
          if (res.meta.total != null && totalCategoriesCount.value === 0) {
            totalCategoriesCount.value = Number(res.meta.total)
          }
        }
      } catch {
        // Keep current categories on error
      } finally {
        categoriesLoading.value = false
        pendingCategories = null
      }
    })()
    if (!append && page === 1) pendingCategories = run
    return run
  }

  async function loadMoreCategories(perPage = 12) {
    if (categoriesLoading.value || !categoriesMeta.value?.has_more) return
    const nextPage = Number(categoriesMeta.value.current_page || 1) + 1
    await fetchCategoriesPage(nextPage, { perPage, append: true })
  }

  async function ensureCategoryLoaded(idOrSubId) {
    const trimmed = String(idOrSubId || '').trim()
    if (!trimmed || trimmed === 'all' || trimmed === 'saved') return null

    const existingParent = findParentCategory(trimmed)
    if (existingParent) return existingParent

    const existingSub = findSubcategory(trimmed)
    if (existingSub) return existingSub.parent

    if (!/^\d+$/.test(trimmed)) return null

    const fetched = await bookService.getCategoryById(trimmed)
    if (fetched) {
      mergeParentCategories([fetched], { replace: false })
    }
    return fetched
  }

  async function initCatalog() {
    if (pendingInit) return pendingInit
    loading.value = true
    pendingInit = (async () => {
      try {
        await Promise.all([
          fetchFacets(),
          fetchCategoriesPage(1, { perPage: 12 }),
        ])
      } finally {
        loading.value = false
        pendingInit = null
      }
    })()
    return pendingInit
  }

  // Backward-compatible alias for any callers invoking fetchBooks()
  async function fetchBooks() {
    return initCatalog()
  }

  async function fetchBookById(id, { signal } = {}) {
    if (!id) return null
    const existing = booksById.value[String(id)]
    if (existing && existing.author_books_count !== undefined) {
      return existing
    }
    const fetched = await bookService.getBookById(id, signal)
    if (fetched) {
      registerBooks([fetched])
      return booksById.value[String(fetched.id)] || fetched
    }
    return existing || null
  }

  async function hydrateBooksByIds(ids, signal) {
    const uniqueIds = [...new Set((ids || []).map((id) => String(id)).filter(Boolean))]
    if (uniqueIds.length === 0) return { resolvedIds: new Set(), resolved: true }

    const missing = uniqueIds.filter((id) => !booksById.value[id])
    if (missing.length === 0) {
      return { resolvedIds: new Set(uniqueIds), resolved: true }
    }

    const res = await bookService.getBooksByIds(missing, signal)
    if (!res.resolved) {
      return { resolvedIds: null, resolved: false }
    }

    registerBooks(res.items || [])
    const resolvedSet = new Set(uniqueIds.filter((id) => Boolean(booksById.value[id])))
    return { resolvedIds: resolvedSet, resolved: true }
  }

  const categories = computed(() => [
    'الكل',
    ...parentCategories.value.map((p) => p.name),
    'المحفوظة',
  ])

  const activeModalBook = computed(() => {
    if (activeModalBookId.value == null) return null
    return booksById.value[String(activeModalBookId.value)] || null
  })

  function findParentCategory(nameOrId) {
    return (
      parentCategories.value.find(
        (p) => p.name === nameOrId || String(p.id) === String(nameOrId),
      ) || null
    )
  }

  function findSubcategory(nameOrId) {
    for (const parent of parentCategories.value) {
      const child = (parent.children || []).find(
        (c) => c.name === nameOrId || String(c.id) === String(nameOrId),
      )
      if (child) return { parent, child }
    }
    return null
  }

  function bookMatchesCategory(book, categoryName) {
    if (!categoryName || categoryName === 'الكل') return true
    if (categoryName === 'المحفوظة') return isWishlisted(book.id)

    const parent = findParentCategory(categoryName)
    if (parent) {
      const childIds = (parent.children || []).map((c) => Number(c.id))
      return (
        Number(book.category_id) === Number(parent.id) ||
        Number(book.parent_category_id) === Number(parent.id) ||
        childIds.includes(Number(book.category_id)) ||
        book.parent_category_name === parent.name ||
        book.category === parent.name
      )
    }

    const sub = findSubcategory(categoryName)
    if (sub) {
      return Number(book.category_id) === Number(sub.child.id) || book.category === sub.child.name
    }

    return book.category === categoryName
  }

  function isWishlisted(bookId) {
    return wishlist.value.includes(bookId)
  }

  function toggleWishlist(bookId) {
    if (wishlist.value.includes(bookId)) {
      wishlist.value = wishlist.value.filter((id) => id !== bookId)
    } else {
      wishlist.value = [...wishlist.value, bookId]
    }
    safeStorageSet(WISHLIST_KEY, wishlist.value)
    return isWishlisted(bookId)
  }

  function openBookModal(bookId) {
    activeModalBookId.value = bookId
    if (bookId != null && !booksById.value[String(bookId)]) {
      fetchBookById(bookId)
    }
  }

  function closeBookModal() {
    activeModalBookId.value = null
  }

  function categoryRoute(catOrId, subOrId = '') {
    if (!catOrId || catOrId === 'الكل' || catOrId === 'all') {
      return { name: 'category' }
    }
    if (catOrId === 'المحفوظة' || catOrId === 'saved') {
      return { name: 'category', params: { id: 'saved' } }
    }
    const parent = findParentCategory(catOrId)
    if (parent) {
      const sub = subOrId ? findSubcategory(subOrId) : null
      return {
        name: 'category',
        params: {
          id: String(parent.id),
          ...(sub ? { subId: String(sub.child.id) } : {}),
        },
      }
    }
    if (/^\d+$/.test(String(catOrId))) {
      return {
        name: 'category',
        params: {
          id: String(catOrId),
          ...(subOrId ? { subId: String(subOrId) } : {}),
        },
      }
    }
    return { name: 'category', query: { cat: catOrId } }
  }

  return {
    books,
    booksById,
    parentCategories,
    categoriesMeta,
    categoriesLoading,
    categories,
    wishlist,
    loading,
    activeModalBookId,
    activeModalBook,
    availableYears,
    availablePublishers,
    availableAuthors,
    totalBooksCount,
    totalCategoriesCount,
    facetsLoaded,
    initCatalog,
    fetchBooks,
    fetchFacets,
    fetchCategoriesPage,
    loadMoreCategories,
    ensureCategoryLoaded,
    registerBooks,
    fetchBookById,
    hydrateBooksByIds,
    findParentCategory,
    findSubcategory,
    bookMatchesCategory,
    isWishlisted,
    toggleWishlist,
    openBookModal,
    closeBookModal,
    categoryRoute,
  }
})
