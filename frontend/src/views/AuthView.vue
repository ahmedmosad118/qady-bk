<script setup>
import {
  PhArrowLeft,
  PhArrowRight,
  PhCheckCircle,
  PhEnvelopeSimple,
  PhEye,
  PhEyeSlash,
  PhLockSimple,
  PhMoon,
  PhPhone,
  PhSun,
  PhUser,
  PhUserPlus,
} from '@phosphor-icons/vue'
import { computed, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { safeRedirectPath } from '@/utils/security'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()
const logoSrc = `${import.meta.env.BASE_URL}logo.png`

const mode = ref(route.query.mode === 'register' ? 'register' : 'login')
const submitting = ref(false)
const alertMsg = ref('')
const alertType = ref('error')

const showLoginPw = ref(false)
const showRegPw = ref(false)
const showRegConfirm = ref(false)

const loginForm = reactive({ identifier: '', password: '', remember: true })
const regForm = reactive({ name: '', email: '', phone: '', password: '', confirm: '', terms: false })

const isRegister = computed(() => mode.value === 'register')

watch(
  () => route.query.mode,
  (val) => {
    mode.value = val === 'register' ? 'register' : 'login'
    alertMsg.value = ''
  },
)

function switchMode(nextMode) {
  mode.value = nextMode
  alertMsg.value = ''
  router.replace({ name: 'auth', query: { ...route.query, mode: nextMode } })
}

function showAlert(msg, type = 'error') {
  alertMsg.value = msg
  alertType.value = type
}

async function handleLogin() {
  alertMsg.value = ''
  submitting.value = true
  try {
    const user = await auth.login({
      identifier: loginForm.identifier,
      password: loginForm.password,
    })
    ui.showToast(`أهلاً بك ${user.name}`)
    const target = safeRedirectPath(String(route.query.redirect || '/profile'), '/profile')
    router.push(target)
  } catch (err) {
    showAlert(err.message || 'تعذر تسجيل الدخول', 'error')
  } finally {
    submitting.value = false
  }
}

async function handleRegister() {
  alertMsg.value = ''
  if (regForm.password !== regForm.confirm) {
    showAlert('كلمتا المرور غير متطابقتين.', 'error')
    return
  }
  if (!regForm.terms) {
    showAlert('يرجى الموافقة على شروط الاستخدام وسياسة الخصوصية.', 'error')
    return
  }

  submitting.value = true
  try {
    const user = await auth.register({
      name: regForm.name,
      email: regForm.email,
      phone: regForm.phone,
      password: regForm.password,
      password_confirmation: regForm.confirm,
    })
    ui.showToast(`تم إنشاء حسابك بنجاح يا ${user.name}`)
    router.push('/profile')
  } catch (err) {
    showAlert(err.message || 'تعذر إنشاء الحساب', 'error')
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <!-- Header -->
    <header class="border-b" style="background-color: var(--paper); border-color: var(--rule);">
      <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3.5 sm:px-6">
        <RouterLink to="/" class="flex items-center gap-3 cursor-pointer">
          <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white p-1.5 shadow-sm ring-1 ring-[#C99A3E]/40">
            <img :src="logoSrc" alt="شعار مكتبة دار القاضي" class="h-full w-full object-contain" />
          </div>
          <div>
            <span class="block text-base font-bold leading-tight">مكتبة دار القاضي</span>
            <span class="block text-[11px] font-medium" style="color: var(--muted);">للإصدارات القانونية</span>
          </div>
        </RouterLink>

        <div class="flex items-center gap-2.5">
          <button
            type="button"
            aria-label="تبديل المظهر الفاتح والداكن"
            class="btn-press cursor-pointer inline-flex h-9 w-9 items-center justify-center rounded-xl border"
            style="border-color: var(--rule-strong); background-color: var(--surface);"
            @click="ui.toggleTheme"
          >
            <PhSun v-if="ui.theme === 'dark'" class="text-base text-[#C99A3E]" aria-hidden="true" />
            <PhMoon v-else class="text-base" aria-hidden="true" />
          </button>
          <RouterLink
            to="/"
            class="btn-press inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-semibold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32]"
            style="border-color: var(--rule-strong); background-color: var(--surface);"
          >
            <PhArrowRight aria-hidden="true" />
            <span>العودة للمتجر</span>
          </RouterLink>
        </div>
      </div>
    </header>

    <!-- Centered Auth Card -->
    <main class="flex flex-1 items-center justify-center px-4 py-10 sm:px-6">
      <div class="w-full max-w-md">
        <div class="mb-6 text-center">
          <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-white p-2.5 shadow-lg shadow-black/5 ring-2 ring-[#C99A3E]/40">
            <img :src="logoSrc" alt="شعار مكتبة دار القاضي" class="h-full w-full object-contain" />
          </div>
          <h1 class="mt-4 text-2xl font-bold tracking-tight">
            {{ isRegister ? 'إنشاء حساب جديد' : 'أهلاً بك في مكتبة دار القاضي' }}
          </h1>
          <p class="mt-1.5 text-sm" style="color: var(--muted);">
            {{ isRegister ? 'انضم إلى مكتبة دار القاضي واحصل على كوبون خصم ترحيبي 10%' : 'سجّل دخولك لمتابعة طلباتك ومراجعك القانونية' }}
          </p>
        </div>

        <div class="rounded-3xl border p-6 shadow-xl shadow-black/5 sm:p-8" style="border-color: var(--rule); background-color: var(--surface);">
          <!-- Pill Switcher -->
          <div class="grid grid-cols-2 gap-1.5 rounded-2xl p-1.5" style="background-color: var(--sheet);" role="tablist">
            <button
              type="button"
              role="tab"
              :aria-selected="!isRegister"
              class="cursor-pointer rounded-xl py-2.5 text-sm font-bold transition-all"
              :class="!isRegister ? 'bg-[#9E1B32] text-white shadow-sm' : ''"
              @click="switchMode('login')"
            >
              تسجيل الدخول
            </button>
            <button
              type="button"
              role="tab"
              :aria-selected="isRegister"
              class="cursor-pointer rounded-xl py-2.5 text-sm font-bold transition-all"
              :class="isRegister ? 'bg-[#9E1B32] text-white shadow-sm' : ''"
              @click="switchMode('register')"
            >
              حساب جديد
            </button>
          </div>

          <div
            v-if="alertMsg"
            role="alert"
            class="mt-5 rounded-xl border px-4 py-3 text-xs font-semibold leading-relaxed"
            :class="alertType === 'error' ? 'border-red-300 bg-red-50 text-red-800' : 'border-emerald-300 bg-emerald-50 text-emerald-800'"
          >
            {{ alertMsg }}
          </div>

          <!-- Login Form -->
          <form v-if="!isRegister" class="mt-6 space-y-4" @submit.prevent="handleLogin">
            <div>
              <label for="login-id" class="mb-1.5 block text-xs font-bold">البريد الإلكتروني أو رقم الهاتف</label>
              <div class="relative">
                <PhEnvelopeSimple class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-lg" style="color: var(--muted);" aria-hidden="true" />
                <input
                  id="login-id"
                  v-model="loginForm.identifier"
                  type="text"
                  required
                  maxlength="120"
                  autocomplete="username"
                  placeholder="name@example.com أو 01012345678"
                  class="w-full rounded-xl border py-3 ps-11 pe-4 text-sm focus:border-[#9E1B32] focus:outline-none"
                  style="border-color: var(--rule-strong); background-color: var(--paper);"
                />
              </div>
            </div>

            <div>
              <label for="login-pw" class="mb-1.5 block text-xs font-bold">كلمة المرور</label>
              <div class="relative">
                <PhLockSimple class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-lg" style="color: var(--muted);" aria-hidden="true" />
                <input
                  id="login-pw"
                  v-model="loginForm.password"
                  :type="showLoginPw ? 'text' : 'password'"
                  required
                  minlength="8"
                  maxlength="128"
                  autocomplete="current-password"
                  placeholder="أدخل كلمة المرور (8 أحرف على الأقل)"
                  class="w-full rounded-xl border py-3 ps-11 pe-11 text-sm focus:border-[#9E1B32] focus:outline-none"
                  style="border-color: var(--rule-strong); background-color: var(--paper);"
                />
                <button
                  type="button"
                  aria-label="إظهار أو إخفاء كلمة المرور"
                  class="cursor-pointer absolute top-1/2 end-3 -translate-y-1/2 p-1"
                  style="color: var(--muted);"
                  @click="showLoginPw = !showLoginPw"
                >
                  <PhEyeSlash v-if="showLoginPw" class="text-lg" aria-hidden="true" />
                  <PhEye v-else class="text-lg" aria-hidden="true" />
                </button>
              </div>
            </div>

            <button
              type="submit"
              :disabled="submitting"
              class="btn-press cursor-pointer mt-2 flex w-full items-center justify-center gap-2 rounded-xl bg-[#9E1B32] py-3.5 text-sm font-bold text-white shadow-md shadow-[#9E1B32]/20 hover:bg-[#7D1426] disabled:opacity-60"
            >
              <span>{{ submitting ? 'جارٍ الدخول...' : 'تسجيل الدخول' }}</span>
              <PhArrowLeft class="text-base" aria-hidden="true" />
            </button>
          </form>

          <!-- Register Form -->
          <form v-else class="mt-6 space-y-4" @submit.prevent="handleRegister">
            <div>
              <label for="reg-name" class="mb-1.5 block text-xs font-bold">الاسم الكامل</label>
              <div class="relative">
                <PhUser class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-lg" style="color: var(--muted);" aria-hidden="true" />
                <input id="reg-name" v-model="regForm.name" type="text" required minlength="2" maxlength="100" autocomplete="name" placeholder="مثال: أحمد مسعد" class="w-full rounded-xl border py-3 ps-11 pe-4 text-sm focus:border-[#9E1B32] focus:outline-none" style="border-color: var(--rule-strong); background-color: var(--paper);" />
              </div>
            </div>

            <div>
              <label for="reg-email" class="mb-1.5 block text-xs font-bold">البريد الإلكتروني</label>
              <div class="relative">
                <PhEnvelopeSimple class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-lg" style="color: var(--muted);" aria-hidden="true" />
                <input id="reg-email" v-model="regForm.email" type="email" dir="ltr" required maxlength="120" autocomplete="email" placeholder="name@example.com" class="w-full rounded-xl border py-3 pl-4 pr-11 text-right text-sm focus:border-[#9E1B32] focus:outline-none" style="border-color: var(--rule-strong); background-color: var(--paper);" />
              </div>
            </div>

            <div>
              <label for="reg-phone" class="mb-1.5 block text-xs font-bold">رقم الهاتف</label>
              <div class="relative">
                <PhPhone class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-lg" style="color: var(--muted);" aria-hidden="true" />
                <input id="reg-phone" v-model="regForm.phone" type="tel" dir="ltr" required maxlength="24" autocomplete="tel" placeholder="01012345678" class="w-full rounded-xl border py-3 pl-4 pr-11 text-right text-sm focus:border-[#9E1B32] focus:outline-none" style="border-color: var(--rule-strong); background-color: var(--paper);" />
              </div>
            </div>

            <div>
              <label for="reg-pw" class="mb-1.5 block text-xs font-bold">كلمة المرور</label>
              <div class="relative">
                <PhLockSimple class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-lg" style="color: var(--muted);" aria-hidden="true" />
                <input id="reg-pw" v-model="regForm.password" :type="showRegPw ? 'text' : 'password'" required minlength="8" maxlength="128" autocomplete="new-password" placeholder="8 أحرف على الأقل" class="w-full rounded-xl border py-3 ps-11 pe-11 text-sm focus:border-[#9E1B32] focus:outline-none" style="border-color: var(--rule-strong); background-color: var(--paper);" />
                <button type="button" aria-label="إظهار أو إخفاء كلمة المرور" class="cursor-pointer absolute top-1/2 end-3 -translate-y-1/2 p-1" style="color: var(--muted);" @click="showRegPw = !showRegPw">
                  <PhEyeSlash v-if="showRegPw" class="text-lg" aria-hidden="true" />
                  <PhEye v-else class="text-lg" aria-hidden="true" />
                </button>
              </div>
            </div>

            <div>
              <label for="reg-confirm" class="mb-1.5 block text-xs font-bold">تأكيد كلمة المرور</label>
              <div class="relative">
                <PhCheckCircle class="pointer-events-none absolute top-1/2 start-3.5 -translate-y-1/2 text-lg" style="color: var(--muted);" aria-hidden="true" />
                <input id="reg-confirm" v-model="regForm.confirm" :type="showRegConfirm ? 'text' : 'password'" required minlength="8" maxlength="128" autocomplete="new-password" placeholder="أعد إدخال كلمة المرور" class="w-full rounded-xl border py-3 ps-11 pe-11 text-sm focus:border-[#9E1B32] focus:outline-none" style="border-color: var(--rule-strong); background-color: var(--paper);" />
                <button type="button" aria-label="إظهار أو إخفاء تأكيد كلمة المرور" class="cursor-pointer absolute top-1/2 end-3 -translate-y-1/2 p-1" style="color: var(--muted);" @click="showRegConfirm = !showRegConfirm">
                  <PhEyeSlash v-if="showRegConfirm" class="text-lg" aria-hidden="true" />
                  <PhEye v-else class="text-lg" aria-hidden="true" />
                </button>
              </div>
            </div>

            <label class="flex cursor-pointer items-center gap-2 pt-1 text-xs" style="color: var(--muted);">
              <input v-model="regForm.terms" type="checkbox" required class="h-4 w-4 rounded accent-[#9E1B32]" />
              <span>أوافق على شروط الاستخدام وسياسة الخصوصية</span>
            </label>

            <button
              type="submit"
              :disabled="submitting"
              class="btn-press cursor-pointer mt-2 flex w-full items-center justify-center gap-2 rounded-xl bg-[#9E1B32] py-3.5 text-sm font-bold text-white shadow-md shadow-[#9E1B32]/20 hover:bg-[#7D1426] disabled:opacity-60"
            >
              <span>{{ submitting ? 'جارٍ الإنشاء...' : 'إنشاء الحساب' }}</span>
              <PhUserPlus class="text-base" aria-hidden="true" />
            </button>
          </form>
        </div>
      </div>
    </main>

    <footer class="px-4 py-5 text-center text-xs" style="color: var(--muted);">
      © 2026 <a href="https://wa.me/201122348365" target="_blank" rel="noopener noreferrer" class="font-semibold underline-offset-4 transition-colors hover:text-[#9E1B32] hover:underline">DY Solutions</a>. جميع الحقوق محفوظة.
    </footer>
  </div>
</template>
