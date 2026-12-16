<script setup>
import {
  PhArrowLeft,
  PhArrowsClockwise,
  PhBookOpen,
  PhCheck,
  PhCheckCircle,
  PhClock,
  PhEnvelopeSimple,
  PhEye,
  PhEyeSlash,
  PhFloppyDisk,
  PhKey,
  PhMapPin,
  PhPackage,
  PhPhone,
  PhPlus,
  PhShieldCheck,
  PhShoppingBag,
  PhTag,
  PhTicket,
  PhTrash,
  PhTruck,
  PhUser,
  PhUserCircle,
  PhX,
  PhXCircle,
} from '@phosphor-icons/vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppFooter from '@/components/AppFooter.vue'
import AppHeader from '@/components/AppHeader.vue'
import GovernorateSelect from '@/components/GovernorateSelect.vue'
import { authService } from '@/services/authService'
import { orderService } from '@/services/orderService'
import { useAuthStore } from '@/stores/auth'
import { useCartStore } from '@/stores/cart'
import { useUiStore } from '@/stores/ui'

const auth = useAuthStore()
const cart = useCartStore()
const ui = useUiStore()
const route = useRoute()
const router = useRouter()

const VALID_TABS = new Set(['info', 'addresses', 'orders', 'coupons', 'password'])
const resolveTab = (tab) => (VALID_TABS.has(String(tab)) ? String(tab) : 'info')

const activeTab = ref(resolveTab(route.query.tab))
const orders = ref([])
const governorates = ref([])
const loadingData = ref(true)
const savingAddress = ref(false)
const showAddressModal = ref(false)
const addressError = ref('')

watch(
  () => route.query.tab,
  (tab) => {
    const next = resolveTab(tab)
    if (activeTab.value !== next) {
      activeTab.value = next
    }
  },
)

function setActiveTab(tab) {
  const next = resolveTab(tab)
  activeTab.value = next
  if (route.query.tab !== next) {
    router.replace({ query: { ...route.query, tab: next } })
  }
}

const infoForm = reactive({
  name: auth.user?.name || '',
  phone: auth.user?.phone || '',
  email: auth.user?.email || '',
})

const addressForm = reactive({
  governorate_id: '',
  label: '',
  address: '',
  city: '',
  is_default: false,
})

watch(
  () => auth.user,
  (u) => {
    if (!u) return
    infoForm.name = u.name || ''
    infoForm.phone = u.phone || ''
    infoForm.email = u.email || ''
  },
  { immediate: true },
)

const pwForm = reactive({ current: '', next: '', confirm: '' })
const showPw = reactive({ current: false, next: false, confirm: false })
const pwAlert = ref('')
const pwAlertError = ref(false)

const totalSpent = computed(() =>
  orders.value.reduce((sum, o) => sum + (Number(o.total) || 0), 0),
)

const addresses = computed(() => auth.user?.addresses || [])

const ORDER_STATUS_LABELS = {
  pending: 'قيد المراجعة',
  confirmed: 'مؤكد',
  processing: 'قيد التجهيز',
  shipped: 'تم الشحن',
  delivered: 'تم التسليم',
  cancelled: 'ملغي',
}

const ORDER_STATUS_CLASSES = {
  pending: 'bg-amber-500/10 text-amber-700',
  confirmed: 'bg-sky-500/10 text-sky-700',
  processing: 'bg-indigo-500/10 text-indigo-700',
  shipped: 'bg-purple-500/10 text-purple-700',
  delivered: 'bg-emerald-500/10 text-emerald-700',
  cancelled: 'bg-red-500/10 text-red-700',
}

const ORDER_STEPS = [
  { key: 'pending', label: 'قيد المراجعة', icon: PhClock },
  { key: 'confirmed', label: 'مؤكد', icon: PhCheck },
  { key: 'processing', label: 'قيد التجهيز', icon: PhPackage },
  { key: 'shipped', label: 'تم الشحن', icon: PhTruck },
  { key: 'delivered', label: 'تم التسليم', icon: PhCheckCircle },
]

const ORDER_STATUS_ICONS = {
  pending: PhClock,
  confirmed: PhCheck,
  processing: PhPackage,
  shipped: PhTruck,
  delivered: PhCheckCircle,
  cancelled: PhXCircle,
}

function orderStepIndex(status) {
  return ORDER_STEPS.findIndex((s) => s.key === status)
}

function formatOrderDate(iso) {
  if (!iso) return ''
  try {
    return new Date(iso).toLocaleDateString('ar-EG', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    })
  } catch {
    return iso
  }
}

async function refreshOrders() {
  loadingData.value = true
  try {
    orders.value = await orderService.listOrders().catch(() => [])
  } finally {
    loadingData.value = false
  }
}

onMounted(async () => {
  loadingData.value = true
  try {
    const [, ordersList, govList] = await Promise.all([
      auth.refreshProfile(),
      orderService.listOrders().catch(() => []),
      authService.getGovernorates().catch(() => []),
    ])
    orders.value = ordersList
    governorates.value = govList
  } finally {
    loadingData.value = false
  }
})

