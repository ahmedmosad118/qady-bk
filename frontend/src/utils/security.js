/**
 * Security utilities: input sanitization, prototype-pollution-safe JSON parsing,
 * open-redirect prevention, and strict validation helpers.
 * Preserves legitimate Arabic and Unicode characters while stripping control chars.
 */

const DANGEROUS_KEYS = new Set(['__proto__', 'constructor', 'prototype'])

/**
 * Strip ASCII C0/C1 control characters and enforce maximum length.
 * Preserves Arabic, Latin, digits, and standard punctuation.
 */
export function sanitizeText(value, maxLength = 255) {
  if (typeof value !== 'string') return ''
  return value
    .replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F-\u009F]/g, '')
    .trim()
    .slice(0, maxLength)
}

/**
 * Safe JSON.parse that strips prototype-polluting keys.
 */
export function safeParseJson(raw, fallback = null) {
  if (typeof raw !== 'string' || !raw) return fallback
  try {
    const parsed = JSON.parse(raw, (key, val) => {
      if (DANGEROUS_KEYS.has(key)) return undefined
      return val
    })
    return parsed ?? fallback
  } catch {
    return fallback
  }
}

/**
 * Read non-sensitive UI preferences from localStorage safely.
 * Never use for authentication tokens or credentials.
 */
export function safeStorageGet(key, fallback = null) {
  try {
    const raw = window.localStorage.getItem(key)
    return raw ? safeParseJson(raw, fallback) : fallback
  } catch {
    return fallback
  }
}

export function safeStorageSet(key, value) {
  try {
    window.localStorage.setItem(key, JSON.stringify(value))
    return true
  } catch {
    return false
  }
}

export function safeStorageRemove(key) {
  try {
    window.localStorage.removeItem(key)
  } catch {
    // Ignore storage errors in restricted environments
  }
}

/**
 * Prevent Open Redirects: only allow relative internal paths starting with single '/'.
 */
export function safeRedirectPath(target, fallback = '/') {
  if (typeof target !== 'string') return fallback
  const trimmed = target.trim()
  if (!trimmed.startsWith('/') || trimmed.startsWith('//') || trimmed.includes('\\')) {
    return fallback
  }
  const lower = trimmed.toLowerCase()
  if (
    lower.startsWith('/javascript:') ||
    lower.startsWith('/data:') ||
    lower.startsWith('/vbscript:')
  ) {
    return fallback
  }
  return trimmed
}

export function isValidEmail(email) {
  if (typeof email !== 'string') return false
  const trimmed = email.trim()
  return trimmed.length <= 120 && /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(trimmed)
}

export function isValidPhone(phone) {
  if (typeof phone !== 'string') return false
  return /^[+]?[0-9\s-]{8,16}$/.test(phone.trim())
}

/**
 * Consistent password policy: minimum 8 chars, maximum 128 chars.
 */
export function isValidPassword(password, minLength = 8) {
  return typeof password === 'string' && password.length >= minLength && password.length <= 128
}

/**
 * Read a non-HttpOnly cookie value safely (for CSRF XSRF-TOKEN).
 */
export function getCookieValue(name) {
  if (typeof document === 'undefined') return ''
  const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
  const match = document.cookie.match(new RegExp(`(?:^|; )${escaped}=([^;]*)`))
  return match ? decodeURIComponent(match[1]) : ''
}
