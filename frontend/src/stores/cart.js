import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { safeStorageGet, safeStorageSet } from '@/utils/security'
import { useCatalogStore } from './catalog'

const CART_KEY = 'qady_vue_cart_v1'
export const SHIPPING_FEE = 65

export const useCartStore = defineStore('cart', () => {
  const items = ref(safeStorageGet(CART_KEY, []))
  const drawerOpen = ref(false)
  const checkoutOpen = ref(false)

  const catalog = useCatalogStore()

  const detailedItems = computed(() =>
    items.value
      .map((entry) => {
        const book = catalog.booksById[String(entry.id)]
        if (!book) return null
        return { ...book, qty: entry.qty }
      })
      .filter(Boolean),
  )

  const totalCount = computed(() =>
    items.value.reduce((sum, entry) => sum + (Number(entry.qty) || 0), 0),
  )

  async function hydrateCartItems() {
    if (items.value.length === 0) return
    const ids = items.value.map((entry) => entry.id)
    const { resolvedIds, resolved } = await catalog.hydrateBooksByIds(ids)
    if (resolved && resolvedIds) {
      const cleaned = items.value.filter((entry) => resolvedIds.has(String(entry.id)))
      if (cleaned.length !== items.value.length) {
        items.value = cleaned
        persist()
      }
    }
  }

  const subtotal = computed(() =>
    detailedItems.value.reduce((sum, item) => sum + item.price * item.qty, 0),
  )

  const shipping = computed(() => {
    if (subtotal.value === 0) return 0
    return SHIPPING_FEE
  })

  const total = computed(() => subtotal.value + shipping.value)

  function persist() {
    safeStorageSet(CART_KEY, items.value)
  }

  function addItem(bookId) {
    const existing = items.value.find((i) => String(i.id) === String(bookId))
    if (existing) {
      existing.qty += 1
    } else {
      items.value.push({ id: bookId, qty: 1 })
    }
    persist()
    if (!catalog.booksById[String(bookId)]) {
      catalog.hydrateBooksByIds([bookId])
    }
  }

  function updateQty(bookId, delta) {
    const idx = items.value.findIndex((i) => String(i.id) === String(bookId))
    if (idx === -1) return
    items.value[idx].qty += delta
    if (items.value[idx].qty <= 0) {
      items.value.splice(idx, 1)
    }
    persist()
  }

  function removeItem(bookId) {
    items.value = items.value.filter((i) => String(i.id) !== String(bookId))
    persist()
  }

  function clearCart() {
    items.value = []
    persist()
  }

  function formatPrice(amount) {
    return `${Number(amount || 0).toLocaleString('en-US')} ج.م`
  }

  return {
    items,
    drawerOpen,
    checkoutOpen,
    detailedItems,
    totalCount,
    subtotal,
    shipping,
    total,
    hydrateCartItems,
    addItem,
    updateQty,
    removeItem,
    clearCart,
    formatPrice,
  }
})
