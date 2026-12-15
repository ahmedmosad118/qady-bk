<script setup>
import { computed, onMounted } from 'vue'
import {
  PhBookOpenText,
  PhCompass,
  PhMapPin,
  PhMoon,
  PhScales,
  PhSparkle,
  PhSun,
  PhTruck,
  PhWrench,
} from '@phosphor-icons/vue'
import { useUiStore } from '@/stores/ui'

const props = defineProps({
  mode: {
    type: String,
    default: 'coming_soon',
  },
  message: {
    type: String,
    default: '',
  },
})

const ui = useUiStore()
const isMaintenance = computed(() => props.mode === 'maintenance')

const badgeLabel = computed(() =>
  isMaintenance.value ? 'صيانة مجدولة — نعود قريبًا' : 'قريبًا — الافتتاح الرقمي للمتجر'
)

const displayMessage = computed(() => {
  const custom = String(props.message || '').trim()
  if (custom) return custom
  return isMaintenance.value
    ? 'نُجري حاليًا أعمال صيانة وتحديث لتحسين جودة الخدمة واستقرار المتجر. شكرًا لتفهمكم، وسنعود للعمل خلال وقت قصير.'
    : 'نضع اللمسات الأخيرة على متجرنا الإلكتروني الجديد لتوفير موسوعات الفقه والقضاء، شروح القوانين، وكتب الدفوع والمرافعات بتجربة تصفح وطلب سريعة وآمنة.'
})

const statusChipLabel = computed(() => (isMaintenance.value ? 'صيانة' : 'قريبًا'))

const highlights = [
  {
    icon: PhBookOpenText,
    title: 'موسوعات وشروح معتمدة',
    description: 'إصدارات قانونية محققة ومراجع فقهية وقضائية منتقاة بعناية.',
  },
  {
    icon: PhScales,
    title: 'تصنيف قانوني دقيق',
    description: 'تصفح منظم لأفرع القانون المدني والجنائي والتجاري والإداري.',
  },
  {
    icon: PhTruck,
    title: 'شحن لجميع المحافظات',
    description: 'تجهيز وتغليف آمن وتوصيل مباشر إلى مكتبك أو منزلك.',
  },
]

onMounted(() => {
  document.title = isMaintenance.value
    ? 'صيانة المتجر | مكتبة دار القاضي للإصدارات القانونية'
    : 'قريبًا | مكتبة دار القاضي للإصدارات القانونية'
})
</script>

