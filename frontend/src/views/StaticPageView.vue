<script setup>
import {
  PhArrowCounterClockwise,
  PhArrowRight,
  PhBookOpenText,
  PhCurrencyCircleDollar,
  PhFileText,
  PhPhone,
  PhTruck,
} from '@phosphor-icons/vue'
import { computed, onMounted, ref, watch } from 'vue'
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
import { usePagesStore } from '@/stores/pages'

const props = defineProps({
  slug: {
    type: String,
    required: true,
  },
})

const pagesStore = usePagesStore()
const loading = ref(true)
const pageData = ref(null)
const notFound = ref(false)

const QUICK_LINKS = [
  { slug: 'terms-and-conditions', to: '/terms-and-conditions', label: 'الشروط والأحكام', icon: PhFileText },
  { slug: 'delivery-policy', to: '/delivery-policy', label: 'سياسة الشحن والتوصيل', icon: PhTruck },
  { slug: 'refund-policy', to: '/refund-policy', label: 'سياسة الاستبدال والاسترجاع', icon: PhArrowCounterClockwise },
  { slug: 'about-us', to: '/about-us', label: 'عن المكتبة', icon: PhBookOpenText },
  { slug: 'contact-us', to: '/contact-us', label: 'تواصل معنا', icon: PhPhone },
]

const blocks = computed(() => {
  const raw = String(pageData.value?.content || '').trim()
  if (!raw) return []

  return raw
    .split(/\n\s*\n/)
    .map((block) => block.trim())
    .filter(Boolean)
    .map((block) => {
      const lines = block
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)

      if (lines.length === 1) {
        return { heading: null, lines }
      }

      const first = lines[0]
      const rest = lines.slice(1)
      const looksLikeHeading = first.length <= 90 && !first.startsWith('-') && !first.startsWith('•')
      return looksLikeHeading
        ? { heading: first, lines: rest }
        : { heading: null, lines }
    })
})

async function loadPage() {
  loading.value = true
  notFound.value = false

  const cached = pagesStore.pagesBySlug[props.slug]
  if (cached) {
    pageData.value = cached
  }

  const fresh = await pagesStore.fetchPage(props.slug)
  if (fresh) {
    pageData.value = fresh
    if (fresh.title) {
      document.title = `${fresh.title} | مكتبة دار القاضي`
    }
  } else if (!cached) {
    pageData.value = null
    notFound.value = true
  }

  loading.value = false
}

onMounted(() => {
  pagesStore.fetchPages()
  loadPage()
})

