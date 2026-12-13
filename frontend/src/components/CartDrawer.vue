<script setup>
import { PhMinus, PhPlus, PhShoppingBag, PhTrash, PhX } from '@phosphor-icons/vue'
import { useCartStore } from '@/stores/cart'

const cart = useCartStore()
</script>

<template>
  <div v-if="cart.drawerOpen" class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-label="سلة المشتريات">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" @click="cart.drawerOpen = false" />

    <aside
      class="relative z-10 flex h-full w-full max-w-md flex-col justify-between shadow-2xl"
      style="background-color: var(--surface); color: var(--ink);"
    >
      <!-- Header -->
      <div class="flex items-center justify-between border-b px-6 py-4" style="border-color: var(--rule);">
        <div class="flex items-center gap-2.5">
          <PhShoppingBag weight="fill" class="text-xl text-[#9E1B32]" aria-hidden="true" />
          <h2 class="text-lg font-bold">سلة المشتريات ({{ cart.totalCount }})</h2>
        </div>
        <div class="flex items-center gap-1.5">
          <button
            v-if="cart.detailedItems.length > 0"
            type="button"
            class="cursor-pointer rounded-lg px-2.5 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50"
            @click="cart.clearCart()"
          >
            إفراغ السلة
          </button>
          <button
            type="button"
            aria-label="إغلاق السلة"
            class="cursor-pointer rounded-lg p-2 hover:bg-black/5"
            @click="cart.drawerOpen = false"
          >
            <PhX class="text-xl" aria-hidden="true" />
          </button>
        </div>
      </div>

      <!-- Items -->
      <div class="flex-1 overflow-y-auto p-6">
        <div v-if="cart.detailedItems.length === 0" class="py-16 text-center">
          <PhShoppingBag class="mx-auto text-5xl opacity-30" aria-hidden="true" />
          <p class="mt-4 font-bold">سلة المشتريات فارغة</p>
          <p class="mt-1 text-xs" style="color: var(--muted);">تصفح الإصدارات القانونية وأضف ما يناسبك.</p>
        </div>

        <ul v-else class="space-y-4">
          <li
            v-for="item in cart.detailedItems"
            :key="item.id"
            class="flex items-center justify-between gap-4 rounded-2xl border p-4"
            style="border-color: var(--rule); background-color: var(--paper);"
          >
            <div class="min-w-0 flex-1">
              <h3 class="line-clamp-1 text-sm font-bold">{{ item.title }}</h3>
              <p class="mt-0.5 text-xs" style="color: var(--muted);">{{ cart.formatPrice(item.price) }}</p>

              <div class="mt-3 flex items-center gap-2">
                <button
                  type="button"
                  aria-label="تقليل الكمية"
                  class="cursor-pointer flex h-7 w-7 items-center justify-center rounded-lg border"
                  style="border-color: var(--rule-strong); background-color: var(--surface);"
                  @click="cart.updateQty(item.id, -1)"
                >
                  <PhMinus class="text-xs" aria-hidden="true" />
                </button>
                <span class="min-w-[20px] text-center text-xs font-bold">{{ item.qty }}</span>
                <button
                  type="button"
                  aria-label="زيادة الكمية"
                  class="cursor-pointer flex h-7 w-7 items-center justify-center rounded-lg border"
                  style="border-color: var(--rule-strong); background-color: var(--surface);"
                  @click="cart.updateQty(item.id, 1)"
                >
                  <PhPlus class="text-xs" aria-hidden="true" />
                </button>
              </div>
            </div>

            <div class="text-end">
              <p class="text-sm font-bold text-[#9E1B32]">{{ cart.formatPrice(item.price * item.qty) }}</p>
              <button
                type="button"
                aria-label="حذف من السلة"
                class="cursor-pointer mt-2 inline-flex items-center gap-1 text-xs text-red-600 hover:underline"
                @click="cart.removeItem(item.id)"
              >
                <PhTrash aria-hidden="true" />
                <span>حذف</span>
              </button>
            </div>
          </li>
        </ul>
      </div>

      <!-- Footer -->
      <div v-if="cart.detailedItems.length > 0" class="border-t p-6" style="border-color: var(--rule); background-color: var(--paper);">
        <div class="space-y-2 text-sm">
          <div class="flex justify-between">
            <span style="color: var(--muted);">المجموع الفرعي</span>
            <span class="font-semibold">{{ cart.formatPrice(cart.subtotal) }}</span>
          </div>
          <div class="flex justify-between">
            <span style="color: var(--muted);">الشحن</span>
            <span class="font-semibold">{{ cart.shipping === 0 ? 'مجاني' : cart.formatPrice(cart.shipping) }}</span>
          </div>
          <div class="flex justify-between border-t pt-2 text-base font-bold" style="border-color: var(--rule);">
            <span>الإجمالي</span>
            <span class="text-[#9E1B32]">{{ cart.formatPrice(cart.total) }}</span>
          </div>
        </div>

        <RouterLink
          :to="{ name: 'checkout' }"
          class="btn-press mt-4 block w-full rounded-xl bg-[#9E1B32] py-3.5 text-center text-sm font-bold text-white hover:bg-[#7D1426]"
          @click="cart.drawerOpen = false"
        >
          إتمام الطلب
        </RouterLink>
      </div>
    </aside>
  </div>
</template>
