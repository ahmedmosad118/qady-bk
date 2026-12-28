<script setup>
import {
  PhArrowRight,
  PhCheckCircle,
  PhClock,
  PhCurrencyCircleDollar,
  PhEnvelopeSimple,
  PhMapPin,
  PhNavigationArrow,
  PhPaperPlaneTilt,
  PhPhone,
  PhWhatsappLogo,
} from '@phosphor-icons/vue'
import { computed, onMounted, reactive, ref } from 'vue'
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
import { apiRequest } from '@/services/apiClient'
import { useAuthStore } from '@/stores/auth'
import { usePagesStore } from '@/stores/pages'
import { useUiStore } from '@/stores/ui'

const pagesStore = usePagesStore()
const auth = useAuthStore()
const ui = useUiStore()

const loading = ref(true)
const pageData = ref(null)
const submitting = ref(false)
const submittedSuccess = ref(false)
const formError = ref('')

const form = reactive({
  name: '',
  phone: '',
  email: '',
  subject: '',
  message: '',
})

const contact = computed(() => pagesStore.contact || {})

const whatsappHref = computed(() => {
  const digits = String(contact.value.whatsapp || '').replace(/\D+/g, '')
  return digits ? `https://wa.me/${digits}` : ''
})

const googleMapsHref = computed(() => {
  const rawUrl = String(contact.value.map_url || '').trim()
  if (rawUrl) {
    try {
      const parsed = new URL(rawUrl)
      if (parsed.protocol === 'https:' || parsed.protocol === 'http:') {
        return parsed.toString()
      }
    } catch {
      // Fall back to search link
    }
  }

  const query = String(contact.value.address || '').trim() || '29 Abdel Khalek Tharwat St, Downtown, Cairo, Egypt'
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}`
})

const introText = computed(() => String(pageData.value?.content || '').trim())

async function submitContactForm() {
  formError.value = ''

  if (!form.name.trim()) {
    formError.value = 'يرجى إدخال الاسم الكامل.'
    return
  }
  if (!form.phone.trim() && !form.email.trim()) {
    formError.value = 'يرجى إدخال رقم الهاتف أو البريد الإلكتروني للتواصل معك.'
    return
  }
  if (form.message.trim().length < 5) {
    formError.value = 'يرجى كتابة تفاصيل رسالتك (5 أحرف على الأقل).'
    return
  }

  submitting.value = true
  try {
    await apiRequest('/store/contact-messages', {
      method: 'POST',
      body: {
        name: form.name.trim(),
        phone: form.phone.trim() || null,
        email: form.email.trim() || null,
        subject: form.subject.trim() || null,
        message: form.message.trim(),
      },
      timeoutMs: 10000,
    })

    submittedSuccess.value = true
    form.subject = ''
    form.message = ''
    ui.showToast('تم إرسال طلب التواصل بنجاح، سنتواصل معك قريباً')
  } catch (err) {
    const errors = err?.data?.errors
    const firstErr = errors ? Object.values(errors)[0]?.[0] : null
    formError.value = firstErr || err?.message || 'تعذر إرسال الرسالة حالياً، يرجى المحاولة مرة أخرى.'
  } finally {
    submitting.value = false
  }
}

onMounted(async () => {
  if (auth.user) {
    form.name = auth.user.name || ''
    form.email = auth.user.email || ''
    form.phone = auth.user.phone || ''
  }

  loading.value = true
  await pagesStore.fetchPages()
  const fresh = await pagesStore.fetchPage('contact-us')
  pageData.value = fresh || pagesStore.pagesBySlug['contact-us'] || {
    title: 'تواصل معنا',
    subtitle: 'فريق مكتبة دار القاضي يسعد بالرد على استفساراتكم ومساعدتكم في توفير المراجع القانونية',
    content: '',
  }
  if (pageData.value?.title) {
    document.title = `${pageData.value.title} | مكتبة دار القاضي`
  }
  loading.value = false
})
</script>

<template>
  <div class="flex min-h-screen flex-col" style="background-color: var(--paper); color: var(--ink);">
    <AppHeader />

    <main class="flex-1">
      <!-- Full-Bleed Editorial Header Band -->
      <section class="relative overflow-hidden border-b" style="background-color: #162133; border-color: rgba(201, 154, 62, 0.25);">
        <div
          class="pointer-events-none absolute inset-0 opacity-20"
          style="background-image: radial-gradient(circle at 18% 20%, rgba(158, 27, 50, 0.7) 0%, transparent 48%), radial-gradient(circle at 85% 80%, rgba(201, 154, 62, 0.45) 0%, transparent 45%);"
          aria-hidden="true"
        />

        <div class="relative mx-auto max-w-7xl px-4 py-8 sm:px-6 sm:py-10">
          <!-- Breadcrumb -->
          <div class="flex items-center gap-2 text-xs font-medium text-white/65">
            <RouterLink to="/" class="inline-flex items-center gap-1 transition-colors hover:text-[#F3D58D]">
              <PhArrowRight class="text-xs" aria-hidden="true" />
              <span>الرئيسية</span>
            </RouterLink>
            <span>/</span>
            <span class="text-white/95">{{ pageData?.title || 'تواصل معنا' }}</span>
          </div>

          <div class="mt-4 flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
            <div class="max-w-2xl">
              <div class="inline-flex items-center gap-2 rounded-full border border-[#C99A3E]/35 bg-white/5 px-3 py-1 text-[11px] font-bold text-[#F3D58D]">
                <span class="h-1.5 w-1.5 rotate-45 bg-[#C99A3E]" aria-hidden="true" />
                <span>مكتبة دار القاضي للإصدارات القانونية</span>
              </div>
              <h1 class="mt-3 text-2xl font-black tracking-tight text-white sm:text-3xl lg:text-4xl">
                {{ pageData?.title || 'تواصل معنا' }}
              </h1>
              <p v-if="pageData?.subtitle" class="mt-2 text-sm leading-relaxed text-white/75 sm:text-base">
                {{ pageData.subtitle }}
              </p>
            </div>

            <!-- Instant Action Pills -->
            <div class="flex flex-wrap items-center gap-2.5">
              <a
                v-if="contact.phone"
                :href="`tel:${contact.phone}`"
                class="btn-press inline-flex h-10 items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 text-xs font-bold text-white backdrop-blur-sm transition-colors hover:border-[#C99A3E]/60 hover:bg-white/15"
              >
                <PhPhone weight="fill" class="text-sm text-[#C99A3E]" aria-hidden="true" />
                <span dir="ltr">{{ contact.phone }}</span>
              </a>
              <a
                v-if="whatsappHref"
                :href="whatsappHref"
                target="_blank"
                rel="noopener noreferrer"
                class="btn-press inline-flex h-10 items-center gap-2 rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white shadow-sm transition-colors hover:bg-emerald-500"
              >
                <PhWhatsappLogo weight="fill" class="text-base" aria-hidden="true" />
                <span>تواصل عبر واتساب</span>
              </a>
            </div>
          </div>
        </div>

        <div class="h-0.5 w-full bg-gradient-to-l from-[#9E1B32] via-[#C99A3E] to-[#9E1B32]" aria-hidden="true" />
      </section>

      <!-- Main Split Content (Immediately Above The Fold) -->
      <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 sm:py-12">
        <div v-if="loading && !pageData" class="rounded-2xl border p-12 text-center text-sm" style="border-color: var(--rule); background-color: var(--surface); color: var(--muted);">
          جارٍ تحميل بيانات التواصل...
        </div>

        <div v-else class="grid grid-cols-1 items-start gap-8 lg:grid-cols-12">
          <!-- Primary Column: Contact Form -->
          <div
            class="overflow-hidden rounded-2xl border shadow-sm lg:col-span-7"
            style="border-color: var(--rule); background-color: var(--surface);"
          >
            <div class="h-1 w-full bg-gradient-to-l from-[#9E1B32] via-[#C99A3E] to-[#9E1B32]" aria-hidden="true" />

            <div class="p-6 sm:p-8">
              <div class="flex items-center gap-2">
                <span class="h-1.5 w-1.5 rotate-45 bg-[#C99A3E]" aria-hidden="true" />
                <span class="text-xs font-bold text-[#9E1B32]">نموذج التواصل المباشر</span>
              </div>
              <h2 class="mt-1.5 text-xl font-black tracking-tight sm:text-2xl">
                أرسل طلب تواصل أو استفسار
              </h2>
              <p v-if="introText" class="mt-2 text-sm leading-relaxed" style="color: var(--muted);">
                {{ introText }}
              </p>

              <!-- Success State -->
              <div
                v-if="submittedSuccess"
                class="mt-6 rounded-2xl border border-emerald-500/30 bg-emerald-500/5 p-7 text-center"
              >
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-600">
                  <PhCheckCircle weight="fill" class="text-2xl" aria-hidden="true" />
                </div>
                <h3 class="mt-3 text-base font-extrabold text-emerald-700">تم استلام رسالتك بنجاح</h3>
                <p class="mx-auto mt-1.5 max-w-md text-xs leading-relaxed sm:text-sm" style="color: var(--muted);">
                  شكراً لتواصلك مع مكتبة دار القاضي. وصل طلبك إلى الإدارة وسيتواصل معك فريق خدمة العملاء في أقرب وقت.
                </p>
                <button
                  type="button"
                  class="btn-press mt-5 inline-flex h-10 cursor-pointer items-center gap-2 rounded-xl bg-[#9E1B32] px-5 text-xs font-bold text-white transition-colors hover:bg-[#7D1426]"
                  @click="submittedSuccess = false"
                >
                  <span>إرسال رسالة أخرى</span>
                </button>
              </div>

              <!-- Form -->
              <form v-else class="mt-6 space-y-5" @submit.prevent="submitContactForm">
                <div
                  v-if="formError"
                  class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-xs font-bold text-red-700"
                >
                  {{ formError }}
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <div>
                    <label class="mb-1.5 block text-xs font-bold" style="color: var(--ink);">
                      الاسم الكامل <span class="text-[#9E1B32]">*</span>
                    </label>
                    <input
                      v-model="form.name"
                      type="text"
                      required
                      maxlength="150"
                      placeholder="مثال: أ. محمد أحمد"
                      class="h-11 w-full rounded-xl border px-3.5 text-sm transition-colors focus:border-[#9E1B32] focus:outline-none"
                      style="border-color: var(--rule-strong); background-color: var(--paper); color: var(--ink);"
                    />
                  </div>

                  <div>
                    <label class="mb-1.5 block text-xs font-bold" style="color: var(--ink);">
                      رقم الهاتف / واتساب
                    </label>
                    <input
                      v-model="form.phone"
                      type="tel"
                      dir="ltr"
                      maxlength="50"
                      placeholder="01xxxxxxxxx"
                      class="h-11 w-full rounded-xl border px-3.5 text-start text-sm transition-colors focus:border-[#9E1B32] focus:outline-none"
                      style="border-color: var(--rule-strong); background-color: var(--paper); color: var(--ink);"
                    />
                  </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <div>
                    <label class="mb-1.5 block text-xs font-bold" style="color: var(--ink);">
                      البريد الإلكتروني
                    </label>
                    <input
                      v-model="form.email"
                      type="email"
                      dir="ltr"
                      maxlength="150"
                      placeholder="name@example.com"
                      class="h-11 w-full rounded-xl border px-3.5 text-start text-sm transition-colors focus:border-[#9E1B32] focus:outline-none"
                      style="border-color: var(--rule-strong); background-color: var(--paper); color: var(--ink);"
                    />
                  </div>

                  <div>
                    <label class="mb-1.5 block text-xs font-bold" style="color: var(--ink);">
                      الموضوع (اختياري)
                    </label>
                    <input
                      v-model="form.subject"
                      type="text"
                      maxlength="200"
                      placeholder="استفسار عن كتاب / متابعة طلب"
                      class="h-11 w-full rounded-xl border px-3.5 text-sm transition-colors focus:border-[#9E1B32] focus:outline-none"
                      style="border-color: var(--rule-strong); background-color: var(--paper); color: var(--ink);"
                    />
                  </div>
                </div>

                <div>
                  <label class="mb-1.5 block text-xs font-bold" style="color: var(--ink);">
                    تفاصيل الرسالة <span class="text-[#9E1B32]">*</span>
                  </label>
                  <textarea
                    v-model="form.message"
                    rows="5"
                    required
                    maxlength="5000"
                    placeholder="اكتب رسالتك أو اسم الكتاب الذي تبحث عنه وسنرد عليك في أسرع وقت..."
                    class="w-full rounded-xl border p-3.5 text-sm leading-relaxed transition-colors focus:border-[#9E1B32] focus:outline-none"
                    style="border-color: var(--rule-strong); background-color: var(--paper); color: var(--ink);"
                  />
                </div>

                <div class="flex flex-col items-stretch justify-between gap-3 pt-1 sm:flex-row sm:items-center">
                  <p class="text-[11px]" style="color: var(--muted);">
                    يُرجى إدخال رقم الهاتف أو البريد الإلكتروني لنتمكن من الرد عليك.
                  </p>
                  <button
                    type="submit"
                    :disabled="submitting"
                    class="btn-press inline-flex h-11 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#9E1B32] px-7 text-sm font-bold text-white shadow-sm shadow-[#9E1B32]/20 transition-colors hover:bg-[#7D1426] disabled:opacity-60"
                  >
                    <PhPaperPlaneTilt weight="fill" class="text-base" aria-hidden="true" />
                    <span>{{ submitting ? 'جارٍ الإرسال...' : 'إرسال الرسالة' }}</span>
                  </button>
                </div>
              </form>
            </div>
          </div>

          <!-- Secondary Column: Compact Contact Info + Live Map -->
          <div class="space-y-6 lg:col-span-5">
            <!-- Unified Contact Details Card -->
            <div
              class="overflow-hidden rounded-2xl border shadow-sm"
              style="border-color: var(--rule); background-color: var(--surface);"
            >
              <div class="border-b px-5 py-4" style="border-color: var(--rule);">
                <h2 class="text-sm font-extrabold sm:text-base">بيانات التواصل والمقر الرئيسي</h2>
              </div>

              <ul class="divide-y" style="border-color: var(--rule);">
                <!-- Address -->
                <li v-if="contact.address" class="flex items-start gap-3.5 px-5 py-4">
                  <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#9E1B32]/10 text-[#9E1B32]">
                    <PhMapPin weight="fill" class="text-lg" aria-hidden="true" />
                  </div>
                  <div class="min-w-0">
                    <span class="block text-[11px] font-bold" style="color: var(--muted);">العنوان</span>
                    <p class="mt-0.5 text-sm font-semibold leading-relaxed">{{ contact.address }}</p>
                  </div>
                </li>

                <!-- Phone & WhatsApp -->
                <li v-if="contact.phone || whatsappHref" class="flex items-start gap-3.5 px-5 py-4">
                  <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#9E1B32]/10 text-[#9E1B32]">
                    <PhPhone weight="fill" class="text-lg" aria-hidden="true" />
                  </div>
                  <div class="min-w-0 flex-1">
                    <span class="block text-[11px] font-bold" style="color: var(--muted);">الهاتف والواتساب</span>
                    <div class="mt-1 flex flex-wrap items-center gap-2.5">
                      <a
                        v-if="contact.phone"
                        :href="`tel:${contact.phone}`"
                        dir="ltr"
                        class="text-sm font-bold text-[#9E1B32] hover:underline"
                      >
                        {{ contact.phone }}
                      </a>
                      <a
                        v-if="whatsappHref"
                        :href="whatsappHref"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600/10 px-2.5 py-1 text-xs font-bold text-emerald-700 transition-colors hover:bg-emerald-600 hover:text-white"
                      >
                        <PhWhatsappLogo weight="fill" class="text-sm" aria-hidden="true" />
                        <span>واتساب</span>
                      </a>
                    </div>
                  </div>
                </li>

                <!-- Email -->
                <li v-if="contact.email" class="flex items-start gap-3.5 px-5 py-4">
                  <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#9E1B32]/10 text-[#9E1B32]">
                    <PhEnvelopeSimple weight="fill" class="text-lg" aria-hidden="true" />
                  </div>
                  <div class="min-w-0">
                    <span class="block text-[11px] font-bold" style="color: var(--muted);">البريد الإلكتروني</span>
                    <a
                      :href="`mailto:${contact.email}`"
                      dir="ltr"
                      class="mt-0.5 inline-block break-all text-sm font-bold text-[#9E1B32] hover:underline"
                    >
                      {{ contact.email }}
                    </a>
                  </div>
                </li>

                <!-- Working Hours -->
                <li v-if="contact.working_hours" class="flex items-start gap-3.5 px-5 py-4">
                  <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#C99A3E]/15 text-[#9A7121]">
                    <PhClock weight="fill" class="text-lg" aria-hidden="true" />
                  </div>
                  <div class="min-w-0">
                    <span class="block text-[11px] font-bold" style="color: var(--muted);">مواعيد العمل</span>
                    <p class="mt-0.5 text-sm font-semibold">{{ contact.working_hours }}</p>
                  </div>
                </li>
              </ul>

              <!-- Subtle EGP Pricing Note -->
              <div
                v-if="pagesStore.pricingCurrencyNote"
                class="flex items-center gap-2.5 border-t px-5 py-3 text-xs font-semibold"
                style="border-color: var(--rule); background-color: var(--sheet); color: var(--ink);"
              >
                <PhCurrencyCircleDollar weight="fill" class="shrink-0 text-base text-[#9A7121]" aria-hidden="true" />
                <span>{{ pagesStore.pricingCurrencyNote }}</span>
              </div>
            </div>

            <!-- CSP-Safe Editorial Location Map Card (Zero External Iframe Blocking) -->
            <div
              class="overflow-hidden rounded-2xl border shadow-sm"
              style="border-color: var(--rule); background-color: var(--surface);"
            >
              <div class="flex items-center justify-between gap-2 border-b px-5 py-3.5" style="border-color: var(--rule);">
                <div class="flex items-center gap-2">
                  <PhMapPin weight="fill" class="text-base text-[#9E1B32]" aria-hidden="true" />
                  <h2 class="text-sm font-extrabold">موقع المكتبة على الخريطة</h2>
                </div>
                <span class="rounded-full bg-[#C99A3E]/15 px-2.5 py-0.5 text-[11px] font-bold text-[#9A7121]">
                  وسط البلد · القاهرة
                </span>
              </div>

              <a
                :href="googleMapsHref"
                target="_blank"
                rel="noopener noreferrer"
                aria-label="فتح موقع مكتبة دار القاضي على خرائط جوجل"
                class="group relative block h-64 w-full overflow-hidden"
                style="background-color: #162133;"
              >
                <!-- Architectural Downtown Cairo Vector Map (100% Self-Contained, Never Blocked by CSP) -->
                <svg
                  viewBox="0 0 560 300"
                  class="h-full w-full transition-transform duration-500 group-hover:scale-[1.03]"
                  xmlns="http://www.w3.org/2000/svg"
                  aria-hidden="true"
                >
                  <defs>
                    <pattern id="qady-map-grid" width="28" height="28" patternUnits="userSpaceOnUse">
                      <path d="M 28 0 L 0 0 0 28" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1" />
                    </pattern>
                    <radialGradient id="qady-pin-glow" cx="50%" cy="50%" r="50%">
                      <stop offset="0%" stop-color="#9E1B32" stop-opacity="0.55" />
                      <stop offset="100%" stop-color="#9E1B32" stop-opacity="0" />
                    </radialGradient>
                  </defs>

                  <rect width="560" height="300" fill="#162133" />
                  <rect width="560" height="300" fill="url(#qady-map-grid)" />

                  <!-- City Blocks -->
                  <g fill="rgba(255,255,255,0.045)" stroke="rgba(201,154,62,0.14)" stroke-width="1">
                    <rect x="24" y="22" width="110" height="72" rx="8" />
                    <rect x="158" y="22" width="124" height="72" rx="8" />
                    <rect x="310" y="22" width="114" height="72" rx="8" />
                    <rect x="446" y="22" width="90" height="72" rx="8" />
                    <rect x="24" y="138" width="110" height="86" rx="8" />
                    <rect x="158" y="138" width="124" height="86" rx="8" />
                    <rect x="310" y="138" width="114" height="86" rx="8" />
                    <rect x="446" y="138" width="90" height="86" rx="8" />
                  </g>

                  <!-- Secondary Streets -->
                  <g stroke="rgba(255,255,255,0.16)" stroke-linecap="round">
                    <line x1="146" y1="0" x2="146" y2="300" stroke-width="8" />
                    <line x1="296" y1="0" x2="296" y2="300" stroke-width="10" />
                    <line x1="435" y1="0" x2="435" y2="300" stroke-width="8" />
                    <line x1="0" y1="244" x2="560" y2="244" stroke-width="8" />
                  </g>

                  <!-- Main Avenue: Abdel Khalek Tharwat St. -->
                  <line x1="0" y1="116" x2="560" y2="116" stroke="rgba(201,154,62,0.38)" stroke-width="16" />
                  <line x1="0" y1="116" x2="560" y2="116" stroke="#C99A3E" stroke-width="2" stroke-dasharray="10 8" />

                  <!-- Street & Landmark Labels -->
                  <g fill="rgba(255,255,255,0.72)" font-family="IBM Plex Sans Arabic, sans-serif" font-size="11" font-weight="600">
                    <text x="485" y="110" text-anchor="middle" fill="#F3D58D">شارع عبد الخالق ثروت</text>
                    <text x="90" y="64" text-anchor="middle">دار القضاء العالي</text>
                    <text x="220" y="64" text-anchor="middle">نقابة المحامين</text>
                    <text x="366" y="185" text-anchor="middle">مترو جمال عبد الناصر</text>
                  </g>

                  <!-- Pulsing Pin Glow at Library Location -->
                  <circle cx="296" cy="116" r="46" fill="url(#qady-pin-glow)" />
                  <circle cx="296" cy="116" r="18" fill="rgba(158,27,50,0.35)" stroke="#F3D58D" stroke-width="1.5" />

                  <!-- Main Pin -->
                  <g transform="translate(296, 116)">
                    <path d="M 0 -30 C -11 -30 -19 -22 -19 -11 C -19 2 0 18 0 18 C 0 18 19 2 19 -11 C 19 -22 11 -30 0 -30 Z" fill="#9E1B32" stroke="#FAF8F4" stroke-width="2.5" />
                    <circle cx="0" cy="-11" r="6" fill="#F3D58D" />
                  </g>
                </svg>

                <!-- Floating Library Label -->
                <div class="pointer-events-none absolute inset-x-4 top-3 flex justify-center">
                  <div class="inline-flex items-center gap-2 rounded-full border border-[#C99A3E]/50 bg-[#162133]/90 px-3.5 py-1 text-xs font-bold text-white shadow-lg backdrop-blur-sm">
                    <span class="h-2 w-2 rounded-full bg-[#C99A3E]" />
                    <span>مكتبة دار القاضي للإصدارات القانونية</span>
                  </div>
                </div>

                <!-- Bottom Directions Bar -->
                <div class="absolute inset-x-0 bottom-0 flex items-center justify-between gap-3 border-t border-white/10 bg-gradient-to-t from-[#0F1725]/95 via-[#0F1725]/85 to-transparent px-4 py-3.5 text-white">
                  <p class="truncate text-xs font-semibold text-white/90">
                    {{ contact.address || '29 شارع عبد الخالق ثروت – وسط البلد – القاهرة' }}
                  </p>
                  <span class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-[#9E1B32] px-3.5 py-2 text-xs font-bold text-white shadow-md transition-colors group-hover:bg-[#7D1426]">
                    <PhNavigationArrow weight="fill" class="text-sm" aria-hidden="true" />
                    <span>الاتجاهات في جوجل</span>
                  </span>
                </div>
              </a>
            </div>
          </div>
        </div>
      </section>
    </main>

    <AppFooter />
  </div>
</template>
