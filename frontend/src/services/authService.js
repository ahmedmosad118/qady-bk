import {
  isValidEmail,
  isValidPassword,
  isValidPhone,
  safeStorageRemove,
  sanitizeText,
} from '@/utils/security'
import { apiRequest, clearAuthToken, getAuthToken, resolveApiConfig, setAuthToken } from './apiClient'

const LEGACY_KEYS = ['qady_vue_session_v1', 'qady_vue_users_v1', 'qady_auth_user_v1', 'qady_auth_users_v1']

function isApiConfigured() {
  return Boolean(resolveApiConfig().baseUrl)
}

function purgeLegacyAuthStorage() {
  if (typeof window === 'undefined') return
  for (const key of LEGACY_KEYS) {
    safeStorageRemove(key)
  }
}

function toPublicUser(user) {
  if (!user || typeof user !== 'object') return null
  return {
    id: sanitizeText(String(user.id || ''), 64),
    name: sanitizeText(user.name, 100),
    email: sanitizeText(user.email || '', 120),
    phone: sanitizeText(user.phone || '', 24),
    is_from_website: Boolean(user.is_from_website),
    addresses: Array.isArray(user.addresses) ? user.addresses : [],
  }
}

function serviceUnavailableError() {
  const err = new Error('خدمة الحسابات غير متصلة بالخادم حالياً. يرجى المحاولة لاحقاً.')
  err.code = 'SERVICE_UNAVAILABLE'
  return err
}

export const authService = {
  /**
   * Purge any legacy plaintext credentials/sessions from browser storage.
   */
  purgeLegacyAuthStorage,

  async fetchCurrentUser({ preserveTokenOnError = false } = {}) {
    purgeLegacyAuthStorage()
    if (!isApiConfigured() || !getAuthToken()) {
      return { user: null, availableCoupons: [] }
    }
    try {
      const res = await apiRequest('/store/auth/me')
      return {
        user: toPublicUser(res?.data?.customer || res?.user || null),
        availableCoupons: Array.isArray(res?.data?.available_coupons) ? res.data.available_coupons : [],
      }
    } catch (err) {
      if (preserveTokenOnError && err?.status !== 401) {
        throw err
      }
      clearAuthToken()
      return { user: null, availableCoupons: [] }
    }
  },

  async login({ identifier, password }) {
    purgeLegacyAuthStorage()
    const cleanId = sanitizeText(identifier, 120).trim()
    if (!cleanId || !password) {
      throw new Error('يرجى إدخال البريد الإلكتروني أو رقم الهاتف وكلمة المرور.')
    }
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }

    const body = isValidEmail(cleanId)
      ? { email: cleanId.toLowerCase(), password }
      : { phone: cleanId, password }

    const res = await apiRequest('/store/auth/login', {
      method: 'POST',
      body,
    })

    if (res?.data?.token) {
      setAuthToken(res.data.token)
    }

    return {
      user: toPublicUser(res?.data?.customer || res?.user),
      availableCoupons: Array.isArray(res?.data?.available_coupons) ? res.data.available_coupons : [],
    }
  },

  async register({ name, email, phone, password, password_confirmation }) {
    purgeLegacyAuthStorage()
    const cleanName = sanitizeText(name, 100)
    const cleanEmail = sanitizeText(email, 120).toLowerCase()
    const cleanPhone = sanitizeText(phone, 24)

    if (cleanName.length < 2 || !isValidEmail(cleanEmail) || !isValidPhone(cleanPhone)) {
      throw new Error('يرجى إدخال الاسم والبريد الإلكتروني ورقم الهاتف بشكل صحيح.')
    }
    if (!isValidPassword(password, 8)) {
      throw new Error('كلمة المرور يجب أن تكون 8 أحرف على الأقل.')
    }
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }

    const res = await apiRequest('/store/auth/register', {
      method: 'POST',
      body: {
        name: cleanName,
        email: cleanEmail,
        phone: cleanPhone,
        password,
        password_confirmation: password_confirmation ?? password,
      },
    })

    if (res?.data?.token) {
      setAuthToken(res.data.token)
    }

    return {
      user: toPublicUser(res?.data?.customer || res?.user),
      availableCoupons: Array.isArray(res?.data?.available_coupons) ? res.data.available_coupons : [],
    }
  },

  async updateProfile(payload) {
    const clean = toPublicUser(payload)
    if (!clean || clean.name.length < 2 || (clean.email && !isValidEmail(clean.email)) || (clean.phone && !isValidPhone(clean.phone))) {
      throw new Error('يرجى التأكد من صحة الاسم والبريد الإلكتروني ورقم الهاتف.')
    }
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }
    const res = await apiRequest('/store/auth/profile', {
      method: 'PUT',
      body: {
        name: clean.name,
        email: clean.email || null,
        phone: clean.phone || null,
      },
    })
    return {
      user: toPublicUser(res?.data?.customer || res?.user || clean),
      availableCoupons: Array.isArray(res?.data?.available_coupons) ? res.data.available_coupons : null,
    }
  },

  async changePassword({ currentPassword, newPassword, confirmPassword }) {
    if (!currentPassword || !isValidPassword(newPassword, 8)) {
      throw new Error('كلمة المرور يجب أن تكون 8 أحرف على الأقل.')
    }
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }
    const res = await apiRequest('/store/auth/change-password', {
      method: 'POST',
      body: {
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword ?? newPassword,
      },
    })
    return {
      user: toPublicUser(res?.data?.customer || null),
      availableCoupons: Array.isArray(res?.data?.available_coupons) ? res.data.available_coupons : null,
    }
  },

  async logout() {
    purgeLegacyAuthStorage()
    try {
      if (isApiConfigured() && getAuthToken()) {
        await apiRequest('/store/auth/logout', { method: 'POST' })
      }
    } finally {
      clearAuthToken()
    }
  },

  async getGovernorates() {
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }
    const res = await apiRequest('/store/governorates')
    return Array.isArray(res?.data) ? res.data : []
  },

  async getAddresses() {
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }
    const res = await apiRequest('/store/addresses')
    return Array.isArray(res?.data) ? res.data : []
  },

  async addAddress(payload) {
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }
    const res = await apiRequest('/store/addresses', { method: 'POST', body: payload })
    return res?.data || null
  },

  async updateAddress(addressId, payload) {
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }
    const res = await apiRequest(`/store/addresses/${addressId}`, { method: 'PUT', body: payload })
    return res?.data || null
  },

  async setDefaultAddress(addressId) {
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }
    const res = await apiRequest(`/store/addresses/${addressId}/default`, { method: 'PATCH' })
    return res?.data || null
  },

  async deleteAddress(addressId) {
    if (!isApiConfigured()) {
      throw serviceUnavailableError()
    }
    return apiRequest(`/store/addresses/${addressId}`, { method: 'DELETE' })
  },
}
