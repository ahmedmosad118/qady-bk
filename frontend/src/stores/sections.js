import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { apiRequest } from '@/services/apiClient'

export const DEFAULT_STORE_SECTIONS = [
  {
    id: 'top_bar',
    type: 'top_bar',
    is_visible: true,
    is_custom: false,
    data: {
      phone: '01229619599',
      is_animated: false,
      items: [
        { icon: 'truck', text: 'توصيل سريع لجميع محافظات مصر' },
        { icon: 'pin', text: '29 شارع عبد الخالق ثروت، وسط البلد' },
      ],
    },
  },
]

export const useSectionsStore = defineStore('sections', () => {
  const sections = ref(DEFAULT_STORE_SECTIONS)
  const homeSections = ref([])
  const loaded = ref(false)
  const homeSectionsLoaded = ref(false)
  let pendingFetch = null
  let pendingHomeFetch = null

  const topBarSection = computed(() =>
    sections.value.find((s) => s.type === 'top_bar') || null,
  )

  async function fetchSections() {
    if (loaded.value) return
    if (pendingFetch) return pendingFetch
    pendingFetch = (async () => {
      try {
        const res = await apiRequest('/store/sections', { timeoutMs: 5000 })
        if (Array.isArray(res?.data) && res.data.length > 0) {
          sections.value = res.data
        }
        loaded.value = true
      } catch {
        // Keep default top bar
      } finally {
        pendingFetch = null
      }
    })()
    return pendingFetch
  }

  async function fetchHomeSections() {
    if (homeSectionsLoaded.value) return
    if (pendingHomeFetch) return pendingHomeFetch
    pendingHomeFetch = (async () => {
      try {
        const res = await apiRequest('/store/home-sections', { timeoutMs: 6000 })
        if (Array.isArray(res?.data)) {
          homeSections.value = res.data
        }
      } catch {
        // Keep empty list so HomeView shows clean default modular layout
      } finally {
        homeSectionsLoaded.value = true
        pendingHomeFetch = null
      }
    })()
    return pendingHomeFetch
  }

  return {
    sections,
    homeSections,
    homeSectionsLoaded,
    topBarSection,
    fetchSections,
    fetchHomeSections,
  }
})