async function saveProfile() {
  try {
    await auth.updateProfile(infoForm)
    ui.showToast('تم حفظ بيانات الحساب بنجاح.')
  } catch (err) {
    ui.showToast(err.message || 'تعذر حفظ البيانات')
  }
}

async function handleAddAddress() {
  addressError.value = ''
  if (!addressForm.governorate_id) {
    addressError.value = 'يرجى اختيار المحافظة أولاً.'
    ui.showToast(addressError.value)
    return
  }
  if (!addressForm.address.trim()) {
    addressError.value = 'يرجى إدخال تفاصيل العنوان.'
    ui.showToast(addressError.value)
    return
  }
  savingAddress.value = true
  try {
    await auth.addAddress({
      governorate_id: Number(addressForm.governorate_id),
      label: addressForm.label.trim() || null,
      address: addressForm.address.trim(),
      city: addressForm.city.trim() || null,
      is_default: addressForm.is_default,
    })
    addressForm.governorate_id = ''
    addressForm.label = ''
    addressForm.address = ''
    addressForm.city = ''
    addressForm.is_default = false
    addressError.value = ''
    showAddressModal.value = false
    ui.showToast('تم إضافة العنوان بنجاح.')
  } catch (err) {
    addressError.value = err.message || 'تعذر إضافة العنوان'
    ui.showToast(addressError.value)
  } finally {
    savingAddress.value = false
  }
}

async function handleSetDefaultAddress(id) {
  try {
    await auth.setDefaultAddress(id)
    ui.showToast('تم تعيين العنوان الافتراضي.')
  } catch (err) {
    ui.showToast(err.message || 'تعذر تحديث العنوان')
  }
}

async function handleDeleteAddress(id) {
  try {
    await auth.deleteAddress(id)
    ui.showToast('تم حذف العنوان.')
  } catch (err) {
    ui.showToast(err.message || 'تعذر حذف العنوان')
  }
}

function copyCoupon(code) {
  if (navigator.clipboard) {
    navigator.clipboard.writeText(code).catch(() => {})
  }
  ui.showToast(`تم نسخ كود الخصم ${code}`)
}

function formatCouponSummary(coupon) {
  const valueText = coupon.discount_type === 'percentage'
    ? `خصم ${coupon.discount_value}%`
    : `خصم ${coupon.discount_value} ج.م`
  const parts = [valueText]
  if (coupon.min_order_amount) {
    parts.push(`الحد الأدنى للطلب ${coupon.min_order_amount} ج.م`)
  }
  if (coupon.ends_at) {
    parts.push(`ساري حتى ${String(coupon.ends_at).slice(0, 10)}`)
  }
  return parts.join(' · ')
}

