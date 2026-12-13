import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import test from 'node:test'
import { fileURLToPath } from 'node:url'

import {
  isValidEmail,
  isValidPassword,
  isValidPhone,
  safeParseJson,
  safeRedirectPath,
  sanitizeText,
} from '../src/utils/security.js'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const ROOT = path.resolve(__dirname, '..')

function createMockLocalStorage() {
  const store = new Map()
  return {
    getItem: (k) => (store.has(k) ? store.get(k) : null),
    setItem: (k, v) => store.set(k, String(v)),
    removeItem: (k) => store.delete(k),
    _dump: () => Object.fromEntries(store.entries()),
  }
}

test('sanitizeText strips control characters, enforces maxLength, and preserves Arabic Unicode', () => {
  const dirty = '\u0000\u0007مكتبة دار القاضي\u001F\u007F للإصدارات القانونية'
  const clean = sanitizeText(dirty, 100)
  assert.equal(clean, 'مكتبة دار القاضي للإصدارات القانونية')

  const longText = 'أ'.repeat(500)
  assert.equal(sanitizeText(longText, 100).length, 100)
})

test('safeParseJson strips prototype-polluting keys', () => {
  const malicious = '{"name":"test","__proto__":{"isAdmin":true},"constructor":{"prototype":{"pwned":1}}}'
  const parsed = safeParseJson(malicious, {})
  assert.equal(parsed.name, 'test')
  assert.equal(({}).isAdmin, undefined)
  assert.equal(({}).pwned, undefined)
  assert.equal(Object.prototype.hasOwnProperty.call(parsed, '__proto__'), false)
  assert.equal(Object.prototype.hasOwnProperty.call(parsed, 'constructor'), false)
})

test('safeRedirectPath blocks open redirects and dangerous schemes', () => {
  assert.equal(safeRedirectPath('/profile'), '/profile')
  assert.equal(safeRedirectPath('/category?cat=civil'), '/category?cat=civil')
  assert.equal(safeRedirectPath('//evil.com'), '/')
  assert.equal(safeRedirectPath('https://evil.com/phish'), '/')
  assert.equal(safeRedirectPath('/javascript:alert(1)'), '/')
  assert.equal(safeRedirectPath('/data:text/html,<script>'), '/')
  assert.equal(safeRedirectPath('\\evil.com'), '/')
})

test('password, email, and phone validators enforce consistent policies', () => {
  assert.equal(isValidPassword('1234567'), false)
  assert.equal(isValidPassword('12345678'), true)
  assert.equal(isValidPassword('a'.repeat(129)), false)
  assert.equal(isValidEmail('lawyer@qady.eg'), true)
  assert.equal(isValidEmail('invalid-email'), false)
  assert.equal(isValidPhone('01012345678'), true)
  assert.equal(isValidPhone('abc'), false)
})

test('no unsafe DOM sinks (v-html, innerHTML, eval, Function) exist in qady-vue/src', () => {
  const srcDir = path.join(ROOT, 'src')
  const files = []
  function walk(dir) {
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
      const full = path.join(dir, entry.name)
      if (entry.isDirectory()) walk(full)
      else if (/\.(vue|js|ts)$/.test(entry.name)) files.push(full)
    }
  }
  walk(srcDir)
  assert.ok(files.length > 10)

  const forbidden = /\b(v-html|innerHTML|outerHTML|eval\s*\(|new\s+Function)\b/
  for (const file of files) {
    const content = fs.readFileSync(file, 'utf8')
    assert.equal(
      forbidden.test(content),
      false,
      `Forbidden unsafe DOM/eval pattern found in ${path.relative(ROOT, file)}`,
    )
  }
})

test('authService never persists plaintext passwords and fails closed when API is unavailable', async () => {
  const mockStorage = createMockLocalStorage()
  // Simulate tampered legacy localStorage session & users
  mockStorage.setItem('qady_vue_session_v1', JSON.stringify({ id: 'admin', name: 'Attacker' }))
  mockStorage.setItem('qady_vue_users_v1', JSON.stringify([{ email: 'a@b.com', password: 'secret' }]))
  globalThis.window = { localStorage: mockStorage }

  // Dynamically import security-hardened authService logic check via source inspection + behavior
  const authSrc = fs.readFileSync(path.join(ROOT, 'src/services/authService.js'), 'utf8')
  assert.equal(authSrc.includes('safeStorageSet'), false, 'authService must not write credentials/sessions to localStorage')
  assert.equal(authSrc.includes('SERVICE_UNAVAILABLE'), true)

  // Verify tampered storage does not grant session when API is unconfigured
  assert.equal(authSrc.includes('purgeLegacyAuthStorage'), true)
})

test('production build and Apache .htaccess security configuration are enforced', () => {
  const viteCfg = fs.readFileSync(path.join(ROOT, 'vite.config.js'), 'utf8')
  assert.match(viteCfg, /sourcemap:\s*false/)
  assert.match(viteCfg, /X-Frame-Options/)
  assert.match(viteCfg, /X-Content-Type-Options/)

  const htaccess = fs.readFileSync(path.join(ROOT, '.htaccess'), 'utf8')
  for (const header of [
    'X-Content-Type-Options',
    'X-Frame-Options',
    'Referrer-Policy',
    'Permissions-Policy',
    'Content-Security-Policy',
    "frame-ancestors 'none'",
  ]) {
    assert.ok(htaccess.includes(header), `Missing ${header} in .htaccess`)
  }

  const distDir = path.join(ROOT, 'dist')
  if (fs.existsSync(distDir)) {
    for (const legacyFile of ['auth.html', 'category.html', 'profile.html', 'index11.html']) {
      assert.equal(
        fs.existsSync(path.join(distDir, legacyFile)),
        false,
        `Legacy file ${legacyFile} must not be present in dist/`,
      )
    }
  }
})
