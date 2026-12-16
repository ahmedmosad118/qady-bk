<script setup>
import { PhHeart } from '@phosphor-icons/vue'
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import BookCover from '@/components/BookCover.vue'
import { useCartStore } from '@/stores/cart'
import { useCatalogStore } from '@/stores/catalog'
import { useUiStore } from '@/stores/ui'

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

const isWished = computed(() => catalog.isWishlisted(props.book.id))
const isInStock = computed(
  () =>
    props.book.in_stock !== false &&
    (props.book.available_qty === undefined || Number(props.book.available_qty) > 0),
)

function openBookDetails() {
  router.push({ name: 'book-detail', params: { id: props.book.id } })
}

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
    class="book-card flex flex-col overflow-hidden rounded-2xl border transition-all duration-300 hover:-translate-y-1 hover:shadow-lg"
    style="border-color: var(--rule); background-color: var(--surface);"
  >
    <!-- Cover Stage -->
    <div
      class="relative flex cursor-pointer items-center justify-center bg-[#FAF8F4] px-5 py-6 dark:bg-white/5"
      @click="openBookDetails"
    >
      <span
        v-if="!isInStock"
        class="absolute top-2.5 start-2.5 z-10 rounded-full px-2.5 py-0.5 text-[10px] font-bold"
        style="background-color: var(--badge-danger-bg); color: var(--badge-danger-ink);"
      >
        غير متوفر
      </span>

      <button
        type="button"
        :aria-label="`حفظ ${book.title} في المفضلة`"
        class="absolute top-2.5 end-2.5 z-10 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-white/80 text-[#6D6A63] shadow-xs backdrop-blur-xs transition-colors hover:bg-white hover:text-[#9E1B32] dark:bg-black/40 dark:text-zinc-300"
        @click.stop="handleToggleWishlist"
      >
        <PhHeart
          :weight="isWished ? 'fill' : 'regular'"
          class="text-base"
          :class="isWished ? 'text-[#9E1B32]' : ''"
          aria-hidden="true"
        />
      </button>

      <BookCover :book="book" size-class="h-48 w-36" />
    </div>

    <!-- Bottom Info -->
    <div class="flex flex-1 flex-col justify-between px-4 pt-3.5 pb-4 text-center">
      <div>
        <h3 class="line-clamp-2 text-sm font-bold leading-snug">
          <button
            type="button"
            class="cursor-pointer transition-colors hover:text-[#9E1B32]"
            @click="openBookDetails"
          >
            {{ book.title }}
          </button>
        </h3>

        <div class="mt-1.5 flex items-baseline justify-center gap-2">
          <span class="text-sm font-extrabold text-[#B0842E]">
            {{ cart.formatPrice(book.price) }}
          </span>
          <span
            v-if="book.oldPrice"
            class="text-xs line-through"
            style="color: var(--muted);"
          >
            {{ cart.formatPrice(book.oldPrice) }}
          </span>
        </div>
      </div>

      <button
        type="button"
        :disabled="!isInStock"
        class="btn-press mt-3.5 w-full rounded-lg py-2.5 text-xs font-bold transition-colors"
        :class="isInStock ? 'cursor-pointer bg-[#9E1B32] text-white hover:bg-[#7D1426]' : 'cursor-not-allowed'"
        :style="isInStock ? {} : { backgroundColor: 'var(--sheet)', color: 'var(--muted)' }"
        @click="handleAddToCart"
      >
        {{ isInStock ? 'أضف للسلة' : 'غير متوفر حالياً' }}
      </button>
    </div>
  </article>
</template>