async function handleChangePassword() {
  pwAlert.value = ''
  if (pwForm.next.length < 8) {
    pwAlert.value = 'كلمة المرور الجديدة يجب أن تكون 8 أحرف على الأقل.'
    pwAlertError.value = true
    return
  }
  if (pwForm.next !== pwForm.confirm) {
    pwAlert.value = 'كلمتا المرور الجديدتان غير متطابقتين.'
    pwAlertError.value = true
    return
  }

  try {
    await auth.changePassword({
      currentPassword: pwForm.current,
      newPassword: pwForm.next,
      confirmPassword: pwForm.confirm,
    })
    pwForm.current = ''
    pwForm.next = ''
    pwForm.confirm = ''
    pwAlert.value = 'تم تحديث كلمة المرور بنجاح.'
    pwAlertError.value = false
    ui.showToast('تم تحديث كلمة المرور بنجاح.')
  } catch (err) {
    pwAlert.value = err.message || 'تعذر تحديث كلمة المرور'
    pwAlertError.value = true
  }
}
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <AppHeader />

    <!-- Crimson Profile Banner -->
    <section class="profile-banner px-4 py-10 text-white sm:px-6 md:py-12">
      <div class="pointer-events-none absolute -top-16 -start-16 h-56 w-56 rounded-full bg-white/5" />
      <div class="pointer-events-none absolute -bottom-24 end-1/4 h-64 w-64 rounded-full bg-white/5" />

      <div class="relative mx-auto flex max-w-6xl flex-col justify-between gap-8 md:flex-row md:items-center">
        <div class="flex items-center gap-5">
          <div class="relative flex h-20 w-20 shrink-0 items-center justify-center rounded-full border-2 border-white/30 bg-white/15 text-2xl font-bold text-white shadow-inner">
            <span>{{ auth.initials }}</span>
            <span class="absolute bottom-0 end-0 flex h-6 w-6 items-center justify-center rounded-full border-2 border-[#7D1426] bg-emerald-500 text-white">
              <PhCheck weight="bold" class="text-xs" aria-hidden="true" />
            </span>
          </div>

          <div>
            <h1 class="text-2xl font-bold sm:text-3xl">{{ auth.user?.name }}</h1>
            <div class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-white/85 sm:text-sm">
              <span class="inline-flex items-center gap-1.5">
                <PhEnvelopeSimple class="text-[#C99A3E]" aria-hidden="true" />
                <span dir="ltr">{{ auth.user?.email }}</span>
              </span>
              <span class="inline-flex items-center gap-1.5">
                <PhPhone class="text-[#C99A3E]" aria-hidden="true" />
                <span dir="ltr">{{ auth.user?.phone }}</span>
              </span>
            </div>
          </div>
        </div>

        <div class="flex items-center gap-8 border-t border-white/15 pt-4 md:border-t-0 md:pt-0">
          <div class="text-center">
            <p class="text-2xl font-bold sm:text-3xl">{{ orders.length }}</p>
            <p class="mt-0.5 text-xs text-white/85">الطلبات</p>
          </div>
          <div class="h-10 w-px bg-white/15" />
          <div class="text-center">
            <p class="text-2xl font-bold text-[#FDE68A] sm:text-3xl">{{ cart.formatPrice(totalSpent) }}</p>
            <p class="mt-0.5 text-xs text-white/85">إجمالي المشتريات</p>
          </div>
        </div>
      </div>
    </section>

    <!-- Tabs Bar -->
    <div class="border-b" style="border-color: var(--rule); background-color: var(--surface);">
      <div class="mx-auto flex max-w-6xl items-center justify-start gap-2 overflow-x-auto px-4 sm:justify-center sm:px-6" role="tablist">
        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'info'"
          class="cursor-pointer inline-flex shrink-0 items-center gap-2 border-b-2 px-5 py-4 text-sm font-semibold transition-colors"
          :class="activeTab === 'info' ? 'border-[#9E1B32] text-[#9E1B32]' : 'border-transparent'"
          @click="setActiveTab('info')"
        >
          <PhUser class="text-base" aria-hidden="true" />
          <span>معلومات الحساب</span>
        </button>

        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'addresses'"
          class="cursor-pointer inline-flex shrink-0 items-center gap-2 border-b-2 px-5 py-4 text-sm font-semibold transition-colors"
          :class="activeTab === 'addresses' ? 'border-[#9E1B32] text-[#9E1B32]' : 'border-transparent'"
          @click="setActiveTab('addresses')"
        >
          <PhMapPin class="text-base" aria-hidden="true" />
          <span>العناوين</span>
          <span class="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-[#9E1B32]/10 px-1.5 text-[11px] font-bold text-[#9E1B32]">{{ addresses.length }}</span>
        </button>

        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'orders'"
          class="cursor-pointer inline-flex shrink-0 items-center gap-2 border-b-2 px-5 py-4 text-sm font-semibold transition-colors"
          :class="activeTab === 'orders' ? 'border-[#9E1B32] text-[#9E1B32]' : 'border-transparent'"
          @click="setActiveTab('orders')"
        >
          <PhShoppingBag class="text-base" aria-hidden="true" />
          <span>سجل الطلبات</span>
        </button>

        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'coupons'"
          class="cursor-pointer inline-flex shrink-0 items-center gap-2 border-b-2 px-5 py-4 text-sm font-semibold transition-colors"
          :class="activeTab === 'coupons' ? 'border-[#9E1B32] text-[#9E1B32]' : 'border-transparent'"
          @click="setActiveTab('coupons')"
        >
          <PhTicket class="text-base" aria-hidden="true" />
          <span>كوبوناتي</span>
          <span class="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-[#9E1B32]/10 px-1.5 text-[11px] font-bold text-[#9E1B32]">{{ auth.availableCoupons.length }}</span>
        </button>

        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'password'"
          class="cursor-pointer inline-flex shrink-0 items-center gap-2 border-b-2 px-5 py-4 text-sm font-semibold transition-colors"
          :class="activeTab === 'password' ? 'border-[#9E1B32] text-[#9E1B32]' : 'border-transparent'"
          @click="setActiveTab('password')"
        >
          <PhShieldCheck class="text-base" aria-hidden="true" />
          <span>تغيير كلمة المرور</span>
        </button>
      </div>
    </div>

    <!-- Panels -->
    <main class="flex-1 px-4 py-10 sm:px-6">
      <div class="mx-auto max-w-3xl">
        <!-- Account Info -->
        <section v-if="activeTab === 'info'" class="rounded-3xl border p-6 shadow-sm sm:p-8" style="border-color: var(--rule); background-color: var(--surface);">
          <div class="flex items-center gap-3 border-b pb-5" style="border-color: var(--rule);">
            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#C99A3E]/15 text-[#C99A3E]">
              <PhUserCircle weight="fill" class="text-2xl" aria-hidden="true" />
            </div>
            <div>
              <h2 class="text-lg font-bold">معلومات الحساب</h2>
              <p class="text-xs" style="color: var(--muted);">تحديث بياناتك الشخصية وعنوان التوصيل المعتمد</p>
            </div>
          </div>

          <form class="mt-6 space-y-4" @submit.prevent="saveProfile">
            <div class="grid gap-4 sm:grid-cols-2">
              <div>
                <label for="p-name" class="mb-1.5 block text-xs font-bold">الاسم الكامل</label>
                <input id="p-name" v-model="infoForm.name" type="text" required minlength="2" maxlength="100" autocomplete="name" class="w-full rounded-xl border px-3.5 py-2.5 text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
              </div>
              <div>
                <label for="p-phone" class="mb-1.5 block text-xs font-bold">رقم الهاتف</label>
                <input id="p-phone" v-model="infoForm.phone" type="tel" dir="ltr" required maxlength="24" autocomplete="tel" class="w-full rounded-xl border px-3.5 py-2.5 text-end text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
              </div>
            </div>

            <div>
              <label for="p-email" class="mb-1.5 block text-xs font-bold">البريد الإلكتروني</label>
              <input id="p-email" v-model="infoForm.email" type="email" dir="ltr" required maxlength="120" autocomplete="email" class="w-full rounded-xl border px-3.5 py-2.5 text-end text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
            </div>

            <button type="submit" class="btn-press cursor-pointer flex w-full items-center justify-center gap-2 rounded-xl bg-[#9E1B32] py-3 text-sm font-bold text-white hover:bg-[#7D1426]">
              <PhFloppyDisk weight="fill" class="text-lg" aria-hidden="true" />
              <span>حفظ التعديلات</span>
            </button>
          </form>
        </section>

        <!-- Addresses Tab -->
        <section v-else-if="activeTab === 'addresses'" class="rounded-3xl border p-6 shadow-sm sm:p-8" style="border-color: var(--rule); background-color: var(--surface);">
          <div class="flex flex-wrap items-center justify-between gap-4 border-b pb-5" style="border-color: var(--rule);">
            <div class="flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#9E1B32]/10 text-[#9E1B32]">
                <PhMapPin weight="fill" class="text-2xl" aria-hidden="true" />
              </div>
              <div>
                <h2 class="text-lg font-bold">عناوين التوصيل ({{ addresses.length }})</h2>
                <p class="text-xs" style="color: var(--muted);">إدارة عناوين التوصيل الخاصة بك وإضافة عناوين جديدة</p>
              </div>
            </div>

            <button
              type="button"
              class="btn-press cursor-pointer inline-flex items-center gap-1.5 rounded-xl bg-[#9E1B32] px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#7D1426]"
              @click="showAddressModal = true"
            >
              <PhPlus weight="bold" aria-hidden="true" />
              <span>إضافة عنوان جديد</span>
            </button>
          </div>

          <div v-if="loadingData && addresses.length === 0" class="mt-6 rounded-2xl border px-6 py-10 text-center text-sm font-semibold" style="border-color: var(--rule); background-color: var(--paper); color: var(--muted);">
            جارٍ تحميل العناوين...
          </div>

          <div v-else-if="addresses.length === 0" class="mt-6 rounded-2xl border px-6 py-10 text-center" style="border-color: var(--rule); background-color: var(--paper);">
            <PhMapPin class="mx-auto text-4xl text-[#9E1B32]" aria-hidden="true" />
            <p class="mt-3 text-sm font-bold">لا توجد عناوين محفوظة حتى الآن</p>
            <p class="mt-1 text-xs" style="color: var(--muted);">أضف عنوان منزلك أو مكتبك لتسريع إتمام الطلبات.</p>
            <button
              type="button"
              class="btn-press cursor-pointer mt-4 inline-flex items-center gap-1.5 rounded-xl bg-[#9E1B32] px-4 py-2 text-xs font-bold text-white hover:bg-[#7D1426]"
              @click="showAddressModal = true"
            >
              <PhPlus weight="bold" aria-hidden="true" />
              <span>إضافة عنوان جديد</span>
            </button>
          </div>

          <div v-else class="mt-6 space-y-3">
            <div
              v-for="addr in addresses"
              :key="addr.id"
              class="flex flex-col justify-between gap-3 rounded-2xl border p-4 sm:flex-row sm:items-center"
              style="border-color: var(--rule); background-color: var(--paper);"
            >
              <div>
                <div class="flex items-center gap-2">
                  <span class="text-sm font-bold">{{ addr.label || 'عنوان توصيل' }}</span>
                  <span v-if="addr.is_default" class="rounded-lg bg-emerald-500/10 px-2 py-0.5 text-[11px] font-bold text-emerald-700">افتراضي</span>
                </div>
                <p class="mt-1 text-xs" style="color: var(--muted);">
                  {{ addr.address }}
                  <span v-if="addr.city"> · {{ addr.city }}</span>
                  <span v-if="addr.governorate"> · {{ addr.governorate.name }}</span>
                </p>
              </div>
              <div class="flex items-center gap-2">
                <button
                  v-if="!addr.is_default"
                  type="button"
                  class="cursor-pointer rounded-xl border px-3 py-1.5 text-xs font-bold hover:border-[#9E1B32] hover:text-[#9E1B32]"
                  style="border-color: var(--rule-strong);"
                  @click="handleSetDefaultAddress(addr.id)"
                >
                  تعيين كافتراضي
                </button>
                <button
                  type="button"
                  class="cursor-pointer rounded-xl border p-2 text-red-600 hover:bg-red-500/10"
                  style="border-color: var(--rule-strong);"
                  title="حذف العنوان"
                  @click="handleDeleteAddress(addr.id)"
                >
                  <PhTrash class="text-sm" aria-hidden="true" />
                </button>
              </div>
            </div>
          </div>
        </section>

        <!-- Orders -->
        <section v-else-if="activeTab === 'orders'" class="rounded-3xl border p-6 shadow-sm sm:p-8" style="border-color: var(--rule); background-color: var(--surface);">
          <div class="flex flex-wrap items-center justify-between gap-3 border-b pb-5" style="border-color: var(--rule);">
            <div class="flex items-center gap-3">
              <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#9E1B32]/10 text-[#9E1B32]">
                <PhPackage weight="fill" class="text-2xl" aria-hidden="true" />
              </div>
              <div>
                <h2 class="text-lg font-bold">سجل الطلبات ({{ orders.length }})</h2>
                <p class="text-xs" style="color: var(--muted);">متابعة طلباتك وحالتها مباشرة من الإدارة</p>
              </div>
            </div>
            <button
              type="button"
              :disabled="loadingData"
              class="btn-press inline-flex cursor-pointer items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-bold transition-colors hover:border-[#9E1B32] hover:text-[#9E1B32] disabled:opacity-50"
              style="border-color: var(--rule-strong); background-color: var(--paper);"
              @click="refreshOrders"
            >
              <PhArrowsClockwise class="text-sm" :class="loadingData ? 'animate-spin' : ''" aria-hidden="true" />
              <span>تحديث الحالة</span>
            </button>
          </div>

          <div v-if="loadingData && orders.length === 0" class="mt-6 rounded-2xl border px-6 py-12 text-center text-sm font-semibold" style="border-color: var(--rule); background-color: var(--paper); color: var(--muted);">
            جارٍ تحميل سجل الطلبات...
          </div>

          <div v-else-if="orders.length === 0" class="mt-6 rounded-2xl border px-6 py-12 text-center" style="border-color: var(--rule); background-color: var(--paper);">
            <PhShoppingBag class="mx-auto text-4xl text-[#9E1B32]" aria-hidden="true" />
            <p class="mt-3 text-base font-bold">لا توجد طلبات سابقة حتى الآن</p>
            <RouterLink :to="{ name: 'category' }" class="btn-press mt-5 inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-5 py-2.5 text-xs font-bold text-white hover:bg-[#7D1426]">
              <span>تصفح الإصدارات</span>
              <PhArrowLeft aria-hidden="true" />
            </RouterLink>
          </div>

          <div v-else class="mt-6 space-y-5">
            <article
              v-for="order in orders"
              :key="order.id"
              class="overflow-hidden rounded-2xl border shadow-xs"
              style="border-color: var(--rule); background-color: var(--paper);"
            >
              <!-- Order Header -->
              <div class="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-4" style="border-color: var(--rule); background-color: var(--surface);">
                <div class="flex items-center gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#9E1B32]/10 text-[#9E1B32]">
                    <PhPackage weight="fill" class="text-xl" aria-hidden="true" />
                  </div>
                  <div>
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="font-mono text-sm font-bold text-[#9E1B32]" dir="ltr">
                        {{ order.order_number || `#${order.id}` }}
                      </span>
                      <span
                        v-if="order.payment_method"
                        class="rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                        style="border-color: var(--rule); color: var(--muted);"
                      >
                        {{ order.payment_method === 'card' ? 'بطاقة بنكية' : 'عند الاستلام' }}
                      </span>
                    </div>
                    <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs" style="color: var(--muted);">
                      <span>{{ formatOrderDate(order.created_at || order.date) }}</span>
                      <template v-if="order.governorate_name">
                        <span>·</span>
                        <span class="inline-flex items-center gap-1">
                          <PhMapPin weight="fill" class="text-[#C99A3E]" aria-hidden="true" />
                          {{ order.governorate_name }}
                        </span>
                      </template>
                    </p>
                  </div>
                </div>

                <span
                  class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-bold"
                  :class="ORDER_STATUS_CLASSES[order.status] || 'bg-slate-500/10 text-slate-600'"
                >
                  <component
                    :is="ORDER_STATUS_ICONS[order.status] || PhClock"
                    weight="fill"
                    class="text-sm"
                    aria-hidden="true"
                  />
                  <span>{{ ORDER_STATUS_LABELS[order.status] || order.status }}</span>
                </span>
              </div>

              <div class="p-5">
                <!-- Status Progress Stepper -->
                <div v-if="order.status !== 'cancelled'" class="mb-5 grid grid-cols-5 gap-2">
                  <div
                    v-for="(step, idx) in ORDER_STEPS"
                    :key="step.key"
                    class="relative flex flex-col items-center text-center"
                  >
                    <div
                      class="relative z-10 flex h-8 w-8 items-center justify-center rounded-full border text-sm transition-all"
                      :class="
                        idx < orderStepIndex(order.status)
                          ? 'border-[#9E1B32] bg-[#9E1B32] text-white'
                          : idx === orderStepIndex(order.status)
                            ? 'border-[#9E1B32] bg-[#9E1B32] text-white ring-4 ring-[#9E1B32]/15'
                            : 'border-black/15 bg-white text-black/35'
                      "
                    >
                      <component :is="step.icon" weight="bold" aria-hidden="true" />
                    </div>
                    <div
                      v-if="idx < ORDER_STEPS.length - 1"
                      class="absolute top-4 end-1/2 h-0.5 w-full"
                      :class="idx < orderStepIndex(order.status) ? 'bg-[#9E1B32]' : 'bg-black/10'"
                    />
                    <span
                      class="mt-1.5 text-[11px] leading-tight"
                      :class="idx <= orderStepIndex(order.status) ? 'font-bold' : 'font-medium'"
                      :style="idx <= orderStepIndex(order.status) ? { color: 'var(--ink)' } : { color: 'var(--muted)' }"
                    >
                      {{ step.label }}
                    </span>
                  </div>
                </div>
                <div v-else class="mb-4 flex items-center gap-2 rounded-xl bg-red-500/10 px-3.5 py-2.5 text-xs font-bold text-red-700">
                  <PhXCircle weight="fill" class="text-base shrink-0" aria-hidden="true" />
                  <span>تم إلغاء هذا الطلب.</span>
                </div>

                <!-- Items List -->
                <ul
                  v-if="order.items && order.items.length"
                  class="divide-y rounded-xl border text-xs"
                  style="border-color: var(--rule); background-color: var(--surface);"
                >
                  <li
                    v-for="item in order.items"
                    :key="item.id"
                    class="flex items-center justify-between gap-3 px-3.5 py-2.5"
                    style="border-color: var(--rule);"
                  >
                    <div class="flex min-w-0 items-center gap-2.5">
                      <PhBookOpen class="shrink-0 text-sm text-[#C99A3E]" aria-hidden="true" />
                      <span class="truncate font-semibold">{{ item.product_name }}</span>
                      <span class="shrink-0 rounded-md bg-black/5 px-1.5 py-0.5 text-[11px] font-bold" style="color: var(--muted);">
                        × {{ item.qty }}
                      </span>
                    </div>
                    <span class="shrink-0 font-bold">{{ cart.formatPrice(item.line_total) }}</span>
                  </li>
                </ul>

                <!-- Notes from Admin -->
                <p
                  v-if="order.notes"
                  class="mt-3 rounded-xl border px-3.5 py-2.5 text-xs"
                  style="border-color: var(--rule); background-color: var(--surface); color: var(--muted);"
                >
                  <strong style="color: var(--ink);">ملاحظات الإدارة:</strong> {{ order.notes }}
                </p>

                <!-- Totals Footer -->
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t pt-3.5 text-xs" style="border-color: var(--rule);">
                  <div class="flex flex-wrap items-center gap-3" style="color: var(--muted);">
                    <span class="inline-flex items-center gap-1">
                      <PhTruck class="text-sm text-[#C99A3E]" aria-hidden="true" />
                      الشحن: <strong style="color: var(--ink);">{{ cart.formatPrice(order.shipping_fee) }}</strong>
                    </span>
                    <span v-if="order.discount_amount > 0" class="inline-flex items-center gap-1 font-semibold text-emerald-700">
                      <PhTag weight="fill" class="text-sm" aria-hidden="true" />
                      خصم ({{ order.coupon_code }}): -{{ cart.formatPrice(order.discount_amount) }}
                    </span>
                  </div>
                  <div class="flex items-baseline gap-1.5">
                    <span style="color: var(--muted);">الإجمالي:</span>
                    <span class="text-base font-extrabold text-[#9E1B32]">
                      {{ cart.formatPrice(order.total) }}
                    </span>
                  </div>
                </div>
              </div>
            </article>
          </div>
        </section>

        <!-- Coupons -->
        <section v-else-if="activeTab === 'coupons'" class="rounded-3xl border p-6 shadow-sm sm:p-8" style="border-color: var(--rule); background-color: var(--surface);">
          <div class="flex items-center gap-3 border-b pb-5" style="border-color: var(--rule);">
            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#C99A3E]/15 text-[#C99A3E]">
              <PhTicket weight="fill" class="text-2xl" aria-hidden="true" />
            </div>
            <div>
              <h2 class="text-lg font-bold">كوبوناتي ({{ auth.availableCoupons.length }})</h2>
              <p class="text-xs" style="color: var(--muted);">أكواد الخصم المتاحة للاستخدام عند إتمام الطلب</p>
            </div>
          </div>

          <div v-if="loadingData && auth.availableCoupons.length === 0" class="mt-6 rounded-2xl border px-6 py-10 text-center text-sm font-semibold" style="border-color: var(--rule); background-color: var(--paper); color: var(--muted);">
            جارٍ تحميل الكوبونات...
          </div>

          <div v-else-if="auth.availableCoupons.length === 0" class="mt-6 rounded-2xl border px-6 py-10 text-center" style="border-color: var(--rule); background-color: var(--paper);">
            <PhTicket class="mx-auto text-4xl text-[#C99A3E]" aria-hidden="true" />
            <p class="mt-3 text-sm font-bold">لا توجد كوبونات خصم متاحة حالياً</p>
            <p class="mt-1.5 text-xs" style="color: var(--muted);">ستظهر هنا أكواد الخصم الخاصة بك عند توفر عروض جديدة</p>
            <RouterLink
              :to="{ name: 'category' }"
              class="btn-press mt-5 inline-flex items-center gap-2 rounded-xl bg-[#9E1B32] px-5 py-2.5 text-xs font-bold text-white transition-colors hover:bg-[#7D1426]"
            >
              <PhBookOpen class="text-base" aria-hidden="true" />
              <span>تصفح الإصدارات</span>
            </RouterLink>
          </div>

          <div v-else class="mt-6 space-y-4">
            <div
              v-for="coupon in auth.availableCoupons"
              :key="coupon.id"
              class="rounded-2xl border-2 border-dashed border-[#C99A3E]/60 p-5 sm:p-6"
              style="background-color: var(--paper);"
            >
              <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500/10 px-2.5 py-1 text-xs font-bold text-emerald-700">
                      <PhCheckCircle weight="fill" aria-hidden="true" />
                      <span>ساري الاستخدام</span>
                    </span>
                    <span
                      v-if="coupon.remaining_uses !== null && coupon.remaining_uses !== undefined"
                      class="inline-flex items-center rounded-lg bg-[#C99A3E]/15 px-2.5 py-1 text-xs font-bold text-[#9A7121]"
                    >
                      متبقي {{ coupon.remaining_uses }} استخدام
                    </span>
                  </div>
                  <h3 class="mt-2 text-base font-bold">{{ coupon.name || coupon.code }}</h3>
                  <p class="mt-1 text-xs" style="color: var(--muted);">{{ coupon.description || formatCouponSummary(coupon) }}</p>
                </div>
                <div class="flex items-center gap-2.5">
                  <code class="rounded-xl border px-4 py-2.5 text-base font-bold tracking-widest text-[#9E1B32]" style="border-color: var(--rule-strong); background-color: var(--surface);">{{ coupon.code }}</code>
                  <button type="button" class="btn-press cursor-pointer rounded-xl bg-[#9E1B32] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#7D1426]" @click="copyCoupon(coupon.code)">
                    نسخ الكود
                  </button>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- Change Password -->
        <section v-else class="rounded-3xl border p-6 shadow-sm sm:p-8" style="border-color: var(--rule); background-color: var(--surface);">
          <div class="flex items-center gap-3 border-b pb-5" style="border-color: var(--rule);">
            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#C99A3E]/15 text-[#C99A3E]">
              <PhKey weight="fill" class="text-2xl" aria-hidden="true" />
            </div>
            <div>
              <h2 class="text-lg font-bold">تغيير كلمة المرور</h2>
              <p class="text-xs" style="color: var(--muted);">قم بتحديث كلمة المرور للحفاظ على أمان حسابك</p>
            </div>
          </div>

          <div
            v-if="pwAlert"
            role="alert"
            class="mt-5 rounded-xl border px-4 py-3 text-xs font-semibold"
            :class="pwAlertError ? 'border-red-300 bg-red-50 text-red-800' : 'border-emerald-300 bg-emerald-50 text-emerald-800'"
          >
            {{ pwAlert }}
          </div>

          <form class="mt-6 space-y-4" @submit.prevent="handleChangePassword">
            <div>
              <label for="pw-cur" class="mb-1.5 block text-xs font-bold">كلمة المرور الحالية</label>
              <div class="relative">
                <input id="pw-cur" v-model="pwForm.current" :type="showPw.current ? 'text' : 'password'" required minlength="8" maxlength="128" autocomplete="current-password" class="w-full rounded-xl border py-2.5 ps-4 pe-11 text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
                <button type="button" aria-label="إظهار أو إخفاء كلمة المرور" class="cursor-pointer absolute top-1/2 end-3 -translate-y-1/2 p-1" style="color: var(--muted);" @click="showPw.current = !showPw.current">
                  <PhEyeSlash v-if="showPw.current" class="text-lg" aria-hidden="true" />
                  <PhEye v-else class="text-lg" aria-hidden="true" />
                </button>
              </div>
            </div>

            <div>
              <label for="pw-next" class="mb-1.5 block text-xs font-bold">كلمة المرور الجديدة</label>
              <div class="relative">
                <input id="pw-next" v-model="pwForm.next" :type="showPw.next ? 'text' : 'password'" required minlength="8" maxlength="128" autocomplete="new-password" placeholder="8 أحرف على الأقل" class="w-full rounded-xl border py-2.5 ps-4 pe-11 text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
                <button type="button" aria-label="إظهار أو إخفاء كلمة المرور" class="cursor-pointer absolute top-1/2 end-3 -translate-y-1/2 p-1" style="color: var(--muted);" @click="showPw.next = !showPw.next">
                  <PhEyeSlash v-if="showPw.next" class="text-lg" aria-hidden="true" />
                  <PhEye v-else class="text-lg" aria-hidden="true" />
                </button>
              </div>
            </div>

            <div>
              <label for="pw-conf" class="mb-1.5 block text-xs font-bold">تأكيد كلمة المرور الجديدة</label>
              <div class="relative">
                <input id="pw-conf" v-model="pwForm.confirm" :type="showPw.confirm ? 'text' : 'password'" required minlength="8" maxlength="128" autocomplete="new-password" class="w-full rounded-xl border py-2.5 ps-4 pe-11 text-sm" style="border-color: var(--rule-strong); background-color: var(--paper);" />
                <button type="button" aria-label="إظهار أو إخفاء كلمة المرور" class="cursor-pointer absolute top-1/2 end-3 -translate-y-1/2 p-1" style="color: var(--muted);" @click="showPw.confirm = !showPw.confirm">
                  <PhEyeSlash v-if="showPw.confirm" class="text-lg" aria-hidden="true" />
                  <PhEye v-else class="text-lg" aria-hidden="true" />
                </button>
              </div>
            </div>

            <button type="submit" class="btn-press cursor-pointer flex w-full items-center justify-center gap-2 rounded-xl bg-[#9E1B32] py-3.5 text-sm font-bold text-white hover:bg-[#7D1426]">
              <PhShieldCheck weight="fill" class="text-lg" aria-hidden="true" />
              <span>تحديث كلمة المرور</span>
            </button>
          </form>
        </section>
      </div>
    </main>

    <!-- Add Address Popup Modal -->
    <div
      v-if="showAddressModal"
      class="fixed inset-0 z-50 flex items-center justify-center p-4"
      role="dialog"
      aria-modal="true"
      aria-label="إضافة عنوان جديد"
    >
      <div class="absolute inset-0 bg-black/55 backdrop-blur-sm" @click="showAddressModal = false" />
      <div
        class="relative z-10 max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-3xl border p-6 shadow-2xl sm:p-10"
        style="border-color: var(--rule); background-color: var(--surface); color: var(--ink);"
      >
        <div class="flex items-center justify-between border-b pb-5" style="border-color: var(--rule);">
          <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#9E1B32]/10 text-[#9E1B32]">
              <PhMapPin weight="fill" class="text-xl" aria-hidden="true" />
            </div>
            <h3 class="text-xl font-bold">إضافة عنوان جديد</h3>
          </div>
          <button
            type="button"
            aria-label="إغلاق"
            class="cursor-pointer rounded-xl p-2 hover:bg-black/5"
            @click="showAddressModal = false"
          >
            <PhX class="text-xl" aria-hidden="true" />
          </button>
        </div>

        <form class="mt-6 space-y-5" @submit.prevent="handleAddAddress">
          <div
            v-if="addressError"
            role="alert"
            class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-xs font-semibold text-red-800"
          >
            {{ addressError }}
          </div>

          <div class="grid gap-5 sm:grid-cols-2">
            <div>
              <label class="mb-2 block text-sm font-bold">المحافظة <span class="text-[#9E1B32]">*</span></label>
              <GovernorateSelect
                v-model="addressForm.governorate_id"
                :governorates="governorates"
                :invalid="Boolean(addressError && !addressForm.governorate_id)"
                placeholder="اختر المحافظة"
              />
            </div>
            <div>
              <label for="addr-label" class="mb-2 block text-sm font-bold">تسمية العنوان (اختياري)</label>
              <input
                id="addr-label"
                v-model="addressForm.label"
                type="text"
                maxlength="100"
                placeholder="مثال: المنزل / المكتب"
                class="w-full rounded-xl border px-4 py-3 text-sm focus:border-[#9E1B32] focus:outline-none"
                style="border-color: var(--rule-strong); background-color: var(--paper);"
              />
            </div>
          </div>

          <div>
            <label for="addr-city" class="mb-2 block text-sm font-bold">المدينة / المنطقة</label>
            <input
              id="addr-city"
              v-model="addressForm.city"
              type="text"
              maxlength="100"
              placeholder="مثال: وسط البلد"
              class="w-full rounded-xl border px-4 py-3 text-sm focus:border-[#9E1B32] focus:outline-none"
              style="border-color: var(--rule-strong); background-color: var(--paper);"
            />
          </div>

          <div>
            <label for="addr-line" class="mb-2 block text-sm font-bold">العنوان بالتفصيل <span class="text-[#9E1B32]">*</span></label>
            <textarea
              id="addr-line"
              v-model="addressForm.address"
              rows="2"
              required
              maxlength="255"
              placeholder="الشارع، رقم العقار، الدور، الشقة، علامة مميزة..."
              class="w-full rounded-xl border px-4 py-3 text-sm focus:border-[#9E1B32] focus:outline-none"
              style="border-color: var(--rule-strong); background-color: var(--paper);"
            />
          </div>

          <label class="inline-flex cursor-pointer items-center gap-2.5 text-sm font-bold">
            <input v-model="addressForm.is_default" type="checkbox" class="h-4 w-4 accent-[#9E1B32]" />
            <span>تعيين كعنوان افتراضي</span>
          </label>

          <div class="flex gap-3 border-t pt-5" style="border-color: var(--rule);">
            <button
              type="button"
              class="btn-press cursor-pointer rounded-xl border px-6 py-3 text-sm font-bold hover:bg-black/5"
              style="border-color: var(--rule-strong);"
              @click="showAddressModal = false"
            >
              إلغاء
            </button>
            <button
              type="submit"
              :disabled="savingAddress"
              class="btn-press cursor-pointer flex flex-1 items-center justify-center gap-2 rounded-xl bg-[#9E1B32] py-3 text-sm font-bold text-white hover:bg-[#7D1426] disabled:opacity-50"
            >
              <PhPlus weight="bold" aria-hidden="true" />
              <span>{{ savingAddress ? 'جارٍ الحفظ...' : 'إضافة العنوان' }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <AppFooter />
  </div>
</template>
