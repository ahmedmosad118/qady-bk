<script setup>
import { onMounted } from 'vue'
import BookQuickViewModal from '@/components/BookQuickViewModal.vue'
import CartDrawer from '@/components/CartDrawer.vue'
import CheckoutModal from '@/components/CheckoutModal.vue'
import ToastNotification from '@/components/ToastNotification.vue'
import { useAuthStore } from '@/stores/auth'
import { useCatalogStore } from '@/stores/catalog'
import { useUiStore } from '@/stores/ui'

const ui = useUiStore()
const catalog = useCatalogStore()
const auth = useAuthStore()

onMounted(() => {
  ui.initTheme()
  auth.initializeSession()
  catalog.fetchBooks()
})
</script>

<template>
  <RouterView />
  <BookQuickViewModal />
  <CartDrawer />
  <CheckoutModal />
  <ToastNotification />
</template>
