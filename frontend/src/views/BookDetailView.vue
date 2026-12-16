<script setup>
import {
  PhArrowRight,
  PhArrowSquareOut,
  PhBookOpen,
  PhCheckCircle,
  PhFilePdf,
  PhHeart,
  PhListBullets,
  PhShoppingBag,
  PhTag,
  PhUserCircle,
} from '@phosphor-icons/vue'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
import BookCard from '@/components/BookCard.vue'
import BookCover from '@/components/BookCover.vue'
import { bookService } from '@/services/bookService'
import { useCartStore } from '@/stores/cart'
import { useCatalogStore } from '@/stores/catalog'
import { useUiStore } from '@/stores/ui'

const route = useRoute()
const router = useRouter()
const catalog = useCatalogStore()
const cart = useCartStore()
const ui = useUiStore()

const relatedBooks = ref([])
const relatedLoading = ref(false)
let relatedAbort = null

const bookId = computed(() => String(route.params.id || ''))
const loadingBook = ref(false)
let bookAbort = null

const book = computed(
  () => catalog.booksById[bookId.value] || null,
)

const isWished = computed(() => (book.value ? catalog.isWishlisted(book.value.id) : false))

const isTocPdf = computed(() => {
  const b = book.value
  if (!b?.table_of_contents_url) return false
  if (b.table_of_contents_mime) {
    return b.table_of_contents_mime === 'application/pdf'
  }
  return b.table_of_contents_url.toLowerCase().split('?')[0].endsWith('.pdf')
})

const isInStock = computed(() => {
  const b = book.value
  if (!b) return false
  return b.in_stock !== false && (b.available_qty === undefined || Number(b.available_qty) > 0)
})

const hasDiscount = computed(() => {
  const b = book.value
  if (!b || b.oldPrice == null) return false
  return Number(b.oldPrice) > Number(b.price)
})

const discountPercent = computed(() => {
  if (!hasDiscount.value) return 0
  const oldP = Number(book.value.oldPrice)
  const newP = Number(book.value.price)
  if (oldP <= 0) return 0
  return Math.round(((oldP - newP) / oldP) * 100)
})

const authorBooksCount = computed(() => {
  if (!book.value?.author) return 0
  if (book.value.author_books_count != null) {
    return Number(book.value.author_books_count)
  }
  return catalog.books.filter((b) => b.author === book.value.author).length
})

const specs = computed(() => {
  const b = book.value
  if (!b) return []
  return [
    { label: 'عدد الصفحات', value: b.pages_count ?? b.pages ?? '—' },
    { label: 'اللغة', value: b.language || '—' },
    { label: 'عدد الأجزاء', value: b.volumes_count ?? '—' },
    { label: 'نوع الورق', value: b.paper_type || '—' },
    { label: 'نوع التجليد', value: b.binding_type || '—' },
    { label: 'المقاس', value: b.size || '—' },
    { label: 'الطبعة', value: b.edition || b.volumes || '—' },
    { label: 'سنة النشر', value: b.year || '—' },
    { label: 'ISBN / الباركود', value: b.isbn || '—', dir: 'ltr' },
  ]
})

async function loadRelated(id) {
  if (relatedAbort) relatedAbort.abort()
  if (!id) {
    relatedBooks.value = []
    return
  }
  relatedAbort = new AbortController()
  relatedLoading.value = true
  try {
    relatedBooks.value = await bookService.getRelatedBooks(id, relatedAbort.signal)
  } catch (err) {
    if (err?.name !== 'AbortError') {
      relatedBooks.value = []
    }
  } finally {
    relatedLoading.value = false
  }
}

async function loadBook(id) {
  if (bookAbort) bookAbort.abort()
  if (!id) return
  bookAbort = new AbortController()
  loadingBook.value = true
  try {
    await catalog.fetchBookById(id, { signal: bookAbort.signal })
  } catch (err) {
    if (err?.name !== 'AbortError') {
      // Leave book null if missing
    }
  } finally {
    loadingBook.value = false
  }
}

watch(
  bookId,
  (id) => {
    window.scrollTo({ top: 0, behavior: 'smooth' })
    loadBook(id)
    loadRelated(id)
  },
  { immediate: true },
)

