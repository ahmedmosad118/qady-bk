import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { authService } from '@/services/authService'

/**
 * Auth store: holds authenticated customer and available unused coupons in memory.
 * Never trusts localStorage or client-side session flags.
 */
export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const availableCoupons = ref([])
  const initialized = ref(false)
  const isAuthenticated = computed(() => Boolean(user.value && user.value.id))

  const initials = computed(() => {
    const name = user.value?.name || 'ق'
    const parts = name.trim().split(/\s+/)
    if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase()
    return (parts[0][0] || 'ق').toUpperCase()
  })

  async function initializeSession() {
    if (initialized.value) return
    const result = await authService.fetchCurrentUser()
    user.value = result?.user || null
    availableCoupons.value = result?.availableCoupons || []
    initialized.value = true
  }

  async function refreshProfile() {
    try {
      const result = await authService.fetchCurrentUser({ preserveTokenOnError: true })
      if (result?.user) {
        user.value = result.user
        availableCoupons.value = result.availableCoupons || []
      } else {
        user.value = null
        availableCoupons.value = []
      }
    } catch {
      // Keep existing in-memory session on transient network/server errors
    }
    return user.value
  }

  async function login(credentials) {
    const result = await authService.login(credentials)
    user.value = result.user
    availableCoupons.value = result.availableCoupons || []
    return result.user
  }

  async function register(payload) {
    const result = await authService.register(payload)
    user.value = result.user
    availableCoupons.value = result.availableCoupons || []
    return result.user
  }

  async function updateProfile(payload) {
    const result = await authService.updateProfile(payload)
    if (result?.user) {
      user.value = result.user
    }
    if (Array.isArray(result?.availableCoupons)) {
      availableCoupons.value = result.availableCoupons
    }
    return user.value
  }

  async function changePassword(payload) {
    const result = await authService.changePassword(payload)
    if (result?.user) {
      user.value = result.user
    }
    if (Array.isArray(result?.availableCoupons)) {
      availableCoupons.value = result.availableCoupons
    }
    return result
  }

  async function refreshAddresses() {
    const list = await authService.getAddresses()
    if (user.value) {
      user.value = { ...user.value, addresses: list }
    }
    return list
  }

  async function addAddress(payload) {
    const created = await authService.addAddress(payload)
    await refreshAddresses()
    return created
  }

  async function setDefaultAddress(addressId) {
    const updated = await authService.setDefaultAddress(addressId)
    await refreshAddresses()
    return updated
  }

  async function deleteAddress(addressId) {
    await authService.deleteAddress(addressId)
    await refreshAddresses()
  }

  async function logout() {
    await authService.logout()
    user.value = null
    availableCoupons.value = []
  }

  return {
    user,
    availableCoupons,
    initialized,
    isAuthenticated,
    initials,
    initializeSession,
    refreshProfile,
    login,
    register,
    updateProfile,
    changePassword,
    refreshAddresses,
    addAddress,
    setDefaultAddress,
    deleteAddress,
    logout,
  }
})
