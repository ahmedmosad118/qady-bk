import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { apiRequest } from '@/services/apiClient'

export const DEFAULT_PRICING_CURRENCY_NOTE =
  'جميع الأسعار المعروضة على الموقع بالجنيه المصري (EGP) وتشمل الضرائب المقررة.'

export const DEFAULT_CONTACT_INFO = {
  email: 'info@daralqadi.com',
  phone: '01229619599',
  whatsapp: '201229619599',
  address: '29 شارع عبد الخالق ثروت – وسط البلد – القاهرة، مصر',
  working_hours: 'السبت – الخميس: 9:30 صباحاً حتى 9:30 مساءً',
  map_url: '',
}

export const usePagesStore = defineStore('pages', () => {
  const pages = ref([])
  const pagesBySlug = ref({})
  const contact = ref({ ...DEFAULT_CONTACT_INFO })
  const pricingCurrencyNote = ref(DEFAULT_PRICING_CURRENCY_NOTE)
  const loaded = ref(false)
  let pendingFetch = null

  const publishedPages = computed(() =>
    pages.value.filter((page) => page && page.is_published !== false),
  )

  async function fetchPages(force = false) {
    if (loaded.value && !force) return
    if (pendingFetch && !force) return pendingFetch

    pendingFetch = (async () => {
      try {
        const res = await apiRequest('/store/pages', { timeoutMs: 6000 })
        const data = res?.data || {}

        if (typeof data.pricing_currency_note === 'string') {
          pricingCurrencyNote.value = data.pricing_currency_note
        }
        if (data.contact && typeof data.contact === 'object') {
          contact.value = { ...DEFAULT_CONTACT_INFO, ...data.contact }
        }
        if (Array.isArray(data.pages)) {
          pages.value = data.pages
          const map = {}
          for (const page of data.pages) {
            if (page?.slug) {
              map[page.slug] = page
            }
          }
          pagesBySlug.value = map
        }
        loaded.value = true
      } catch {
        // Keep safe defaults if API is temporarily unreachable
      } finally {
        pendingFetch = null
      }
    })()

    return pendingFetch
  }

  async function fetchPage(slug) {
    try {
      const res = await apiRequest(`/store/pages/${encodeURIComponent(slug)}`, { timeoutMs: 6000 })
      const page = res?.data || null
      if (page?.slug) {
        pagesBySlug.value = { ...pagesBySlug.value, [page.slug]: page }
        if (page.contact && typeof page.contact === 'object') {
          contact.value = { ...DEFAULT_CONTACT_INFO, ...page.contact }
        }
        if (typeof page.pricing_currency_note === 'string') {
          pricingCurrencyNote.value = page.pricing_currency_note
        }
      }
      return page
    } catch {
      return null
    }
  }

  return {
    pages,
    pagesBySlug,
    publishedPages,
    contact,
    pricingCurrencyNote,
    loaded,
    fetchPages,
    fetchPage,
  }
})
