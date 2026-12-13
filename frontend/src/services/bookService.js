import { DEFAULT_BOOKS, DEFAULT_CATEGORIES } from '@/data/defaultBooks'
import { apiRequest } from './apiClient'

const HAS_API = Boolean(import.meta.env?.VITE_API_BASE_URL)

function buildFallbackHierarchy() {
  const parents = DEFAULT_CATEGORIES.filter((c) => c !== 'الكل' && c !== 'المحفوظة').map((name, idx) => ({
    id: idx + 1,
    name,
    parent_id: null,
    books_count: DEFAULT_BOOKS.filter((b) => b.category === name).length,
    children: [],
  }))
  return {
    books: DEFAULT_BOOKS.map((b) => ({
      ...b,
      available_qty: b.inStock ? 10 : 0,
      in_stock: Boolean(b.inStock),
      parent_category_name: b.category,
    })),
    parentCategories: parents,
  }
}

export const bookService = {
  async listCatalog(signal) {
    if (HAS_API) {
      try {
        const [catsRes, booksRes] = await Promise.all([
          apiRequest('/store/categories', { signal }),
          apiRequest('/store/books', { signal }),
        ])
        const parentCategories = Array.isArray(catsRes?.data) ? catsRes.data : []
        const books = Array.isArray(booksRes?.data) ? booksRes.data : []
        return { books, parentCategories }
      } catch (err) {
        if (err?.name === 'AbortError') throw err
      }
    }
    return buildFallbackHierarchy()
  },

  async listCategoriesPage({ page = 1, perPage = 12, signal } = {}) {
    if (HAS_API) {
      try {
        const params = new URLSearchParams({
          page: String(page),
          per_page: String(perPage),
        })
        const res = await apiRequest(`/store/categories?${params.toString()}`, { signal })
        return {
          items: Array.isArray(res?.data) ? res.data : [],
          meta: res?.meta || null,
        }
      } catch (err) {
        if (err?.name === 'AbortError') throw err
      }
    }
    const fallback = buildFallbackHierarchy().parentCategories
    const start = (Math.max(1, page) - 1) * perPage
    const items = fallback.slice(start, start + perPage)
    return {
      items,
      meta: {
        current_page: page,
        last_page: Math.max(1, Math.ceil(fallback.length / perPage)),
        per_page: perPage,
        total: fallback.length,
        has_more: start + perPage < fallback.length,
      },
    }
  },

  async listBooksPage({
    page = 1,
    perPage = 12,
    categoryId = 0,
    search = '',
    year = '',
    publisher = '',
    sort = 'featured',
    signal,
  } = {}) {
    if (HAS_API) {
      try {
        const params = new URLSearchParams({
          page: String(page),
          per_page: String(perPage),
          sort,
        })
        if (categoryId > 0) params.set('category_id', String(categoryId))
        if (search) params.set('search', search)
        if (year && year !== 'all') params.set('year', String(year))
        if (publisher && publisher !== 'all') params.set('publisher', publisher)

        const res = await apiRequest(`/store/books?${params.toString()}`, { signal })
        return {
          items: Array.isArray(res?.data) ? res.data : [],
          meta: res?.meta || null,
        }
      } catch (err) {
        if (err?.name === 'AbortError') throw err
      }
    }
    const fallback = buildFallbackHierarchy().books
    const start = (Math.max(1, page) - 1) * perPage
    const items = fallback.slice(start, start + perPage)
    return {
      items,
      meta: {
        current_page: page,
        last_page: Math.max(1, Math.ceil(fallback.length / perPage)),
        per_page: perPage,
        total: fallback.length,
        has_more: start + perPage < fallback.length,
      },
    }
  },

  async getRelatedBooks(bookId, signal) {
    if (!bookId) return []
    if (HAS_API) {
      try {
        const res = await apiRequest(`/store/books/${encodeURIComponent(bookId)}/related`, { signal })
        return Array.isArray(res?.data) ? res.data : []
      } catch (err) {
        if (err?.name === 'AbortError') throw err
        return []
      }
    }
    return []
  },
}
