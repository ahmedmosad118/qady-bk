import { getCookieValue, safeParseJson } from '@/utils/security'

const DEFAULT_TIMEOUT_MS = 12000
const TOKEN_STORAGE_KEY = 'qady_store_token_v1'

let memoryToken = null

export function resolveApiConfig() {
  const env = import.meta.env || {}
  const isProduction = String(env.VITE_IS_PRODUCTION ?? 'true').toLowerCase() === 'true'
  const rawUrl = isProduction
    ? (env.VITE_API_BASE_URL || '')
    : (env.VITE_DEV_API_BASE_URL || env.VITE_API_BASE_URL || '')

  return {
    isProduction,
    baseUrl: String(rawUrl).replace(/\/+$/, ''),
  }
}

export function getAuthToken() {
  if (memoryToken) return memoryToken
  try {
    if (typeof window !== 'undefined' && window.sessionStorage) {
      return window.sessionStorage.getItem(TOKEN_STORAGE_KEY) || null
    }
  } catch {
    // Ignore storage errors
  }
  return null
}

export function setAuthToken(token) {
  memoryToken = token || null
  try {
    if (typeof window !== 'undefined' && window.sessionStorage) {
      if (token) {
        window.sessionStorage.setItem(TOKEN_STORAGE_KEY, token)
      } else {
        window.sessionStorage.removeItem(TOKEN_STORAGE_KEY)
      }
    }
  } catch {
    // Ignore storage errors
  }
}

export function clearAuthToken() {
  setAuthToken(null)
}

/**
 * Hardened HTTP client for Laravel Sanctum REST API integration.
 * - Resolves base URL based on VITE_IS_PRODUCTION (true -> VITE_API_BASE_URL, false -> VITE_DEV_API_BASE_URL)
 * - Attaches Authorization: Bearer <token> when authenticated
 * - Enforces AbortController timeouts & supports caller signal cancellation
 * - Uses prototype-pollution-safe JSON parsing
 */
export async function apiRequest(endpoint, options = {}) {
  const { baseUrl } = resolveApiConfig()
  if (!baseUrl) {
    throw new Error('API_NOT_CONFIGURED')
  }

  const url = `${baseUrl}${endpoint.startsWith('/') ? endpoint : `/${endpoint}`}`
  const method = (options.method || 'GET').toUpperCase()
  const controller = new AbortController()
  const timeoutId = setTimeout(() => controller.abort(), options.timeoutMs || DEFAULT_TIMEOUT_MS)

  if (options.signal) {
    if (options.signal.aborted) controller.abort()
    else options.signal.addEventListener('abort', () => controller.abort(), { once: true })
  }

  const token = getAuthToken()
  const headers = {
    Accept: 'application/json',
    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
    ...(options.headers || {}),
  }

  if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
    const xsrf = getCookieValue('XSRF-TOKEN')
    if (xsrf) {
      headers['X-XSRF-TOKEN'] = xsrf
    }
  }

  try {
    const response = await fetch(url, {
      method,
      headers,
      signal: controller.signal,
      body: options.body ? JSON.stringify(options.body) : undefined,
    })

    const rawText = await response.text()
    const payload = rawText ? safeParseJson(rawText, null) : null

    if (response.status === 401) {
      clearAuthToken()
    }

    if (!response.ok) {
      const firstValidationError = payload?.errors
        ? Object.values(payload.errors).flat()[0]
        : null
      const message = firstValidationError || payload?.message || `خطأ في الخادم (${response.status})`
      const err = new Error(message)
      err.status = response.status
      err.errors = payload?.errors || null
      throw err
    }

    return payload
  } finally {
    clearTimeout(timeoutId)
  }
}
