<script setup>
import { PhArrowLeft, PhScales } from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

const props = defineProps({
  section: {
    type: Object,
    required: true,
  },
})

const logoSrc = `${import.meta.env.BASE_URL}logo.png`
const imageFailed = ref(false)

const imageUrl = computed(() => props.section.image_url || props.section.banner_image_url || null)

watch(imageUrl, () => {
  imageFailed.value = false
})

const hasImage = computed(() => Boolean(imageUrl.value) && !imageFailed.value)

const paragraphs = computed(() => {
  const raw = String(props.section.body || props.section.subtitle || '').trim()
  if (!raw) return []
  return raw
    .split(/\r?\n+/)
    .map((line) => line.trim())
    .filter(Boolean)
})

const leadParagraph = computed(() => paragraphs.value[0] || '')
const restParagraphs = computed(() => paragraphs.value.slice(1))

const titleText = computed(() => String(props.section.title || '').trim())
const eyebrowText = computed(() => String(props.section.headline || '').trim())
const showEyebrow = computed(() => Boolean(eyebrowText.value) && eyebrowText.value !== titleText.value)
const fallbackEyebrow = computed(() => (titleText.value !== 'عن المكتبة' ? 'عن المكتبة' : ''))
const resolvedEyebrow = computed(() => (showEyebrow.value ? eyebrowText.value : fallbackEyebrow.value))

