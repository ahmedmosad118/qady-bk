<script setup>
import { onMounted } from 'vue'
import BookQuickViewModal from '@/components/BookQuickViewModal.vue'
import CartDrawer from '@/components/CartDrawer.vue'
import CheckoutModal from '@/components/CheckoutModal.vue'
import ToastNotification from '@/components/ToastNotification.vue'
import { useAuthStore } from '@/stores/auth'
import { useCatalogStore } from '@/stores/catalog'
import { useUiStore } from '@/stores/ui'
import ComingSoonView from '@/views/ComingSoonView.vue'

const isProduction = String(import.meta.env.VITE_IS_PRODUCTION ?? 'true').toLowerCase() === 'true'

const ui = useUiStore()
const catalog = useCatalogStore()
const auth = useAuthStore()

onMounted(() => {
  ui.initTheme()
  if (!isProduction) return
  auth.initializeSession()
  catalog.fetchBooks()
})
</script>

<template>
  <ComingSoonView v-if="!isProduction" />
  <template v-else>
    <RouterView />
    <BookQuickViewModal />
    <CartDrawer />
    <CheckoutModal />
    <ToastNotification />
  </template>
</template>
