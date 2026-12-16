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
  async getCatalogFilters({ categoryId = 0, signal } = {}) {
    if (HAS_API) {
      try {
        const params = new URLSearchParams()
        if (categoryId > 0) params.set('category_id', String(categoryId))
        const qs = params.toString()
        const res = await apiRequest(qs ? `/store/filters?${qs}` : '/store/filters', { signal })
        const data = res?.data || {}
        return {
          years: Array.isArray(data.years) ? data.years : [],
          publishers: Array.isArray(data.publishers) ? data.publishers : [],
          authors: Array.isArray(data.authors) ? data.authors : [],
          total_books: Number(data.total_books || 0),
          total_categories: Number(data.total_categories || 0),
        }
      } catch (err) {
        if (err?.name === 'AbortError') throw err
      }
    }

    const fallback = buildFallbackHierarchy()
    return {
      years: [...new Set(fallback.books.map((b) => b.year).filter(Boolean))].sort((a, b) => b - a),
      publishers: [...new Set(fallback.books.map((b) => b.publisher).filter(Boolean))].sort(),
      authors: [...new Set(fallback.books.map((b) => b.author).filter(Boolean))].sort(),
      total_books: fallback.books.length,
      total_categories: fallback.parentCategories.length,
    }
  },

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

  async listCategoriesPage({ page = 1, perPage = 12, search = '', signal } = {}) {
    if (HAS_API) {
      try {
        const params = new URLSearchParams({
          page: String(page),
          per_page: String(perPage),
        })
        if (search && search.trim()) params.set('search', search.trim())
        const res = await apiRequest(`/store/categories?${params.toString()}`, { signal })
        return {
          items: Array.isArray(res?.data) ? res.data : [],
          meta: res?.meta || null,
        }
      } catch (err) {
        if (err?.name === 'AbortError') throw err
      }
    }
    const q = search.trim().toLowerCase()
    const fallback = buildFallbackHierarchy().parentCategories.filter((c) =>
      q ? c.name.toLowerCase().includes(q) : true,
    )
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

  async getCategoryById(id, signal) {
    if (!id) return null
    if (HAS_API) {
      try {
        const res = await apiRequest(`/store/categories/${encodeURIComponent(id)}`, { signal })
        return res?.data || null
      } catch (err) {
        if (err?.name === 'AbortError') throw err
        return null
      }
    }
    return buildFallbackHierarchy().parentCategories.find((c) => String(c.id) === String(id)) || null
  },

  async listBooksPage({
    page = 1,
    perPage = 12,
    categoryId = 0,
    search = '',
    year = '',
    publisher = '',
    author = '',
    sort = 'most_demanded',
    ids = null,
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
        if (author && author !== 'all') params.set('author', author)
        if (Array.isArray(ids)) {
          params.set('ids', ids.join(','))
        }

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

  async getBookById(id, signal) {
    if (!id) return null
    if (HAS_API) {
      try {
        const res = await apiRequest(`/store/books/${encodeURIComponent(id)}`, { signal })
        return res?.data || null
      } catch (err) {
        if (err?.name === 'AbortError') throw err
        return null
      }
    }
    const fallback = buildFallbackHierarchy().books
    const found = fallback.find((b) => String(b.id) === String(id)) || null
    if (!found) return null
    return {
      ...found,
      author_books_count: fallback.filter((b) => b.author === found.author).length,
    }
  },

  async getBooksByIds(ids, signal) {
    const cleanIds = [...new Set((ids || []).map((id) => Number(id)).filter((id) => Number.isInteger(id) && id > 0))]
    if (cleanIds.length === 0) return { items: [], resolved: true }

    if (HAS_API) {
      try {
        const params = new URLSearchParams({
          ids: cleanIds.join(','),
          page: '1',
          per_page: String(Math.min(100, cleanIds.length)),
        })
        const res = await apiRequest(`/store/books?${params.toString()}`, { signal })
        return {
          items: Array.isArray(res?.data) ? res.data : [],
          resolved: true,
        }
      } catch (err) {
        if (err?.name === 'AbortError') throw err
        return { items: [], resolved: false }
      }
    }

    const fallback = buildFallbackHierarchy().books
    const idSet = new Set(cleanIds.map(String))
    return {
      items: fallback.filter((b) => idSet.has(String(b.id))),
      resolved: true,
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