const ctaLabel = computed(() => String(props.section.cta_label || '').trim())
const targetLink = computed(() => props.section.resolved_link || null)
const isExternalLink = computed(() => Boolean(targetLink.value) && /^https?:\/\//i.test(targetLink.value))
const showCta = computed(() => Boolean(ctaLabel.value && targetLink.value))
</script>

<template>
  <section id="about" class="mx-auto my-12 max-w-7xl px-4 sm:my-16 sm:px-6">
    <div
      class="overflow-hidden rounded-3xl border shadow-sm"
      style="border-color: var(--rule); background-color: var(--surface);"
    >
      <!-- Subtle Crimson-Gold Editorial Top Accent -->
      <div class="h-1 w-full bg-gradient-to-l from-[#9E1B32] via-[#C99A3E] to-[#9E1B32]" aria-hidden="true" />

      <!-- Mode 1: Image + Editorial Text -->
      <div
        v-if="hasImage"
        class="grid items-stretch gap-8 p-6 sm:p-10 lg:grid-cols-12 lg:gap-10 lg:p-12"
      >
        <div class="flex flex-col justify-center lg:col-span-7">
          <div
            v-if="resolvedEyebrow"
            class="inline-flex w-fit items-center gap-2 rounded-full border px-3.5 py-1 text-xs font-bold text-[#9E1B32]"
            style="border-color: rgba(201, 154, 62, 0.45); background-color: var(--paper);"
          >
            <span class="h-1.5 w-1.5 rotate-45 bg-[#C99A3E]" aria-hidden="true" />
            <span>{{ resolvedEyebrow }}</span>
          </div>

          <h2 class="mt-3 text-2xl font-black leading-snug tracking-tight sm:text-3xl lg:text-4xl">
            {{ titleText }}
          </h2>

          <div class="mt-4 flex items-center gap-2" aria-hidden="true">
            <span class="h-0.5 w-12 rounded-full bg-[#C99A3E]" />
            <span class="h-1.5 w-1.5 rotate-45 bg-[#9E1B32]" />
          </div>

          <p
            v-if="leadParagraph"
            class="mt-5 text-base font-bold leading-relaxed sm:text-lg"
            style="color: var(--ink);"
          >
            {{ leadParagraph }}
          </p>

          <div
            v-if="restParagraphs.length > 0"
            class="mt-3.5 space-y-2.5 text-sm leading-8 sm:text-[15px]"
            style="color: color-mix(in srgb, var(--ink) 80%, transparent);"
          >
            <p v-for="(paragraph, idx) in restParagraphs" :key="`about-p-${idx}`">
              {{ paragraph }}
            </p>
          </div>

          <div v-if="showCta" class="mt-7">
            <a
              v-if="isExternalLink"
              :href="targetLink"
              target="_blank"
              rel="noopener noreferrer"
              class="btn-press group inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-6 py-3 text-sm font-bold text-white shadow-md shadow-[#9E1B32]/20 transition-colors hover:bg-[#7D1426]"
            >
              <span>{{ ctaLabel }}</span>
              <PhArrowLeft class="text-base transition-transform group-hover:-translate-x-0.5" aria-hidden="true" />
            </a>
            <RouterLink
              v-else
              :to="targetLink"
              class="btn-press group inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-6 py-3 text-sm font-bold text-white shadow-md shadow-[#9E1B32]/20 transition-colors hover:bg-[#7D1426]"
            >
              <span>{{ ctaLabel }}</span>
              <PhArrowLeft class="text-base transition-transform group-hover:-translate-x-0.5" aria-hidden="true" />
            </RouterLink>
          </div>
        </div>

        <div class="lg:col-span-5">
          <div
            class="h-full min-h-[260px] overflow-hidden rounded-2xl border p-2 shadow-sm"
            style="border-color: rgba(201, 154, 62, 0.35); background-color: var(--paper);"
          >
            <div class="h-full min-h-[244px] w-full overflow-hidden rounded-xl bg-[#F3EFE6]">
              <img
                :src="imageUrl"
                :alt="titleText"
                loading="lazy"
                decoding="async"
                class="h-full w-full object-cover transition-transform duration-500 hover:scale-[1.03]"
                @error="imageFailed = true"
              />
            </div>
          </div>
        </div>
      </div>

      <!-- Mode 2: Text-Only (Dark Navy Identity Panel + Clean Editorial Text Column) -->
      <div v-else class="grid items-stretch lg:grid-cols-12">
        <!-- Brand Identity Panel -->
        <div
          class="relative flex flex-col justify-between overflow-hidden p-8 text-white sm:p-10 lg:col-span-5"
          style="background: linear-gradient(155deg, #162133 0%, #1C2B42 60%, #4A111D 100%);"
        >
          <div
            class="pointer-events-none absolute -bottom-16 -end-16 h-56 w-56 rounded-full bg-[#C99A3E]/10 blur-2xl"
            aria-hidden="true"
          />

          <div class="relative z-10">
            <div class="flex items-center gap-3.5">
              <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white p-2 shadow-md ring-1 ring-[#C99A3E]/50">
                <img :src="logoSrc" alt="شعار مكتبة دار القاضي" class="h-full w-full object-contain" />
              </div>
              <div
                v-if="resolvedEyebrow"
                class="inline-flex items-center gap-1.5 rounded-full border border-[#C99A3E]/45 bg-white/5 px-3 py-1 text-xs font-bold text-[#E6C374]"
              >
                <span class="h-1.5 w-1.5 rotate-45 bg-[#C99A3E]" aria-hidden="true" />
                <span>{{ resolvedEyebrow }}</span>
              </div>
            </div>

            <h2 class="mt-6 text-2xl font-black leading-snug tracking-tight text-white sm:text-3xl">
              {{ titleText }}
            </h2>

            <div class="mt-4 flex items-center gap-2" aria-hidden="true">
              <span class="h-0.5 w-12 rounded-full bg-[#C99A3E]" />
              <span class="h-1.5 w-1.5 rotate-45 bg-white/75" />
            </div>
          </div>

          <div class="relative z-10 mt-8 flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 backdrop-blur-xs">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#C99A3E]/20 text-[#E6C374]">
              <PhScales weight="fill" class="text-lg" aria-hidden="true" />
            </span>
            <div class="text-xs">
              <p class="font-bold text-white">+30 عاماً من النشر القانوني</p>
              <p class="mt-0.5 text-white/70">موسوعات · شروح قوانين · رسائل علمية</p>
            </div>
          </div>
        </div>

        <!-- Editorial Copy Column -->
        <div class="flex flex-col justify-center p-6 sm:p-10 lg:col-span-7 lg:p-12">
          <p
            v-if="leadParagraph"
            class="text-base font-bold leading-relaxed sm:text-lg"
            style="color: var(--ink);"
          >
            {{ leadParagraph }}
          </p>

          <div
            v-if="restParagraphs.length > 0"
            class="mt-4 space-y-3 text-sm leading-8 sm:text-[15px]"
            style="color: color-mix(in srgb, var(--ink) 80%, transparent);"
          >
            <p v-for="(paragraph, idx) in restParagraphs" :key="`about-copy-p-${idx}`">
              {{ paragraph }}
            </p>
          </div>

          <div v-if="showCta" class="mt-7">
            <a
              v-if="isExternalLink"
              :href="targetLink"
              target="_blank"
              rel="noopener noreferrer"
              class="btn-press group inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-6 py-3 text-sm font-bold text-white shadow-md shadow-[#9E1B32]/20 transition-colors hover:bg-[#7D1426]"
            >
              <span>{{ ctaLabel }}</span>
              <PhArrowLeft class="text-base transition-transform group-hover:-translate-x-0.5" aria-hidden="true" />
            </a>
            <RouterLink
              v-else
              :to="targetLink"
              class="btn-press group inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-6 py-3 text-sm font-bold text-white shadow-md shadow-[#9E1B32]/20 transition-colors hover:bg-[#7D1426]"
            >
              <span>{{ ctaLabel }}</span>
              <PhArrowLeft class="text-base transition-transform group-hover:-translate-x-0.5" aria-hidden="true" />
            </RouterLink>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