watch(() => props.slug, () => {
  loadPage()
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
          <div class="flex items-center gap-2 text-xs font-medium text-white/65">
            <RouterLink to="/" class="inline-flex items-center gap-1 transition-colors hover:text-[#F3D58D]">
              <PhArrowRight class="text-xs" aria-hidden="true" />
              <span>الرئيسية</span>
            </RouterLink>
            <span>/</span>
            <span class="text-white/95">{{ pageData?.title || '...' }}</span>
          </div>

          <div class="mt-4 flex flex-col justify-between gap-5 lg:flex-row lg:items-end">
            <div class="max-w-3xl">
              <div class="inline-flex items-center gap-2 rounded-full border border-[#C99A3E]/35 bg-white/5 px-3 py-1 text-[11px] font-bold text-[#F3D58D]">
                <span class="h-1.5 w-1.5 rotate-45 bg-[#C99A3E]" aria-hidden="true" />
                <span>مكتبة دار القاضي للإصدارات القانونية</span>
              </div>
              <h1 class="mt-3 text-2xl font-black tracking-tight text-white sm:text-3xl lg:text-4xl">
                {{ pageData?.title || 'جارٍ التحميل...' }}
              </h1>
              <p v-if="pageData?.subtitle" class="mt-2 text-sm leading-relaxed text-white/75 sm:text-base">
                {{ pageData.subtitle }}
              </p>
            </div>

            <div
              v-if="pagesStore.pricingCurrencyNote"
              class="inline-flex max-w-md items-center gap-2 rounded-xl border border-[#C99A3E]/30 bg-white/5 px-3.5 py-2 text-xs font-semibold text-[#F3D58D]"
            >
              <PhCurrencyCircleDollar weight="fill" class="shrink-0 text-base text-[#C99A3E]" aria-hidden="true" />
              <span>{{ pagesStore.pricingCurrencyNote }}</span>
            </div>
          </div>
        </div>

        <div class="h-0.5 w-full bg-gradient-to-l from-[#9E1B32] via-[#C99A3E] to-[#9E1B32]" aria-hidden="true" />
      </section>

      <!-- Editorial Content + Sticky Navigation -->
      <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 sm:py-12">
        <div v-if="loading && !pageData" class="rounded-2xl border p-12 text-center" style="border-color: var(--rule); background-color: var(--surface);">
          <p class="text-sm font-semibold" style="color: var(--muted);">جارٍ تحميل محتوى الصفحة...</p>
        </div>

        <div v-else-if="notFound" class="rounded-2xl border p-12 text-center" style="border-color: var(--rule); background-color: var(--surface);">
          <h2 class="text-xl font-extrabold">الصفحة غير متاحة حالياً</h2>
          <p class="mt-2 text-sm" style="color: var(--muted);">تعذر العثور على الصفحة المطلوبة أو تم إخفاؤها مؤقتاً.</p>
          <RouterLink
            to="/"
            class="btn-press mt-6 inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-5 py-2.5 text-sm font-bold text-white transition-colors hover:bg-[#7D1426]"
          >
            العودة للرئيسية
          </RouterLink>
        </div>

        <div v-else class="grid grid-cols-1 items-start gap-8 lg:grid-cols-12">
          <!-- Main Reading Sheet -->
          <article
            class="overflow-hidden rounded-2xl border shadow-sm lg:col-span-8"
            style="border-color: var(--rule); background-color: var(--surface);"
          >
            <div class="h-1 w-full bg-gradient-to-l from-[#9E1B32] via-[#C99A3E] to-[#9E1B32]" aria-hidden="true" />

            <div class="divide-y px-6 py-2 sm:px-10 sm:py-4" style="border-color: var(--rule);">
              <div v-for="(block, index) in blocks" :key="index" class="py-6 first:pt-5 last:pb-5">
                <h2
                  v-if="block.heading"
                  class="mb-3 flex items-center gap-2.5 text-base font-extrabold sm:text-lg"
                  style="color: var(--ink);"
                >
                  <span class="h-5 w-1 shrink-0 rounded-full bg-[#9E1B32]" aria-hidden="true" />
                  <span>{{ block.heading }}</span>
                </h2>
                <div class="space-y-2.5 ps-3.5">
                  <p
                    v-for="(line, lineIdx) in block.lines"
                    :key="lineIdx"
                    class="text-sm leading-8 sm:text-[15px]"
                    style="color: var(--muted);"
                  >
                    {{ line }}
                  </p>
                </div>
              </div>

              <div v-if="blocks.length === 0" class="py-10 text-center text-sm" style="color: var(--muted);">
                لا يوجد محتوى مضاف لهذه الصفحة حتى الآن.
              </div>
            </div>
          </article>

          <!-- Sticky Sidebar -->
          <aside class="space-y-5 lg:sticky lg:top-24 lg:col-span-4">
            <div
              class="overflow-hidden rounded-2xl border shadow-sm"
              style="border-color: var(--rule); background-color: var(--surface);"
            >
              <div class="border-b px-5 py-3.5" style="border-color: var(--rule);">
                <h3 class="text-sm font-extrabold">السياسات والمعلومات</h3>
              </div>
              <nav class="space-y-1 p-2.5" aria-label="روابط السياسات والمعلومات">
                <RouterLink
                  v-for="link in QUICK_LINKS"
                  :key="link.slug"
                  :to="link.to"
                  class="flex items-center gap-2.5 rounded-xl px-3.5 py-2.5 text-xs font-bold transition-colors sm:text-sm"
                  :class="link.slug === props.slug
                    ? 'bg-[#9E1B32] text-white shadow-sm'
                    : 'hover:bg-[#9E1B32]/8 hover:text-[#9E1B32]'"
                >
                  <component :is="link.icon" class="shrink-0 text-base" aria-hidden="true" />
                  <span>{{ pagesStore.pagesBySlug[link.slug]?.title || link.label }}</span>
                </RouterLink>
              </nav>
            </div>

            <div class="overflow-hidden rounded-2xl p-6 text-white shadow-sm" style="background-color: #162133;">
              <div class="inline-flex items-center gap-1.5 text-[11px] font-bold text-[#F3D58D]">
                <span class="h-1.5 w-1.5 rotate-45 bg-[#C99A3E]" aria-hidden="true" />
                <span>خدمة العملاء</span>
              </div>
              <h3 class="mt-2 text-base font-extrabold">هل لديك استفسار؟</h3>
              <p class="mt-1.5 text-xs leading-relaxed text-white/75">
                فريق مكتبة دار القاضي جاهز للرد على استفساراتكم حول الطلبات والشحن والمراجع القانونية.
              </p>
              <RouterLink
                to="/contact-us"
                class="btn-press mt-4 inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl bg-[#9E1B32] px-4 text-xs font-bold text-white transition-colors hover:bg-[#7D1426]"
              >
                <PhPhone weight="fill" class="text-sm" aria-hidden="true" />
                <span>تواصل معنا الآن</span>
              </RouterLink>
            </div>
          </aside>
        </div>
      </section>
    </main>

    <AppFooter />
  </div>
</template>
