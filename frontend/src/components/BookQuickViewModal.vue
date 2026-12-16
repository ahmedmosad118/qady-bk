<script setup>
import { PhCheckCircle, PhX } from '@phosphor-icons/vue'
import { computed, ref, watch } from 'vue'
import { useCartStore } from '@/stores/cart'
import { useCatalogStore } from '@/stores/catalog'
import { useUiStore } from '@/stores/ui'
import BookCover from './BookCover.vue'

const catalog = useCatalogStore()
const cart = useCartStore()
const ui = useUiStore()

const activeTab = ref('overview')

const isInStock = computed(() => {
  const b = catalog.activeModalBook
  if (!b) return false
  return b.in_stock !== false && (b.available_qty === undefined || Number(b.available_qty) > 0)
})

watch(
  () => catalog.activeModalBookId,
  () => {
    activeTab.value = 'overview'
  },
)

function addAndClose() {
  if (!catalog.activeModalBook || !isInStock.value) return
  cart.addItem(catalog.activeModalBook.id)
  ui.showToast(`تمت إضافة "${catalog.activeModalBook.title}" إلى السلة`)
  catalog.closeBookModal()
}
</script>

<template>
  <div
    v-if="catalog.activeModalBook"
    class="fixed inset-0 z-50 flex items-center justify-center p-4"
    role="dialog"
    aria-modal="true"
    :aria-label="catalog.activeModalBook.title"
  >
    <div class="absolute inset-0 bg-black/55 backdrop-blur-sm" @click="catalog.closeBookModal" />
    <div
      class="relative z-10 max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-3xl border p-6 shadow-2xl sm:p-8"
      style="border-color: var(--rule); background-color: var(--surface); color: var(--ink);"
    >
      <button
        type="button"
        aria-label="إغلاق المعاينة"
        class="cursor-pointer absolute top-5 end-5 rounded-xl p-2 hover:bg-black/5"
        @click="catalog.closeBookModal"
      >
        <PhX class="text-xl" aria-hidden="true" />
      </button>

      <div class="grid gap-6 md:grid-cols-12">
        <div class="md:col-span-4">
          <BookCover :book="catalog.activeModalBook" size-class="h-64 w-44" />
        </div>

        <div class="md:col-span-8">
          <span class="text-xs font-bold text-[#C99A3E]">{{ catalog.activeModalBook.category }}</span>
          <h2 class="mt-1 text-2xl font-bold">{{ catalog.activeModalBook.title }}</h2>
          <p class="mt-1 text-sm font-medium" style="color: var(--muted);">
            {{ catalog.activeModalBook.author }} · {{ catalog.activeModalBook.publisher }}
          </p>

          <!-- Tabs -->
          <div class="mt-5 flex gap-2 border-b pb-3" style="border-color: var(--rule);">
            <button
              type="button"
              class="cursor-pointer rounded-lg px-3.5 py-1.5 text-xs font-bold transition-colors"
              :class="activeTab === 'overview' ? 'bg-[#9E1B32] text-white' : 'hover:bg-black/5'"
              @click="activeTab = 'overview'"
            >
              نبذة ومواصفات
            </button>
            <button
              type="button"
              class="cursor-pointer rounded-lg px-3.5 py-1.5 text-xs font-bold transition-colors"
              :class="activeTab === 'toc' ? 'bg-[#9E1B32] text-white' : 'hover:bg-black/5'"
              @click="activeTab = 'toc'"
            >
              فهرس الكتاب
            </button>
          </div>

          <div v-if="activeTab === 'overview'" class="mt-4 space-y-4">
            <p class="text-sm leading-relaxed" style="color: var(--muted);">
              {{ catalog.activeModalBook.description }}
            </p>
            <div class="grid grid-cols-2 gap-3 rounded-2xl border p-3.5 text-xs sm:grid-cols-4" style="border-color: var(--rule); background-color: var(--paper);">
              <div>
                <span class="block" style="color: var(--muted);">سنة النشر</span>
                <strong class="mt-0.5 block">{{ catalog.activeModalBook.year }}</strong>
              </div>
              <div>
                <span class="block" style="color: var(--muted);">الصفحات</span>
                <strong class="mt-0.5 block">{{ catalog.activeModalBook.pages_count ?? catalog.activeModalBook.pages ?? '—' }}</strong>
              </div>
              <div>
                <span class="block" style="color: var(--muted);">المجلدات</span>
                <strong class="mt-0.5 block">{{ catalog.activeModalBook.volumes }}</strong>
              </div>
              <div>
                <span class="block" style="color: var(--muted);">ISBN</span>
                <strong class="mt-0.5 block" dir="ltr">{{ catalog.activeModalBook.isbn }}</strong>
              </div>
            </div>
          </div>

          <ul v-else class="mt-4 space-y-2.5 text-sm">
            <li
              v-for="(item, idx) in catalog.activeModalBook.toc"
              :key="idx"
              class="flex items-start gap-2 rounded-xl border p-2.5"
              style="border-color: var(--rule); background-color: var(--paper);"
            >
              <PhCheckCircle weight="fill" class="mt-0.5 shrink-0 text-[#9E1B32]" aria-hidden="true" />
              <span>{{ item }}</span>
            </li>
          </ul>

          <div class="mt-6 flex flex-wrap items-center justify-between gap-4 border-t pt-4" style="border-color: var(--rule);">
            <div>
              <span class="text-2xl font-bold text-[#9E1B32]">
                {{ cart.formatPrice(catalog.activeModalBook.price) }}
              </span>
              <span
                v-if="catalog.activeModalBook.oldPrice"
                class="ms-2 text-sm line-through"
                style="color: var(--muted);"
              >
                {{ cart.formatPrice(catalog.activeModalBook.oldPrice) }}
              </span>
              <p class="mt-1 text-xs font-bold" :class="isInStock ? 'text-emerald-700' : 'text-red-700'">
                {{ isInStock ? `متاح: ${catalog.activeModalBook.available_qty ?? 1} نسخة` : 'نفدت الكمية · Out of Stock' }}
              </p>
            </div>
            <button
              type="button"
              :disabled="!isInStock"
              class="btn-press rounded-xl px-6 py-3 text-sm font-bold transition-colors"
              :class="isInStock ? 'cursor-pointer bg-[#9E1B32] text-white hover:bg-[#7D1426]' : 'cursor-not-allowed bg-black/10 text-black/45'"
              @click="addAndClose"
            >
              {{ isInStock ? 'أضف للسلة' : 'غير متوفر حالياً' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
