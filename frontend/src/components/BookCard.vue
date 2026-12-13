<script setup>
import { PhHeart } from '@phosphor-icons/vue'
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { useCartStore } from '@/stores/cart'
import { useCatalogStore } from '@/stores/catalog'
import { useUiStore } from '@/stores/ui'
import BookCover from './BookCover.vue'

const props = defineProps({
  book: {
    type: Object,
    required: true,
  },
})

const router = useRouter()
const catalog = useCatalogStore()
const cart = useCartStore()
const ui = useUiStore()

function openBookDetails() {
  router.push({ name: 'book-detail', params: { id: props.book.id } })
}

const isWished = computed(() => catalog.isWishlisted(props.book.id))
const isInStock = computed(() => props.book.in_stock !== false && (props.book.available_qty === undefined || Number(props.book.available_qty) > 0))

function handleToggleWishlist() {
  const added = catalog.toggleWishlist(props.book.id)
  ui.showToast(added ? 'تمت إضافة الكتاب إلى المحفوظة' : 'تمت إزالة الكتاب من المحفوظة')
}

function handleAddToCart() {
  if (!isInStock.value) return
  cart.addItem(props.book.id)
  ui.showToast(`تمت إضافة "${props.book.title}" إلى السلة`)
}
</script>

<template>
  <article
    class="book-card flex flex-col justify-between rounded-2xl border p-5 transition-shadow hover:shadow-lg"
    style="border-color: var(--rule); background-color: var(--surface);"
  >
    <div>
      <div class="flex items-center justify-between gap-2">
        <span
          v-if="isInStock"
          class="rounded-lg px-2.5 py-1 text-[11px] font-bold"
          style="background-color: var(--badge-success-bg); color: var(--badge-success-ink);"
        >
          متاح: {{ book.available_qty ?? 1 }} نسخة
        </span>
        <span
          v-else
          class="rounded-lg px-2.5 py-1 text-[11px] font-bold"
          style="background-color: var(--badge-danger-bg); color: var(--badge-danger-ink);"
        >
          نفدت الكمية · Out of Stock
        </span>

        <button
          type="button"
          :aria-label="`حفظ ${book.title} في المفضلة`"
          class="cursor-pointer rounded-lg p-1.5 transition-colors hover:bg-black/5"
          @click="handleToggleWishlist"
        >
          <PhHeart
            :weight="isWished ? 'fill' : 'regular'"
            class="text-lg"
            :class="isWished ? 'text-[#9E1B32]' : ''"
            aria-hidden="true"
          />
        </button>
      </div>

      <div class="my-5 cursor-pointer" @click="openBookDetails">
        <BookCover :book="book" size-class="h-52 w-36" />
      </div>

      <span class="text-xs font-semibold" style="color: var(--gold-ink);">{{ book.category }}</span>
      <h3 class="mt-1 line-clamp-2 text-base font-bold leading-snug">
        <button
          type="button"
          class="cursor-pointer text-start hover:text-[#9E1B32]"
          @click="openBookDetails"
        >
          {{ book.title }}
        </button>
      </h3>
      <p class="mt-1 line-clamp-1 text-xs" style="color: var(--muted);">{{ book.author }}</p>
      <p class="mt-0.5 line-clamp-1 text-xs" style="color: var(--muted);">
        {{ book.publisher }} · {{ book.year }}
      </p>
    </div>

    <div class="mt-5 border-t pt-4" style="border-color: var(--rule);">
      <div class="flex items-baseline justify-between gap-2">
        <div>
          <span class="text-lg font-bold" style="color: var(--accent);">{{ cart.formatPrice(book.price) }}</span>
          <span
            v-if="book.oldPrice"
            class="ms-1.5 text-xs line-through"
            style="color: var(--muted);"
          >
            {{ cart.formatPrice(book.oldPrice) }}
          </span>
        </div>
        <span class="text-xs" style="color: var(--muted);">{{ book.volumes }}</span>
      </div>

      <div class="mt-3 flex gap-2">
        <button
          type="button"
          :disabled="!isInStock"
          class="btn-press flex-1 rounded-xl py-2.5 text-xs font-semibold transition-colors"
          :class="isInStock ? 'cursor-pointer bg-[#9E1B32] text-white hover:bg-[#7D1426]' : 'cursor-not-allowed'"
          :style="isInStock ? {} : { backgroundColor: 'var(--sheet)', color: 'var(--muted)' }"
          @click="handleAddToCart"
        >
          {{ isInStock ? 'أضف للسلة' : 'غير متوفر حالياً' }}
        </button>
        <button
          type="button"
          :aria-label="`تفاصيل ${book.title}`"
          class="btn-press cursor-pointer rounded-xl border px-3 py-2.5 text-xs font-semibold hover:border-[#9E1B32] hover:text-[#9E1B32]"
          style="border-color: var(--rule-strong); background-color: var(--paper);"
          @click="openBookDetails"
        >
          التفاصيل
        </button>
      </div>
    </div>
  </article>
</template>
