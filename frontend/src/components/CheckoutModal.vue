<script setup>
import { PhX } from '@phosphor-icons/vue'
import { reactive, ref, watch } from 'vue'
import { orderService } from '@/services/orderService'
import { useAuthStore } from '@/stores/auth'
import { useCartStore } from '@/stores/cart'
import { useUiStore } from '@/stores/ui'
import { isValidPhone, sanitizeText } from '@/utils/security'

const cart = useCartStore()
const auth = useAuthStore()
const ui = useUiStore()

const submitting = ref(false)
const errorMsg = ref('')

const form = reactive({
  customerName: '',
  phone: '',
  city: 'القاهرة',
  address: '',
  paymentMethod: 'cash',
})

watch(
  () => cart.checkoutOpen,
  (open) => {
    if (open && auth.user) {
      form.customerName = auth.user.name || ''
      form.phone = auth.user.phone || ''
      form.city = auth.user.city || 'القاهرة'
      form.address = auth.user.address || ''
    }
    errorMsg.value = ''
  },
)

async function submitOrder() {
  errorMsg.value = ''
  const name = sanitizeText(form.customerName, 100)
  const address = sanitizeText(form.address, 250)

  if (!name || !isValidPhone(form.phone) || !address) {
    errorMsg.value = 'يرجى استكمال الاسم ورقم الهاتف الصحيح وعنوان التوصيل.'
    return
  }

  submitting.value = true
  try {
    const order = await orderService.createOrder({
      customerName: name,
      phone: form.phone,
      city: form.city,
      address,
      paymentMethod: form.paymentMethod,
      items: cart.detailedItems.map((i) => ({ id: i.id, title: i.title, qty: i.qty, price: i.price })),
      subtotal: cart.subtotal,
      shipping: cart.shipping,
      total: cart.total,
    })
    cart.clearCart()
    cart.checkoutOpen = false
    ui.showToast(`تم تأكيد طلبك رقم ${order.id} بنجاح`)
  } catch (err) {
    errorMsg.value = err.message || 'تعذر إتمام الطلب، حاول مرة أخرى.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div v-if="cart.checkoutOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="إتمام الطلب">
    <div class="absolute inset-0 bg-black/55 backdrop-blur-sm" @click="cart.checkoutOpen = false" />
    <div
      class="relative z-10 max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-3xl border p-6 shadow-2xl sm:p-8"
      style="border-color: var(--rule); background-color: var(--surface); color: var(--ink);"
    >
      <div class="flex items-center justify-between border-b pb-4" style="border-color: var(--rule);">
        <h2 class="text-xl font-bold">إتمام الطلب</h2>
        <button type="button" aria-label="إغلاق" class="cursor-pointer rounded-lg p-2 hover:bg-black/5" @click="cart.checkoutOpen = false">
          <PhX class="text-xl" aria-hidden="true" />
        </button>
      </div>

      <div v-if="errorMsg" class="mt-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-xs font-semibold text-red-800" role="alert">
        {{ errorMsg }}
      </div>

      <form class="mt-5 space-y-4" @submit.prevent="submitOrder">
        <div>
          <label for="co-name" class="mb-1 block text-xs font-bold">الاسم الكامل</label>
          <input id="co-name" v-model="form.customerName" type="text" required class="w-full rounded-xl border px-3.5 py-2.5 text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label for="co-phone" class="mb-1 block text-xs font-bold">رقم الهاتف</label>
            <input id="co-phone" v-model="form.phone" type="tel" dir="ltr" required class="w-full rounded-xl border px-3.5 py-2.5 text-end text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
          </div>
          <div>
            <label for="co-city" class="mb-1 block text-xs font-bold">المحافظة</label>
            <select id="co-city" v-model="form.city" class="w-full rounded-xl border px-3.5 py-2.5 text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);">
              <option value="القاهرة">القاهرة</option>
              <option value="الجيزة">الجيزة</option>
              <option value="الإسكندرية">الإسكندرية</option>
              <option value="أخرى">محافظة أخرى</option>
            </select>
          </div>
        </div>

        <div>
          <label for="co-address" class="mb-1 block text-xs font-bold">عنوان التوصيل</label>
          <input id="co-address" v-model="form.address" type="text" required class="w-full rounded-xl border px-3.5 py-2.5 text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
        </div>

        <div>
          <span class="mb-2 block text-xs font-bold">طريقة الدفع</span>
          <div class="grid grid-cols-2 gap-2.5 text-xs font-semibold">
            <label class="flex cursor-pointer items-center gap-2 rounded-xl border p-3" style="border-color: var(--rule-strong);">
              <input v-model="form.paymentMethod" type="radio" value="cash" class="accent-[#9E1B32]" />
              <span>الدفع عند الاستلام</span>
            </label>
            <label class="flex cursor-not-allowed items-center gap-2 rounded-xl border p-3 opacity-50" style="border-color: var(--rule-strong);" aria-disabled="true">
              <input v-model="form.paymentMethod" type="radio" value="card" disabled class="accent-[#9E1B32]" />
              <span>بطاقة / إنستاباي</span>
              <span class="ms-auto text-[10px] font-bold" style="color: var(--muted);">قريباً</span>
            </label>
          </div>
        </div>

        <div class="rounded-2xl border p-4 text-sm" style="border-color: var(--rule); background-color: var(--paper);">
          <div class="flex justify-between font-bold">
            <span>الإجمالي المستحق</span>
            <span class="text-[#9E1B32]">{{ cart.formatPrice(cart.total) }}</span>
          </div>
        </div>

        <button
          type="submit"
          :disabled="submitting"
          class="btn-press cursor-pointer w-full rounded-xl bg-[#9E1B32] py-3.5 text-sm font-bold text-white hover:bg-[#7D1426] disabled:opacity-60"
        >
          {{ submitting ? 'جارٍ التأكيد...' : 'تأكيد الطلب' }}
        </button>
      </form>
    </div>
  </div>
</template>
