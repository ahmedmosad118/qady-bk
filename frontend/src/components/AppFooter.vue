<script setup>
import { PhEnvelopeSimple, PhMapPin, PhPhone } from '@phosphor-icons/vue'
import { computed, onMounted } from 'vue'
import { usePagesStore } from '@/stores/pages'
import { DEFAULT_FOOTER_SECTION, useSectionsStore } from '@/stores/sections'

const sectionsStore = useSectionsStore()
const pagesStore = usePagesStore()
const logoSrc = `${import.meta.env.BASE_URL}logo.png`

onMounted(() => {
  sectionsStore.fetchSections()
  pagesStore.fetchPages()
})

const footerData = computed(() => ({
  ...DEFAULT_FOOTER_SECTION.data,
  ...(sectionsStore.footerSection?.data || {}),
}))

const highlights = computed(() => {
  const list = footerData.value.highlights
  return Array.isArray(list) ? list.map((line) => String(line || '').trim()).filter(Boolean) : []
})

const phoneNumber = computed(() =>
  String(pagesStore.contact?.phone || footerData.value.phone || '').trim(),
)
const addressText = computed(() =>
  String(pagesStore.contact?.address || footerData.value.address || '').trim(),
)
const emailAddress = computed(() =>
  String(pagesStore.contact?.email || '').trim(),
)
</script>

<template>
  <footer
    id="footer-about"
    class="border-t px-4 py-12 pb-28 sm:px-6 md:pb-12"
    style="border-color: var(--rule); background-color: #162133; color: #FAF8F4;"
  >
    <div class="mx-auto grid max-w-7xl gap-8 md:grid-cols-12">
      <div class="md:col-span-4">
        <div class="flex items-center gap-3">
          <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white p-1.5 ring-1 ring-[#C99A3E]/40">
            <img :src="logoSrc" alt="شعار مكتبة دار القاضي" class="h-full w-full object-contain" />
          </div>
          <div v-if="footerData.headline">
            <span class="block text-base font-bold leading-snug sm:text-lg">{{ footerData.headline }}</span>
          </div>
        </div>

        <ul v-if="highlights.length > 0" class="mt-4 space-y-1 text-xs font-semibold text-[#C99A3E]/95 sm:text-sm">
          <li v-for="(line, idx) in highlights" :key="`fh-${idx}`">{{ line }}</li>
        </ul>

        <p v-if="footerData.description" class="mt-3 max-w-lg text-xs leading-relaxed text-white/80 sm:text-sm">
          {{ footerData.description }}
        </p>

        <p v-if="footerData.tagline" class="mt-2.5 text-xs font-bold text-white/95 sm:text-sm">
          {{ footerData.tagline }}
        </p>
      </div>

      <div class="md:col-span-2">
        <h4 class="text-sm font-bold text-[#C99A3E]">روابط سريعة</h4>
        <ul class="mt-3 space-y-2 text-sm text-white/80">
          <li><RouterLink to="/#categories" class="transition-colors hover:text-white">الأقسام القانونية</RouterLink></li>
          <li><RouterLink :to="{ name: 'category' }" class="transition-colors hover:text-white">الفهرس الكامل</RouterLink></li>
          <li><RouterLink to="/about-us" class="transition-colors hover:text-white">عن المكتبة</RouterLink></li>
          <li><RouterLink to="/contact-us" class="transition-colors hover:text-white">تواصل معنا</RouterLink></li>
          <li><RouterLink to="/auth" class="transition-colors hover:text-[#C99A3E]">حسابي / تسجيل الدخول</RouterLink></li>
        </ul>
      </div>

      <div class="md:col-span-3">
        <h4 class="text-sm font-bold text-[#C99A3E]">السياسات والأحكام</h4>
        <ul class="mt-3 space-y-2 text-sm text-white/80">
          <li><RouterLink to="/terms-and-conditions" class="transition-colors hover:text-white">الشروط والأحكام</RouterLink></li>
          <li><RouterLink to="/delivery-policy" class="transition-colors hover:text-white">سياسة الشحن والتوصيل</RouterLink></li>
          <li><RouterLink to="/refund-policy" class="transition-colors hover:text-white">سياسة الاستبدال والاسترجاع</RouterLink></li>
        </ul>
        <p
          v-if="pagesStore.pricingCurrencyNote"
          class="mt-4 rounded-xl border border-[#C99A3E]/30 bg-white/5 px-3 py-2 text-xs leading-relaxed text-[#F3D58D]"
        >
          {{ pagesStore.pricingCurrencyNote }}
        </p>
      </div>

      <div class="md:col-span-3">
        <h4 class="text-sm font-bold text-[#C99A3E]">التواصل والمقر</h4>
        <ul class="mt-3 space-y-2.5 text-sm text-white/80">
          <li v-if="addressText" class="flex items-start gap-2">
            <PhMapPin weight="fill" class="mt-0.5 shrink-0 text-[#C99A3E]" aria-hidden="true" />
            <span>{{ addressText }}</span>
          </li>
          <li v-if="phoneNumber">
            <a :href="`tel:${phoneNumber}`" class="inline-flex items-center gap-2 transition-colors hover:text-white">
              <PhPhone weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
              <span dir="ltr">{{ phoneNumber }}</span>
            </a>
          </li>
          <li v-if="emailAddress">
            <a :href="`mailto:${emailAddress}`" class="inline-flex items-center gap-2 transition-colors hover:text-white">
              <PhEnvelopeSimple weight="fill" class="shrink-0 text-[#C99A3E]" aria-hidden="true" />
              <span dir="ltr" class="break-all">{{ emailAddress }}</span>
            </a>
          </li>
        </ul>
      </div>
    </div>

    <div class="mx-auto mt-10 flex max-w-7xl flex-col items-center justify-between gap-3 border-t border-white/10 pt-6 text-xs text-white/60 sm:flex-row">
      <p>© 2026 <a href="https://wa.me/201122348365" target="_blank" rel="noopener noreferrer" class="font-semibold text-white/85 underline-offset-4 transition-colors hover:text-[#C99A3E] hover:underline">DY Solutions</a>. جميع الحقوق محفوظة.</p>
      <p v-if="footerData.bottom_tagline">{{ footerData.bottom_tagline }}</p>
    </div>
  </footer>
</template>