watch(
  book,
  (b) => {
    if (b?.title) {
      document.title = `${b.title} | مكتبة دار القاضي`
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  if (bookAbort) bookAbort.abort()
  if (relatedAbort) relatedAbort.abort()
})

function handleToggleWishlist() {
  if (!book.value) return
  const added = catalog.toggleWishlist(book.value.id)
  ui.showToast(added ? 'تمت إضافة الكتاب إلى المحفوظة' : 'تمت إزالة الكتاب من المحفوظة')
}

function handleAddToCart() {
  if (!book.value || !isInStock.value) return
  cart.addItem(book.value.id)
  ui.showToast(`تمت إضافة "${book.value.title}" إلى السلة`)
}

function goToAuthorBooks() {
  if (!book.value?.author) return
  router.push({
    name: 'category',
    query: { author: book.value.author },
  })
}

function goToCategory() {
  if (!book.value?.category) return
  router.push(catalog.categoryRoute(book.value.parent_category_id || book.value.parent_category_name || book.value.category))
}
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <AppHeader />

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-8 sm:px-6">
      <!-- Breadcrumb -->
      <nav class="mb-6 flex flex-wrap items-center gap-2 text-xs font-medium" style="color: var(--muted);">
        <button type="button" class="cursor-pointer hover:text-[#9E1B32]" @click="router.push('/')">
          الرئيسية
        </button>
        <span>/</span>
        <button
          v-if="book"
          type="button"
          class="cursor-pointer hover:text-[#9E1B32]"
          @click="goToCategory"
        >
          {{ book.category }}
        </button>
        <span v-if="book">/</span>
        <span v-if="book" class="line-clamp-1 font-semibold" style="color: var(--ink);">
          {{ book.title }}
        </span>
      </nav>

      <!-- Loading -->
      <div
        v-if="(loadingBook || catalog.loading) && !book"
        class="rounded-3xl border p-12 text-center"
        style="border-color: var(--rule); background-color: var(--surface);"
      >
        <p class="text-sm font-medium" style="color: var(--muted);">جاري تحميل بيانات الكتاب...</p>
      </div>

      <!-- Not Found -->
      <div
        v-else-if="!book"
        class="rounded-3xl border p-12 text-center"
        style="border-color: var(--rule); background-color: var(--surface);"
      >
        <PhBookOpen class="mx-auto text-4xl text-[#9E1B32]" aria-hidden="true" />
        <h1 class="mt-4 text-xl font-bold">الكتاب غير موجود</h1>
        <p class="mt-2 text-sm" style="color: var(--muted);">
          تعذر العثور على الكتاب المطلوب، ربما تم نقله أو حذفه.
        </p>
        <button
          type="button"
          class="btn-press mt-6 inline-flex cursor-pointer items-center gap-2 rounded-xl bg-[#9E1B32] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#7D1426]"
          @click="router.push('/')"
        >
          <PhArrowRight aria-hidden="true" />
          العودة للرئيسية
        </button>
      </div>

      <!-- Book Details -->
      <template v-else>
        <section
          class="rounded-3xl border p-6 shadow-sm sm:p-8"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <div class="grid gap-8 lg:grid-cols-12">
            <!-- Cover Column -->
            <div class="lg:col-span-4">
              <div
                class="relative flex flex-col items-center justify-center rounded-2xl border p-6"
                style="border-color: var(--rule); background-color: var(--paper);"
              >
                <div class="mb-4 flex w-full items-center justify-between gap-2">
                  <span
                    v-if="isInStock"
                    class="rounded-lg bg-emerald-500/10 px-2.5 py-1 text-xs font-bold text-emerald-700"
                  >
                    متاح: {{ book.available_qty ?? 1 }} نسخة
                  </span>
                  <span
                    v-else
                    class="rounded-lg bg-red-500/10 px-2.5 py-1 text-xs font-bold text-red-700"
                  >
                    نفدت الكمية
                  </span>

                  <button
                    type="button"
                    :aria-label="`حفظ ${book.title} في المفضلة`"
                    class="cursor-pointer rounded-xl border p-2 transition-colors hover:border-[#9E1B32]"
                    style="border-color: var(--rule); background-color: var(--surface);"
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

                <BookCover :book="book" size-class="h-80 w-56" />
              </div>
            </div>

            <!-- Info & Specs Column -->
            <div class="flex flex-col justify-between lg:col-span-8">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <button
                    type="button"
                    class="cursor-pointer rounded-lg bg-[#C99A3E]/15 px-3 py-1 text-xs font-bold text-[#9A7121] hover:bg-[#C99A3E]/25"
                    @click="goToCategory"
                  >
                    {{ book.category }}
                  </button>
                  <span
                    v-if="hasDiscount && discountPercent > 0"
                    class="inline-flex items-center gap-1 rounded-lg bg-[#9E1B32]/10 px-2.5 py-1 text-xs font-bold text-[#9E1B32]"
                  >
                    <PhTag weight="fill" aria-hidden="true" />
                    خصم {{ discountPercent }}%
                  </span>
                </div>

                <h1 class="mt-3 text-2xl font-bold leading-snug sm:text-3xl">
                  {{ book.title }}
                </h1>
                <p class="mt-2 text-sm font-medium" style="color: var(--muted);">
                  تأليف: <strong style="color: var(--ink);">{{ book.author }}</strong> · الناشر: {{ book.publisher }}
                </p>

                <!-- Price & Add to Cart -->
                <div
                  class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border p-4"
                  style="border-color: var(--rule); background-color: var(--paper);"
                >
                  <div>
                    <span class="block text-xs font-medium" style="color: var(--muted);">
                      {{ hasDiscount ? 'السعر بعد الخصم' : 'السعر' }}
                    </span>
                    <div class="mt-1 flex items-baseline gap-3">
                      <span class="text-3xl font-bold text-[#9E1B32]">
                        {{ cart.formatPrice(book.price) }}
                      </span>
                      <span
                        v-if="hasDiscount"
                        class="text-base line-through"
                        style="color: var(--muted);"
                      >
                        {{ cart.formatPrice(book.oldPrice) }}
                      </span>
                    </div>
                  </div>

                  <button
                    type="button"
                    :disabled="!isInStock"
                    class="btn-press inline-flex items-center gap-2 rounded-xl px-7 py-3.5 text-sm font-bold transition-colors"
                    :class="isInStock ? 'cursor-pointer bg-[#9E1B32] text-white hover:bg-[#7D1426]' : 'cursor-not-allowed bg-black/10 text-black/45'"
                    @click="handleAddToCart"
                  >
                    <PhShoppingBag weight="bold" class="text-lg" aria-hidden="true" />
                    {{ isInStock ? 'أضف للسلة' : 'غير متوفر حالياً' }}
                  </button>
                </div>

                <!-- Specifications Grid -->
                <div class="mt-6">
                  <h2 class="mb-3 text-base font-bold">مواصفات الكتاب</h2>
                  <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div
                      v-for="spec in specs"
                      :key="spec.label"
                      class="rounded-2xl border p-3.5 text-xs"
                      style="border-color: var(--rule); background-color: var(--paper);"
                    >
                      <span class="block" style="color: var(--muted);">{{ spec.label }}</span>
                      <strong class="mt-1 block text-sm" :dir="spec.dir || 'auto'">
                        {{ spec.value }}
                      </strong>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- Description, TOC & Author Card -->
        <div class="mt-8 grid gap-6 lg:grid-cols-12">
          <!-- Description + TOC -->
          <div class="space-y-6 lg:col-span-8">
            <section
              class="rounded-3xl border p-6 shadow-sm"
              style="border-color: var(--rule); background-color: var(--surface);"
            >
              <h2 class="flex items-center gap-2 text-lg font-bold">
                <PhBookOpen class="text-[#9E1B32]" aria-hidden="true" />
                وصف الكتاب
              </h2>
              <p class="mt-3 whitespace-pre-line text-sm leading-loose" style="color: var(--muted);">
                {{ book.description || 'لا يتوفر وصف لهذا الكتاب حالياً.' }}
              </p>
            </section>

            <section
              class="rounded-3xl border p-6 shadow-sm"
              style="border-color: var(--rule); background-color: var(--surface);"
            >
              <h2 class="flex items-center gap-2 text-lg font-bold">
                <PhListBullets class="text-[#9E1B32]" aria-hidden="true" />
                فهرس الكتاب
              </h2>
              <div v-if="book.table_of_contents_url" class="mt-4">
                <div v-if="isTocPdf" class="space-y-4">
                  <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-4"
                    style="border-color: var(--rule); background-color: var(--paper);"
                  >
                    <div class="flex min-w-0 items-center gap-3">
                      <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#9E1B32]/10 text-[#9E1B32]">
                        <PhFilePdf weight="fill" class="text-2xl" aria-hidden="true" />
                      </div>
                      <div class="min-w-0">
                        <p class="text-sm font-bold">ملف فهرس الكتاب (PDF)</p>
                      </div>
                    </div>
                    <a
                      :href="book.table_of_contents_url"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="btn-press inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-4 py-2 text-xs font-bold text-white shadow-sm transition-colors hover:bg-[#7F1426]"
                    >
                      <PhArrowSquareOut class="text-base" aria-hidden="true" />
                      <span>فتح / تحميل الفهرس</span>
                    </a>
                  </div>
                  <iframe
                    :src="book.table_of_contents_url"
                    :title="`فهرس ${book.title}`"
                    class="h-[500px] w-full rounded-2xl border"
                    style="border-color: var(--rule); background-color: var(--paper);"
                  />
                </div>
                <a
                  v-else
                  :href="book.table_of_contents_url"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="block overflow-hidden rounded-2xl border transition-opacity hover:opacity-95"
                  style="border-color: var(--rule); background-color: var(--paper);"
                >
                  <img
                    :src="book.table_of_contents_url"
                    :alt="`فهرس ${book.title}`"
                    loading="lazy"
                    class="mx-auto max-h-[600px] w-full object-contain"
                  />
                </a>
              </div>
              <ul v-else-if="book.toc && book.toc.length" class="mt-4 space-y-2.5 text-sm">
                <li
                  v-for="(item, idx) in book.toc"
                  :key="idx"
                  class="flex items-start gap-2.5 rounded-xl border p-3"
                  style="border-color: var(--rule); background-color: var(--paper);"
                >
                  <PhCheckCircle weight="fill" class="mt-0.5 shrink-0 text-[#9E1B32]" aria-hidden="true" />
                  <span>{{ item }}</span>
                </li>
              </ul>
              <p v-else class="mt-3 text-sm" style="color: var(--muted);">
                لا يتوفر فهرس تفصيلي لهذا الكتاب حالياً.
              </p>
            </section>
          </div>

          <!-- Author Card -->
          <aside class="lg:col-span-4">
            <section
              class="rounded-3xl border p-6 shadow-sm"
              style="border-color: var(--rule); background-color: var(--surface);"
            >
              <div class="flex items-center gap-3">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-[#9E1B32]/10 text-[#9E1B32]">
                  <PhUserCircle weight="fill" class="text-3xl" aria-hidden="true" />
                </div>
                <div>
                  <span class="text-xs font-semibold text-[#C99A3E]">المؤلف</span>
                  <h2 class="text-base font-bold">{{ book.author }}</h2>
                </div>
              </div>

              <div
                class="mt-4 space-y-2 rounded-2xl border p-3.5 text-xs"
                style="border-color: var(--rule); background-color: var(--paper);"
              >
                <div class="flex items-center justify-between gap-2">
                  <span style="color: var(--muted);">دار النشر</span>
                  <strong class="text-end">{{ book.publisher }}</strong>
                </div>
                <div class="flex items-center justify-between gap-2">
                  <span style="color: var(--muted);">إصدارات متاحة بالمكتبة</span>
                  <strong>{{ authorBooksCount }} {{ authorBooksCount === 1 ? 'كتاب' : 'كتب' }}</strong>
                </div>
              </div>

              <button
                type="button"
                class="btn-press mt-4 w-full cursor-pointer rounded-xl border px-4 py-2.5 text-xs font-bold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32]"
                style="border-color: var(--rule-strong); background-color: var(--paper);"
                @click="goToAuthorBooks"
              >
                عرض جميع كتب المؤلف
              </button>
            </section>
          </aside>
        </div>

        <!-- Related Books ("كتب قد تعجبك أيضاً") -->
        <section v-if="relatedLoading || relatedBooks.length > 0" class="mt-12">
          <div class="mb-5 flex items-center justify-between gap-3">
            <h2 class="text-xl font-bold">كتب قد تعجبك أيضاً</h2>
          </div>

          <div
            v-if="relatedLoading"
            class="rounded-2xl border p-8 text-center text-sm"
            style="border-color: var(--rule); background-color: var(--surface); color: var(--muted);"
          >
            جاري تحميل الكتب ذات الصلة...
          </div>

          <div v-else class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <BookCard v-for="rel in relatedBooks" :key="rel.id" :book="rel" />
          </div>
        </section>
      </template>
    </main>

    <AppFooter />
  </div>
</template>
