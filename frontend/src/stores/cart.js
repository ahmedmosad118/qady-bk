import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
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
        const book = catalog.books.find((b) => b.id === entry.id)
        if (!book) return null
        return { ...book, qty: entry.qty }
      })
      .filter(Boolean),
  )

  const totalCount = computed(() =>
    detailedItems.value.reduce((sum, item) => sum + (Number(item.qty) || 0), 0),
  )

  watch(
    () => [catalog.loading, catalog.books.length],
    ([loading, count]) => {
      if (!loading && count > 0 && items.value.length > 0) {
        const validIds = new Set(catalog.books.map((b) => String(b.id)))
        const cleaned = items.value.filter((entry) => validIds.has(String(entry.id)))
        if (cleaned.length !== items.value.length) {
          items.value = cleaned
          persist()
        }
      }
    },
    { immediate: true },
  )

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
    const existing = items.value.find((i) => i.id === bookId)
    if (existing) {
      existing.qty += 1
    } else {
      items.value.push({ id: bookId, qty: 1 })
    }
    persist()
  }

  function updateQty(bookId, delta) {
    const idx = items.value.findIndex((i) => i.id === bookId)
    if (idx === -1) return
    items.value[idx].qty += delta
    if (items.value[idx].qty <= 0) {
      items.value.splice(idx, 1)
    }
    persist()
  }

  function removeItem(bookId) {
    items.value = items.value.filter((i) => i.id !== bookId)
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
    addItem,
    updateQty,
    removeItem,
    clearCart,
    formatPrice,
  }
})
