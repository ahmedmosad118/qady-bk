<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import BookQuickViewModal from '@/components/BookQuickViewModal.vue'
import CartDrawer from '@/components/CartDrawer.vue'
import CheckoutModal from '@/components/CheckoutModal.vue'
import ToastNotification from '@/components/ToastNotification.vue'
import { apiRequest } from '@/services/apiClient'
import { useAuthStore } from '@/stores/auth'
import { useCartStore } from '@/stores/cart'
import { useCatalogStore } from '@/stores/catalog'
import { useSectionsStore } from '@/stores/sections'
import { useUiStore } from '@/stores/ui'
import ComingSoonView from '@/views/ComingSoonView.vue'

const ui = useUiStore()
const catalog = useCatalogStore()
const cart = useCartStore()
const auth = useAuthStore()
const sectionsStore = useSectionsStore()

const statusReady = ref(false)
const storeStatus = reactive({
  mode: 'live',
  message: '',
})

const isBlockedMode = computed(
  () => storeStatus.mode === 'coming_soon' || storeStatus.mode === 'maintenance',
)

watch(
  () => sectionsStore.homeSections,
  (list) => {
    if (!Array.isArray(list)) return
    for (const section of list) {
      if (Array.isArray(section?.products) && section.products.length > 0) {
        catalog.registerBooks(section.products)
      }
    }
  },
  { immediate: true },
)

onMounted(async () => {
  ui.initTheme()

  try {
    const res = await apiRequest('/store/status', { timeoutMs: 5000 })
    const data = res?.data || {}
    if (data.mode === 'coming_soon' || data.mode === 'maintenance' || data.mode === 'live') {
      storeStatus.mode = data.mode
      storeStatus.message = data.message || ''
    }
  } catch {
    // Fallback to live mode if status endpoint is unreachable
  } finally {
    statusReady.value = true
  }

  if (!isBlockedMode.value) {
    auth.initializeSession()
    catalog.initCatalog()
    cart.hydrateCartItems()
    sectionsStore.fetchSections()
    sectionsStore.fetchHomeSections()
  }
})
</script>

<template>
  <div v-if="!statusReady" class="min-h-screen bg-[var(--paper)]" aria-busy="true" />
  <ComingSoonView
    v-else-if="isBlockedMode"
    :mode="storeStatus.mode"
    :message="storeStatus.message"
  />
  <template v-else>
    <RouterView />
    <BookQuickViewModal />
    <CartDrawer />
    <CheckoutModal />
    <ToastNotification />
  </template>
</template>
