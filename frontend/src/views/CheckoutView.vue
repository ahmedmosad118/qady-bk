<script setup>
import {
  PhArrowRight,
  PhCheckCircle,
  PhCreditCard,
  PhMapPin,
  PhMoney,
  PhShoppingBag,
  PhTag,
  PhTicket,
  PhTruck,
  PhX,
} from '@phosphor-icons/vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
import GovernorateSelect from '@/components/GovernorateSelect.vue'
import { authService } from '@/services/authService'
import { orderService } from '@/services/orderService'
import { useAuthStore } from '@/stores/auth'
import { SHIPPING_FEE, useCartStore } from '@/stores/cart'
import { useUiStore } from '@/stores/ui'
import { isValidPhone, sanitizeText } from '@/utils/security'

const router = useRouter()
const auth = useAuthStore()
const cart = useCartStore()
const ui = useUiStore()

const governorates = ref([])
const loadingGovs = ref(false)
const submitting = ref(false)
const errorMsg = ref('')
const completedOrder = ref(null)

// Address mode: 'saved' or 'new'
const addressMode = ref('new')
const selectedAddressId = ref(null)

const form = reactive({
  customerName: '',
  phone: '',
  governorate_id: '',
  city: '',
  address: '',
  paymentMethod: 'cash',
})

// Coupon state
const couponInput = ref('')
const appliedCoupon = ref(null)
const couponMessage = ref('')
const couponError = ref(false)
const checkingCoupon = ref(false)

const addresses = computed(() => auth.user?.addresses || [])

function syncFromUser() {
  if (auth.user) {
    form.customerName = auth.user.name || ''
    form.phone = auth.user.phone || ''
    if (addresses.value.length > 0) {
      addressMode.value = 'saved'
      const def = addresses.value.find((a) => a.is_default) || addresses.value[0]
      selectedAddressId.value = def.id
    } else {
      addressMode.value = 'new'
    }
  } else {
    addressMode.value = 'new'
    selectedAddressId.value = null
  }
}

watch(() => auth.user, syncFromUser, { immediate: true })

onMounted(async () => {
  loadingGovs.value = true
  try {
    governorates.value = await authService.getGovernorates()
  } catch {
    governorates.value = []
  } finally {
    loadingGovs.value = false
  }
})

const selectedSavedAddress = computed(() => {
  if (addressMode.value !== 'saved' || !selectedAddressId.value) return null
  return addresses.value.find((a) => a.id === selectedAddressId.value) || null
})

const activeGovernorate = computed(() => {
  if (selectedSavedAddress.value) {
    const govId = selectedSavedAddress.value.governorate_id || selectedSavedAddress.value.governorate?.id
    return (
      governorates.value.find((g) => String(g.id) === String(govId)) ||
      selectedSavedAddress.value.governorate ||
      null
    )
  }
  if (!form.governorate_id) return null
  return governorates.value.find((g) => String(g.id) === String(form.governorate_id)) || null
})

const calculatedShipping = computed(() => {
  if (cart.subtotal === 0) return 0
  if (activeGovernorate.value && activeGovernorate.value.shipping_fee !== undefined && activeGovernorate.value.shipping_fee !== null) {
    return Number(activeGovernorate.value.shipping_fee)
  }
  return activeGovernorate.value ? SHIPPING_FEE : null
})

const discountAmount = computed(() => {
  if (!appliedCoupon.value) return 0
  if (appliedCoupon.value.discount_amount !== undefined && appliedCoupon.value.discount_amount !== null) {
    return Math.min(cart.subtotal, Number(appliedCoupon.value.discount_amount) || 0)
  }
  const c = appliedCoupon.value
  const val = Number(c.value || c.discount_value || 0)
  if (c.type === 'percentage' || c.discount_type === 'percentage') {
    return Math.round((cart.subtotal * val) / 100)
  }
  return Math.min(cart.subtotal, val)
})

const finalTotal = computed(() => {
  const ship = calculatedShipping.value ?? 0
  return Math.max(0, cart.subtotal + ship - discountAmount.value)
})

