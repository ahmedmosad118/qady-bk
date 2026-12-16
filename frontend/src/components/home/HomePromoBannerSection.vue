<script setup>
import { PhArrowLeft } from '@phosphor-icons/vue'
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

const props = defineProps({
  section: {
    type: Object,
    required: true,
  },
  isHero: {
    type: Boolean,
    default: false,
  },
})

const hasMedia = computed(() => {
  if (props.section.media_type === 'video') {
    return Boolean(props.section.banner_video_url)
  }
  return Boolean(props.section.banner_image_url)
})

const targetLink = computed(() => props.section.resolved_link || '/category')
const isExternalLink = computed(() => /^https?:\/\//i.test(targetLink.value))
const showSubline = computed(
  () => Boolean(props.section.title && props.section.headline && props.section.title !== props.section.headline),
)
</script>

<template>
  <!-- Full-width Hero Promo Banner -->
  <section v-if="isHero" class="relative overflow-hidden">
    <div class="relative block min-h-[340px] w-full overflow-hidden bg-[#162133] sm:min-h-[420px] lg:min-h-[470px]">
      <video
        v-if="section.media_type === 'video' && section.banner_video_url"
        :src="section.banner_video_url"
        autoplay
        muted
        loop
        playsinline
        preload="metadata"
        :aria-label="section.title"
        class="absolute inset-0 h-full w-full object-cover"
      />
      <img
        v-else-if="section.banner_image_url"
        :src="section.banner_image_url"
        :alt="section.title"
        loading="eager"
        decoding="async"
        class="absolute inset-0 h-full w-full object-cover"
      />
      <div
        v-else
        class="absolute inset-0 bg-gradient-to-br from-[#162133] via-[#5E101E] to-[#9E1B32]"
        aria-hidden="true"
      />

      <div
        class="absolute inset-0"
        :class="hasMedia ? 'bg-gradient-to-b from-black/45 via-black/50 to-black/60' : 'bg-black/20'"
        aria-hidden="true"
      />

      <div class="relative z-10 mx-auto flex min-h-[inherit] max-w-4xl flex-col items-center justify-center px-4 py-14 text-center text-white sm:px-6">
        <h1 class="text-3xl font-black leading-tight tracking-tight text-white drop-shadow-sm sm:text-4xl lg:text-5xl">
          {{ section.headline || section.title }}
        </h1>

        <p
          v-if="showSubline"
          class="mt-3 max-w-2xl text-sm font-medium text-white/85 sm:text-base"
        >
          {{ section.title }}
        </p>

        <a
          v-if="isExternalLink"
          :href="targetLink"
          target="_blank"
          rel="noopener noreferrer"
          class="btn-press group mt-6 inline-flex min-h-11 items-center gap-2 rounded-full border border-[#C99A3E]/70 bg-[#9E1B32] px-8 py-2.5 text-sm font-bold text-white shadow-lg transition-all hover:-translate-y-0.5 hover:bg-[#7D1426]"
        >
          <span>{{ section.cta_label || 'تسوق الآن' }}</span>
          <PhArrowLeft class="text-sm transition-transform group-hover:-translate-x-0.5" aria-hidden="true" />
        </a>

        <RouterLink
          v-else
          :to="targetLink"
          class="btn-press group mt-6 inline-flex min-h-11 items-center gap-2 rounded-full border border-[#C99A3E]/70 bg-[#9E1B32] px-8 py-2.5 text-sm font-bold text-white shadow-lg transition-all hover:-translate-y-0.5 hover:bg-[#7D1426]"
        >
          <span>{{ section.cta_label || 'تسوق الآن' }}</span>
          <PhArrowLeft class="text-sm transition-transform group-hover:-translate-x-0.5" aria-hidden="true" />
        </RouterLink>
      </div>
    </div>
  </section>

  <!-- Contained Mid-Page Editorial Promo Banner with Fine Gold Inner Frame -->
  <section v-else class="mx-auto my-10 max-w-7xl px-4 sm:my-14 sm:px-6">
    <div
      class="relative overflow-hidden rounded-2xl p-2 shadow-md sm:p-2.5"
      :class="hasMedia ? 'bg-[#162133]' : 'bg-gradient-to-l from-[#7D1426] via-[#9E1B32] to-[#7D1426]'"
    >
      <template v-if="hasMedia">
        <video
          v-if="section.media_type === 'video' && section.banner_video_url"
          :src="section.banner_video_url"
          autoplay
          muted
          loop
          playsinline
          preload="metadata"
          :aria-label="section.title"
          class="absolute inset-0 h-full w-full object-cover"
        />
        <img
          v-else-if="section.banner_image_url"
          :src="section.banner_image_url"
          :alt="section.title"
          loading="lazy"
          decoding="async"
          class="absolute inset-0 h-full w-full object-cover"
        />
        <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/50 to-black/35" aria-hidden="true" />
      </template>

      <div class="relative z-10 flex flex-col items-center justify-center rounded-xl border border-[#C99A3E]/55 px-6 py-8 text-center text-white sm:py-10">
        <h2 class="text-xl font-black leading-snug tracking-tight sm:text-3xl">
          {{ section.headline || section.title }}
        </h2>

        <p
          v-if="showSubline"
          class="mt-2 max-w-xl text-xs font-medium text-white/85 sm:text-sm"
        >
          {{ section.title }}
        </p>

        <a
          v-if="isExternalLink"
          :href="targetLink"
          target="_blank"
          rel="noopener noreferrer"
          class="btn-press mt-5 inline-flex min-h-10 items-center gap-2 rounded-lg bg-[#C99A3E] px-7 py-2 text-xs font-extrabold text-[#18181B] shadow-md transition-all hover:-translate-y-0.5 hover:bg-[#D8AD53] sm:text-sm"
        >
          <span>{{ section.cta_label || 'اطلب الآن' }}</span>
        </a>

        <RouterLink
          v-else
          :to="targetLink"
          class="btn-press mt-5 inline-flex min-h-10 items-center gap-2 rounded-lg bg-[#C99A3E] px-7 py-2 text-xs font-extrabold text-[#18181B] shadow-md transition-all hover:-translate-y-0.5 hover:bg-[#D8AD53] sm:text-sm"
        >
          <span>{{ section.cta_label || 'اطلب الآن' }}</span>
        </RouterLink>
      </div>
    </div>
  </section>
</template>
