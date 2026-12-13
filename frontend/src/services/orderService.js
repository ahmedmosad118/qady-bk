import { isValidPhone, sanitizeText } from '@/utils/security'
import { apiRequest, resolveApiConfig } from './apiClient'

function isApiConfigured() {
  return Boolean(resolveApiConfig().baseUrl)
}

export const orderService = {
  async listOrders() {
    if (!isApiConfigured()) {
      return []
    }
    try {
      const res = await apiRequest('/orders')
      return Array.isArray(res?.data) ? res.data : (Array.isArray(res) ? res : [])
    } catch {
      return []
    }
  },

  async createOrder(orderPayload) {
    const customerName = sanitizeText(orderPayload?.customerName, 100)
    const address = sanitizeText(orderPayload?.address, 250)
    const city = sanitizeText(orderPayload?.city, 60)
    const phone = sanitizeText(orderPayload?.phone, 24)

    if (customerName.length < 2 || !isValidPhone(phone) || address.length < 5) {
      throw new Error('يرجى إدخال بيانات التوصيل كاملة وبشكل صحيح.')
    }
    if (!Array.isArray(orderPayload?.items) || orderPayload.items.length === 0) {
      throw new Error('السلة فارغة.')
    }
    if (!isApiConfigured()) {
      const err = new Error('خدمة إتمام الطلبات غير متصلة بالخادم حالياً. يرجى التواصل عبر الهاتف 01229619599.')
      err.code = 'SERVICE_UNAVAILABLE'
      throw err
    }

    const res = await apiRequest('/orders', {
      method: 'POST',
      body: {
        customer_name: customerName,
        phone,
        governorate_id: orderPayload.governorate_id ? Number(orderPayload.governorate_id) : null,
        address_id: orderPayload.address_id || null,
        city,
        address,
        coupon_code: orderPayload.coupon_code ? sanitizeText(orderPayload.coupon_code, 40) : null,
        payment_method: sanitizeText(orderPayload.paymentMethod, 30),
        items: orderPayload.items.map((item) => ({
          id: sanitizeText(String(item.id), 64),
          qty: Math.max(1, Math.min(50, Number(item.qty) || 1)),
        })),
      },
    })
    return res?.data || res
  },

  async validateCoupon(code, subtotal) {
    const cleanCode = sanitizeText(code, 40).toUpperCase()
    if (!cleanCode) {
      throw new Error('يرجى إدخال كود الخصم.')
    }
    if (!isApiConfigured()) {
      const err = new Error('خدمة التحقق من الكوبون غير متصلة بالخادم حالياً.')
      err.code = 'SERVICE_UNAVAILABLE'
      throw err
    }
    const res = await apiRequest('/store/coupons/validate', {
      method: 'POST',
      body: { code: cleanCode, subtotal: Number(subtotal) || 0 },
    })
    return res?.data || res
  },
}

export const inquiryService = {
  async submit(payload) {
    const name = sanitizeText(payload?.name, 100)
    const phone = sanitizeText(payload?.phone, 24)
    const message = sanitizeText(payload?.message, 1000)

    if (name.length < 2 || !isValidPhone(phone) || message.length < 10) {
      throw new Error('يرجى إدخال الاسم ورقم الهاتف الصحيح ونص الاستفسار (10 أحرف على الأقل).')
    }
    if (!isApiConfigured()) {
      const err = new Error('خدمة استقبال الاستفسارات غير متصلة بالخادم حالياً. يمكنك الاتصال بنا مباشرة على 01229619599.')
      err.code = 'SERVICE_UNAVAILABLE'
      throw err
    }

    return apiRequest('/inquiries', {
      method: 'POST',
      body: { name, phone, message },
    })
  },
}
