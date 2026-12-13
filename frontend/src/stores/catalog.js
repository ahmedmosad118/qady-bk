import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { bookService } from '@/services/bookService'
import { safeStorageGet, safeStorageSet } from '@/utils/security'

const WISHLIST_KEY = 'qady_vue_wishlist_v1'

export const useCatalogStore = defineStore('catalog', () => {
  const books = ref([])
  const parentCategories = ref([])
  const wishlist = ref(safeStorageGet(WISHLIST_KEY, []))
  const loading = ref(false)
  const activeModalBookId = ref(null)

  let activeAbort = null

  async function fetchBooks() {
    if (activeAbort) activeAbort.abort()
    activeAbort = new AbortController()
    loading.value = true
    try {
      const res = await bookService.listCatalog(activeAbort.signal)
      books.value = res.books || []
      parentCategories.value = res.parentCategories || []
    } catch (err) {
      if (err?.name !== 'AbortError') {
        books.value = []
        parentCategories.value = []
      }
    } finally {
      loading.value = false
    }
  }

  const categories = computed(() => [
    'الكل',
    ...parentCategories.value.map((p) => p.name),
    'المحفوظة',
  ])

  const availableYears = computed(() =>
    [...new Set(books.value.map((b) => b.year).filter(Boolean))].sort((a, b) => b - a),
  )

  const availablePublishers = computed(() =>
    [...new Set(books.value.map((b) => b.publisher).filter(Boolean))],
  )

  const activeModalBook = computed(
    () => books.value.find((b) => String(b.id) === String(activeModalBookId.value)) || null,
  )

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
    return { name: 'category', query: { cat: catOrId } }
  }

  return {
    books,
    parentCategories,
    categories,
    wishlist,
    loading,
    activeModalBookId,
    activeModalBook,
    availableYears,
    availablePublishers,
    fetchBooks,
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