async function applyCoupon(codeOverride) {
  if (!auth.isAuthenticated) return
  const code = sanitizeText(codeOverride || couponInput.value, 40).toUpperCase()
  couponMessage.value = ''
  couponError.value = false

  if (!code) {
    couponError.value = true
    couponMessage.value = 'يرجى إدخال كود الخصم أولاً.'
    return
  }

  couponInput.value = code
  checkingCoupon.value = true
  try {
    const verified = await orderService.validateCoupon(code, cart.subtotal)
    appliedCoupon.value = verified
    const rem = verified?.remaining_uses
    const remText = rem !== null && rem !== undefined ? ` (متبقي لك ${rem} استخدام)` : ''
    couponMessage.value = `تم تطبيق الكوبون (${code}) بنجاح${remText}`
  } catch (err) {
    appliedCoupon.value = null
    couponError.value = true
    couponMessage.value = err.message || 'كود الخصم غير صالح.'
  } finally {
    checkingCoupon.value = false
  }
}

function removeCoupon() {
  appliedCoupon.value = null
  couponInput.value = ''
  couponMessage.value = ''
  couponError.value = false
}

async function handleSubmitOrder() {
  errorMsg.value = ''
  const customerName = sanitizeText(form.customerName, 100)
  const phone = sanitizeText(form.phone, 24)

  if (customerName.length < 2 || !isValidPhone(phone)) {
    errorMsg.value = 'يرجى إدخال الاسم ورقم الهاتف بشكل صحيح.'
    return
  }

  let governorateId = null
  let addressText = ''
  let cityText = ''

  if (addressMode.value === 'saved' && selectedSavedAddress.value) {
    governorateId = selectedSavedAddress.value.governorate_id || selectedSavedAddress.value.governorate?.id
    addressText = selectedSavedAddress.value.address
    cityText = selectedSavedAddress.value.city || ''
    if (!governorateId) {
      errorMsg.value = 'العنوان المختار لا يحتوي على محافظة محددة، يرجى اختيار عنوان آخر أو إضافة عنوان جديد.'
      return
    }
  } else {
    if (!form.governorate_id) {
      errorMsg.value = 'يرجى اختيار المحافظة لحساب تكلفة الشحن.'
      return
    }
    addressText = sanitizeText(form.address, 250)
    cityText = sanitizeText(form.city, 100)
    if (addressText.length < 5) {
      errorMsg.value = 'يرجى إدخال العنوان بالتفصيل.'
      return
    }
    governorateId = Number(form.governorate_id)
  }

  submitting.value = true
  try {
    const order = await orderService.createOrder({
      customerName,
      phone,
      governorate_id: Number(governorateId),
      address_id: selectedSavedAddress.value?.id || null,
      city: cityText,
      address: addressText,
      coupon_code: appliedCoupon.value?.code || null,
      paymentMethod: form.paymentMethod,
      items: cart.detailedItems.map((i) => ({ id: i.id, title: i.title, qty: i.qty, price: i.price })),
      subtotal: cart.subtotal,
      shipping: calculatedShipping.value ?? 0,
      discount: discountAmount.value,
      total: finalTotal.value,
    })
    const submittedTotal = finalTotal.value
    const submittedMethod = form.paymentMethod
    cart.clearCart()
    if (auth.isAuthenticated) {
      await auth.refreshProfile()
    }
    completedOrder.value = {
      order_number: order?.order_number || (order?.id ? `#${order.id}` : ''),
      customer_name: customerName,
      phone,
      total: order?.total ?? submittedTotal,
      payment_method: order?.payment_method || submittedMethod,
    }
    ui.showToast(`تم تأكيد طلبك رقم ${completedOrder.value.order_number} بنجاح`)
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (err) {
    errorMsg.value = err.message || 'تعذر إتمام الطلب، حاول مرة أخرى.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <AppHeader />

    <main class="flex-1 px-4 py-10 sm:px-6 md:py-14">
      <div class="mx-auto max-w-6xl">
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 class="text-2xl font-bold sm:text-3xl">إتمام الطلب</h1>
            <p class="mt-1 text-xs sm:text-sm" style="color: var(--muted);">
              حدد عنوان التوصيل والمحافظة لحساب الشحن وتطبيق كود الخصم
            </p>
          </div>
          <RouterLink
            to="/"
            class="btn-press inline-flex items-center gap-1.5 rounded-xl border px-4 py-2 text-xs font-semibold hover:border-[#9E1B32] hover:text-[#9E1B32]"
            style="border-color: var(--rule-strong); background-color: var(--surface);"
          >
            <PhArrowRight aria-hidden="true" />
            <span>متابعة التسوق</span>
          </RouterLink>
        </div>

        <!-- Order Success State -->
        <div
          v-if="completedOrder"
          role="status"
          aria-live="polite"
          class="mt-8 rounded-3xl border px-6 py-12 text-center shadow-sm"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-emerald-500/10 text-emerald-600">
            <PhCheckCircle weight="fill" class="text-4xl" aria-hidden="true" />
          </div>
          <h2 class="mt-4 text-xl font-bold sm:text-2xl">تم تأكيد طلبك بنجاح!</h2>
          <p class="mt-2 text-sm" style="color: var(--muted);">
            شكراً لطلبك من مكتبة دار القاضي، سيتواصل معك فريقنا قريباً لتأكيد موعد التوصيل.
          </p>

          <div
            class="mx-auto mt-6 max-w-md space-y-2.5 rounded-2xl border p-5 text-start text-sm"
            style="border-color: var(--rule); background-color: var(--paper);"
          >
            <div v-if="completedOrder.order_number" class="flex items-center justify-between">
              <span style="color: var(--muted);">رقم الطلب</span>
              <span class="font-mono font-bold text-[#9E1B32]" dir="ltr">{{ completedOrder.order_number }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span style="color: var(--muted);">المستلم</span>
              <span class="font-semibold">{{ completedOrder.customer_name }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span style="color: var(--muted);">رقم الهاتف</span>
              <span class="font-mono font-semibold" dir="ltr">{{ completedOrder.phone }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span style="color: var(--muted);">طريقة الدفع</span>
              <span class="font-semibold">{{ completedOrder.payment_method === 'card' ? 'بطاقة بنكية' : 'الدفع عند الاستلام' }}</span>
            </div>
            <div class="flex items-center justify-between border-t pt-2.5 font-bold" style="border-color: var(--rule);">
              <span>الإجمالي المستحق</span>
              <span class="text-[#9E1B32]">{{ cart.formatPrice(completedOrder.total) }}</span>
            </div>
          </div>

          <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
            <RouterLink
              to="/"
              class="btn-press inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-6 py-3 text-xs font-bold text-white hover:bg-[#7D1426]"
            >
              <span>متابعة التسوق</span>
            </RouterLink>
            <RouterLink
              v-if="auth.isAuthenticated"
              to="/profile"
              class="btn-press inline-flex items-center gap-2 rounded-xl border px-6 py-3 text-xs font-bold hover:border-[#9E1B32] hover:text-[#9E1B32]"
              style="border-color: var(--rule-strong); background-color: var(--paper);"
            >
              <span>عرض طلباتي</span>
            </RouterLink>
          </div>
        </div>

        <!-- Empty Cart State -->
        <div
          v-else-if="cart.detailedItems.length === 0"
          class="mt-8 rounded-3xl border px-6 py-16 text-center"
          style="border-color: var(--rule); background-color: var(--surface);"
        >
          <PhShoppingBag class="mx-auto text-5xl text-[#9E1B32]/60" aria-hidden="true" />
          <p class="mt-4 text-lg font-bold">سلة المشتريات فارغة حالياً</p>
          <p class="mt-1 text-xs" style="color: var(--muted);">أضف الكتب والمراجع التي ترغب بشرائها أولاً.</p>
          <RouterLink
            :to="{ name: 'category' }"
            class="btn-press mt-5 inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-6 py-3 text-xs font-bold text-white hover:bg-[#7D1426]"
          >
            <span>تصفح الإصدارات</span>
          </RouterLink>
        </div>

        <!-- Checkout Grid -->
        <div v-else class="mt-8 grid gap-8 lg:grid-cols-12">
          <!-- Delivery & Payment Form -->
          <div class="space-y-6 lg:col-span-7">
            <div
              v-if="errorMsg"
              role="alert"
              class="rounded-2xl border border-red-300 bg-red-50 px-4 py-3 text-xs font-semibold text-red-800"
            >
              {{ errorMsg }}
            </div>

            <!-- Customer Contact -->
            <section class="rounded-3xl border p-6" style="border-color: var(--rule); background-color: var(--surface);">
              <h2 class="text-base font-bold">1. بيانات المستلم</h2>
              <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                  <label for="co-name" class="mb-1.5 block text-xs font-bold">الاسم الكامل <span class="text-[#9E1B32]">*</span></label>
                  <input
                    id="co-name"
                    v-model="form.customerName"
                    type="text"
                    required
                    minlength="2"
                    maxlength="100"
                    autocomplete="name"
                    class="w-full rounded-xl border px-3.5 py-2.5 text-sm focus:border-[#9E1B32] focus:outline-none"
                    style="border-color: var(--rule-strong); background-color: var(--paper);"
                  />
                </div>
                <div>
                  <label for="co-phone" class="mb-1.5 block text-xs font-bold">رقم الهاتف <span class="text-[#9E1B32]">*</span></label>
                  <input
                    id="co-phone"
                    v-model="form.phone"
                    type="tel"
                    dir="ltr"
                    required
                    maxlength="24"
                    autocomplete="tel"
                    class="w-full rounded-xl border px-3.5 py-2.5 text-end text-sm focus:border-[#9E1B32] focus:outline-none"
                    style="border-color: var(--rule-strong); background-color: var(--paper);"
                  />
                </div>
              </div>
            </section>

            <!-- Delivery Address -->
            <section class="rounded-3xl border p-6" style="border-color: var(--rule); background-color: var(--surface);">
              <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="flex items-center gap-2 text-base font-bold">
                  <PhMapPin weight="fill" class="text-[#9E1B32]" aria-hidden="true" />
                  <span>2. عنوان التوصيل والمحافظة</span>
                </h2>

                <div v-if="auth.isAuthenticated && addresses.length > 0" class="flex gap-2">
                  <button
                    type="button"
                    class="cursor-pointer rounded-lg px-3 py-1.5 text-xs font-bold transition-colors"
                    :class="addressMode === 'saved' ? 'bg-[#9E1B32] text-white' : 'border hover:border-[#9E1B32]'"
                    @click="addressMode = 'saved'"
                  >
                    عناويني المحفوظة
                  </button>
                  <button
                    type="button"
                    class="cursor-pointer rounded-lg px-3 py-1.5 text-xs font-bold transition-colors"
                    :class="addressMode === 'new' ? 'bg-[#9E1B32] text-white' : 'border hover:border-[#9E1B32]'"
                    @click="addressMode = 'new'"
                  >
                    عنوان آخر
                  </button>
                </div>
              </div>

              <!-- Saved Addresses Picker -->
              <div v-if="addressMode === 'saved' && addresses.length > 0" class="mt-4 space-y-3">
                <label
                  v-for="addr in addresses"
                  :key="addr.id"
                  class="flex cursor-pointer items-start justify-between gap-3 rounded-2xl border p-4 transition-colors"
                  :class="selectedAddressId === addr.id ? 'border-[#9E1B32] bg-[#9E1B32]/5' : ''"
                  style="border-color: var(--rule);"
                >
                  <div class="flex items-start gap-3">
                    <input
                      v-model="selectedAddressId"
                      type="radio"
                      :value="addr.id"
                      class="mt-1 accent-[#9E1B32]"
                    />
                    <div>
                      <div class="flex items-center gap-2">
                        <span class="text-sm font-bold">{{ addr.label || 'عنوان توصيل' }}</span>
                        <span v-if="addr.is_default" class="rounded-md bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-700">افتراضي</span>
                      </div>
                      <p class="mt-1 text-xs" style="color: var(--muted);">
                        {{ addr.address }}
                        <span v-if="addr.city"> · {{ addr.city }}</span>
                        <span v-if="addr.governorate"> · {{ addr.governorate.name }}</span>
                      </p>
                    </div>
                  </div>
                  <span
                    v-if="addr.governorate?.shipping_fee !== undefined"
                    class="shrink-0 text-xs font-bold text-[#9E1B32]"
                  >
                    شحن: {{ cart.formatPrice(addr.governorate.shipping_fee) }}
                  </span>
                </label>
              </div>

              <!-- New / Guest Address Form -->
              <div v-else class="mt-4 space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                  <div>
                    <label class="mb-1.5 block text-xs font-bold">المحافظة <span class="text-[#9E1B32]">*</span></label>
                    <GovernorateSelect
                      v-model="form.governorate_id"
                      :governorates="governorates"
                      :placeholder="loadingGovs ? 'جارٍ تحميل المحافظات...' : 'اختر المحافظة'"
                    />
                  </div>
                  <div>
                    <label for="co-city" class="mb-1.5 block text-xs font-bold">المدينة / المنطقة</label>
                    <input
                      id="co-city"
                      v-model="form.city"
                      type="text"
                      maxlength="100"
                      placeholder="مثال: وسط البلد"
                      class="w-full rounded-xl border px-3.5 py-2.5 text-sm focus:border-[#9E1B32] focus:outline-none"
                      style="border-color: var(--rule-strong); background-color: var(--paper);"
                    />
                  </div>
                </div>

                <div>
                  <label for="co-address" class="mb-1.5 block text-xs font-bold">العنوان بالتفصيل <span class="text-[#9E1B32]">*</span></label>
                  <input
                    id="co-address"
                    v-model="form.address"
                    type="text"
                    required
                    maxlength="250"
                    placeholder="الشارع، رقم العقار، الدور، علامة مميزة..."
                    class="w-full rounded-xl border px-3.5 py-2.5 text-sm focus:border-[#9E1B32] focus:outline-none"
                    style="border-color: var(--rule-strong); background-color: var(--paper);"
                  />
                </div>
              </div>
            </section>

            <!-- Payment Method -->
            <section class="rounded-3xl border p-6" style="border-color: var(--rule); background-color: var(--surface);">
              <h2 class="text-base font-bold">3. طريقة الدفع</h2>
              <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <label
                  class="flex cursor-pointer items-center gap-3 rounded-2xl border p-4 text-sm font-semibold transition-colors"
                  :class="form.paymentMethod === 'cash' ? 'border-[#9E1B32] bg-[#9E1B32]/5' : ''"
                  style="border-color: var(--rule-strong);"
                >
                  <input v-model="form.paymentMethod" type="radio" value="cash" class="accent-[#9E1B32]" />
                  <PhMoney class="text-xl text-[#9E1B32]" aria-hidden="true" />
                  <span>الدفع عند الاستلام</span>
                </label>
                <label
                  class="flex cursor-not-allowed items-center gap-3 rounded-2xl border p-4 text-sm font-semibold opacity-50 transition-colors"
                  style="border-color: var(--rule-strong);"
                  aria-disabled="true"
                >
                  <input v-model="form.paymentMethod" type="radio" value="card" disabled class="accent-[#9E1B32]" />
                  <PhCreditCard class="text-xl text-[#C99A3E]" aria-hidden="true" />
                  <span>بطاقة بنكية / إنستاباي</span>
                  <span class="ms-auto rounded-full px-2 py-0.5 text-[11px] font-bold" style="background-color: var(--paper); color: var(--muted);">قريباً</span>
                </label>
              </div>
            </section>
          </div>

          <!-- Order Summary & Coupon -->
          <aside class="space-y-6 lg:col-span-5">
            <div class="sticky top-24 rounded-3xl border p-6 shadow-sm" style="border-color: var(--rule); background-color: var(--surface);">
              <h2 class="border-b pb-4 text-base font-bold" style="border-color: var(--rule);">
                ملخص الطلب ({{ cart.totalCount }})
              </h2>

              <ul class="mt-4 max-h-60 space-y-3 overflow-y-auto pe-1">
                <li
                  v-for="item in cart.detailedItems"
                  :key="item.id"
                  class="flex items-center justify-between gap-3 text-xs"
                >
                  <div class="min-w-0">
                    <p class="truncate font-bold">{{ item.title }}</p>
                    <p style="color: var(--muted);">الكمية: {{ item.qty }}</p>
                  </div>
                  <span class="shrink-0 font-bold text-[#9E1B32]">
                    {{ cart.formatPrice(item.price * item.qty) }}
                  </span>
                </li>
              </ul>

              <!-- Coupon Box (only visible for authenticated customers) -->
              <div v-if="auth.isAuthenticated" class="mt-5 border-t pt-5" style="border-color: var(--rule);">
                <label for="co-coupon" class="mb-2 flex items-center gap-1.5 text-xs font-bold">
                  <PhTicket class="text-base text-[#C99A3E]" aria-hidden="true" />
                  <span>كود الخصم (الكوبون)</span>
                </label>

                <div v-if="!appliedCoupon" class="flex gap-2">
                  <input
                    id="co-coupon"
                    v-model="couponInput"
                    type="text"
                    maxlength="40"
                    placeholder="أدخل كود الخصم..."
                    class="flex-1 rounded-xl border px-3 py-2 text-xs uppercase focus:border-[#9E1B32] focus:outline-none"
                    style="border-color: var(--rule-strong); background-color: var(--paper);"
                  />
                  <button
                    type="button"
                    :disabled="checkingCoupon"
                    class="btn-press cursor-pointer rounded-xl bg-[#162133] px-4 py-2 text-xs font-bold text-white hover:bg-[#1E2E47] disabled:opacity-50"
                    @click="applyCoupon()"
                  >
                    {{ checkingCoupon ? '...' : 'تطبيق' }}
                  </button>
                </div>

                <div
                  v-else
                  class="flex items-center justify-between rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2.5 text-xs font-bold text-emerald-800"
                >
                  <span class="inline-flex items-center gap-1.5">
                    <PhCheckCircle weight="fill" class="text-base" aria-hidden="true" />
                    <span>{{ appliedCoupon.code }}</span>
                  </span>
                  <button type="button" aria-label="إزالة الكوبون" class="cursor-pointer text-red-700 hover:underline" @click="removeCoupon">
                    <PhX class="text-sm" aria-hidden="true" />
                  </button>
                </div>

                <p
                  v-if="couponMessage"
                  class="mt-2 text-xs font-semibold"
                  :class="couponError ? 'text-red-600' : 'text-emerald-700'"
                >
                  {{ couponMessage }}
                </p>

                <!-- Quick Available Coupons for Logged-in User -->
                <div v-if="auth.isAuthenticated && auth.availableCoupons.length > 0 && !appliedCoupon" class="mt-3 flex flex-wrap gap-1.5">
                  <button
                    v-for="c in auth.availableCoupons"
                    :key="c.code"
                    type="button"
                    class="cursor-pointer inline-flex items-center gap-1 rounded-lg border border-dashed border-[#C99A3E] bg-[#C99A3E]/10 px-2.5 py-1 text-[11px] font-bold text-[#9E1B32] hover:bg-[#C99A3E]/20"
                    @click="applyCoupon(c.code)"
                  >
                    <PhTag aria-hidden="true" />
                    <span>{{ c.code }}</span>
                  </button>
                </div>
              </div>

              <!-- Totals -->
              <div class="mt-5 space-y-2.5 border-t pt-4 text-sm" style="border-color: var(--rule);">
                <div class="flex justify-between">
                  <span style="color: var(--muted);">المجموع الفرعي</span>
                  <span class="font-semibold">{{ cart.formatPrice(cart.subtotal) }}</span>
                </div>

                <div class="flex justify-between">
                  <span class="inline-flex items-center gap-1.5" style="color: var(--muted);">
                    <PhTruck aria-hidden="true" />
                    <span>الشحن <span v-if="activeGovernorate">({{ activeGovernorate.name }})</span></span>
                  </span>
                  <span class="font-semibold">
                    <template v-if="calculatedShipping === null">اختر المحافظة</template>
                    <template v-else-if="calculatedShipping === 0">مجاني</template>
                    <template v-else>{{ cart.formatPrice(calculatedShipping) }}</template>
                  </span>
                </div>

                <div v-if="discountAmount > 0" class="flex justify-between text-emerald-700">
                  <span>الخصم</span>
                  <span class="font-bold">- {{ cart.formatPrice(discountAmount) }}</span>
                </div>

                <div class="flex justify-between border-t pt-3 text-base font-bold" style="border-color: var(--rule);">
                  <span>الإجمالي المستحق</span>
                  <span class="text-lg text-[#9E1B32]">{{ cart.formatPrice(finalTotal) }}</span>
                </div>
              </div>

              <button
                type="button"
                :disabled="submitting"
                class="btn-press cursor-pointer mt-5 w-full rounded-xl bg-[#9E1B32] py-3.5 text-sm font-bold text-white shadow-md shadow-[#9E1B32]/20 hover:bg-[#7D1426] disabled:opacity-60"
                @click="handleSubmitOrder"
              >
                {{ submitting ? 'جارٍ تأكيد الطلب...' : 'تأكيد الطلب' }}
              </button>

              <p class="mt-3 text-center text-[11px] leading-relaxed" style="color: var(--muted);">
                جميع الأسعار بالجنيه المصري (EGP). بإتمام الطلب فإنك توافق على
                <RouterLink to="/terms-and-conditions" class="font-bold text-[#9E1B32] hover:underline">الشروط والأحكام</RouterLink>
                و
                <RouterLink to="/refund-policy" class="font-bold text-[#9E1B32] hover:underline">سياسة الاستبدال والاسترجاع</RouterLink>.
              </p>
            </div>
          </aside>
        </div>
      </div>
    </main>

    <AppFooter />
  </div>
</template>
