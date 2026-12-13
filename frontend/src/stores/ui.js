import { defineStore } from 'pinia'
import { ref } from 'vue'
import { safeStorageGet, safeStorageSet } from '@/utils/security'

const THEME_KEY = 'qady_theme_mode'

export const useUiStore = defineStore('ui', () => {
  const theme = ref(safeStorageGet(THEME_KEY, 'light') === 'dark' ? 'dark' : 'light')
  const toastMessage = ref('')
  const toastVisible = ref(false)
  let toastTimer = null

  function applyTheme(mode) {
    theme.value = mode === 'dark' ? 'dark' : 'light'
    document.documentElement.setAttribute('data-mode', theme.value)
    safeStorageSet(THEME_KEY, theme.value)
  }

  function toggleTheme() {
    applyTheme(theme.value === 'dark' ? 'light' : 'dark')
  }

  function initTheme() {
    applyTheme(theme.value)
  }

  function showToast(msg) {
    toastMessage.value = msg
    toastVisible.value = true
    if (toastTimer) clearTimeout(toastTimer)
    toastTimer = setTimeout(() => {
      toastVisible.value = false
    }, 3200)
  }

  return {
    theme,
    toastMessage,
    toastVisible,
    toggleTheme,
    initTheme,
    showToast,
  }
})