<template>
  <div class="min-h-screen flex flex-col editorial-grid-bg bg-[var(--paper)] text-[var(--ink)]">
    <!-- Top Header -->
    <header class="w-full border-b border-[var(--rule)] bg-[var(--surface)]/80 backdrop-blur-md">
      <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 sm:h-20 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
          <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-[var(--sheet)] border border-[var(--rule)] flex items-center justify-center p-1.5 shrink-0">
            <img
              src="/logo.png"
              alt="شعار مكتبة دار القاضي"
              class="w-full h-full object-contain"
            />
          </div>
          <div class="min-w-0">
            <p class="text-sm sm:text-base font-bold tracking-tight text-[var(--ink)] truncate">
              مكتبة دار القاضي
            </p>
            <p class="text-xs text-[var(--muted)] truncate">
              للإصدارات والموسوعات القانونية
            </p>
          </div>
        </div>

        <button
          type="button"
          class="btn-press cursor-pointer inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-[var(--rule-strong)] bg-[var(--surface)] hover:bg-[var(--sheet)] text-xs sm:text-sm font-medium text-[var(--ink)] shrink-0"
          :aria-label="ui.isDark ? 'التبديل إلى الوضع النهاري' : 'التبديل إلى الوضع الليلي'"
          @click="ui.toggleTheme()"
        >
          <PhSun v-if="ui.isDark" :size="18" weight="duotone" class="text-[var(--gold)]" aria-hidden="true" />
          <PhMoon v-else :size="18" weight="duotone" class="text-[var(--accent)]" aria-hidden="true" />
          <span class="hidden sm:inline">{{ ui.isDark ? 'الوضع النهاري' : 'الوضع الليلي' }}</span>
        </button>
      </div>
    </header>

    <!-- Main Editorial Hero -->
    <main class="flex-1 flex items-center py-10 sm:py-16 lg:py-20">
      <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-center">
          <!-- Right Column: Editorial Copy & Value Props -->
          <div class="lg:col-span-7 space-y-7">
            <div class="inline-flex items-center gap-2.5 px-3.5 py-1.5 rounded-full border border-[var(--gold)]/40 bg-[var(--sheet)] text-xs sm:text-sm font-semibold text-[var(--gold-ink)]">
              <span class="w-2 h-2 rounded-full bg-[var(--accent)] animate-pulse motion-reduce:animate-none" aria-hidden="true" />
              <PhWrench v-if="isMaintenance" :size="15" weight="fill" class="text-[var(--gold)]" aria-hidden="true" />
              <PhSparkle v-else :size="15" weight="fill" class="text-[var(--gold)]" aria-hidden="true" />
              <span>{{ badgeLabel }}</span>
            </div>

            <div class="space-y-4">
              <h1 class="text-3xl sm:text-4xl lg:text-5xl font-bold leading-tight text-[var(--ink)]">
                منصة <span class="text-[var(--accent)]">دار القاضي</span> الرقمية
                <span class="block mt-1.5 text-xl sm:text-2xl lg:text-3xl font-semibold text-[var(--muted)]">
                  {{ isMaintenance ? 'نعمل حاليًا على تحديث المتجر وتحسين الأداء' : 'قريبًا بحلّة تليق بالباحثين والقانونيين' }}
                </span>
              </h1>

              <p class="text-base sm:text-lg leading-relaxed text-[var(--muted)] max-w-2xl whitespace-pre-line">
                {{ displayMessage }}
              </p>
            </div>

            <!-- Highlights Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2">
              <article
                v-for="item in highlights"
                :key="item.title"
                class="rounded-2xl border border-[var(--rule)] bg-[var(--surface)] p-4 sm:p-5 transition-colors duration-200 hover:border-[var(--gold)]/60"
              >
                <div class="w-10 h-10 rounded-xl bg-[var(--sheet)] border border-[var(--rule)] flex items-center justify-center mb-3">
                  <component
                    :is="item.icon"
                    :size="20"
                    weight="duotone"
                    class="text-[var(--accent)]"
                    aria-hidden="true"
                  />
                </div>
                <h2 class="text-sm font-bold text-[var(--ink)] mb-1">
                  {{ item.title }}
                </h2>
                <p class="text-xs leading-relaxed text-[var(--muted)]">
                  {{ item.description }}
                </p>
              </article>
            </div>

            <!-- Location & Readiness Strip -->
            <div class="flex flex-wrap items-center gap-3 pt-2 text-xs sm:text-sm text-[var(--muted)]">
              <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[var(--surface)] border border-[var(--rule)]">
                <PhMapPin :size="16" weight="duotone" class="text-[var(--accent)] shrink-0" aria-hidden="true" />
                <span>المقر الرئيسي: وسط البلد، القاهرة</span>
              </div>
              <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[var(--surface)] border border-[var(--rule)]">
                <PhCompass :size="16" weight="duotone" class="text-[var(--gold-ink)] shrink-0" aria-hidden="true" />
                <span>يجري تجهيز الفهرس والطلبات الإلكترونية</span>
              </div>
            </div>
          </div>

          <!-- Left Column: Signature 3D Editorial Book Showcase -->
          <div class="lg:col-span-5 flex justify-center lg:justify-end">
            <div class="w-full max-w-sm">
              <div class="book-card relative rounded-3xl border border-[var(--rule)] bg-[var(--sheet)] p-6 sm:p-8">
                <div class="book-cover-3d rounded-2xl bg-gradient-to-br from-[#5E101E] via-[#7D1426] to-[#162133] p-6 sm:p-7 text-white min-h-[340px] flex flex-col justify-between">
                  <div class="book-ribbon" aria-hidden="true" />
                  <div class="book-inner-frame rounded-xl p-5 flex-1 flex flex-col justify-between">
                    <div class="flex items-center justify-between gap-2 text-[11px] tracking-wide text-[#E5BD63] font-semibold">
                      <span>دار القاضي</span>
                      <span>الإصدار الرقمي ٢٠٢٦</span>
                    </div>

                    <div class="my-6 flex flex-col items-center text-center gap-4">
                      <div class="w-16 h-16 rounded-2xl bg-white/10 backdrop-blur-sm border border-[#C99A3E]/40 flex items-center justify-center p-2.5">
                        <img
                          src="/logo.png"
                          alt="شعار دار القاضي"
                          class="w-full h-full object-contain"
                        />
                      </div>
                      <div>
                        <p class="text-xl sm:text-2xl font-bold leading-snug text-white">
                          المتجر الإلكتروني
                        </p>
                        <p class="text-xs sm:text-sm text-white/80 mt-1">
                          موسوعات الفقه والقضاء وشروح القوانين
                        </p>
                      </div>
                    </div>

                    <div class="pt-4 border-t border-[#C99A3E]/30 flex items-center justify-between text-xs text-white/85">
                      <span>وسط البلد — القاهرة</span>
                      <span class="px-2.5 py-0.5 rounded-full bg-[#C99A3E]/20 border border-[#C99A3E]/50 text-[#E5BD63] font-semibold">
                        {{ statusChipLabel }}
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </main>

    <!-- Footer -->
    <footer class="border-t border-[var(--rule)] bg-[var(--surface)]/70 py-4">
      <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-[var(--muted)]">
        <p>© 2026 <a href="https://wa.me/201122348365" target="_blank" rel="noopener noreferrer" class="font-semibold text-[var(--ink)] underline-offset-4 transition-colors hover:text-[#9E1B32] hover:underline">DY Solutions</a>. جميع الحقوق محفوظة.</p>
        <p>وسط البلد، القاهرة</p>
      </div>
    </footer>
  </div>
</template>
