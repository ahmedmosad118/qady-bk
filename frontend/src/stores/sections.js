import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { apiRequest } from '@/services/apiClient'

export const DEFAULT_STORE_SECTIONS = [
  {
    id: 'top_bar',
    type: 'top_bar',
    is_visible: true,
    is_custom: false,
    data: {
      phone: '01229619599',
      is_animated: false,
      items: [
        { icon: 'truck', text: 'توصيل سريع لجميع محافظات مصر' },
        { icon: 'pin', text: '29 شارع عبد الخالق ثروت، وسط البلد' },
      ],
    },
  },
  {
    id: 'hero',
    type: 'hero',
    is_visible: true,
    is_custom: false,
    data: {
      badge_text: 'إصدارات قانونية محققة · تحديثات ٢٠٢٥ – ٢٠٢٦',
      title_prefix: 'مرجعك الأول للموسوعات',
      title_highlight: 'والإصدارات القانونية',
      title_suffix: 'في مصر والعالم العربي',
      description: 'نضع بين يدي السادة القضاة والمحامين والباحثين القانونيين أمهات الكتب الفقهية، شروح القوانين المصرية والعربية، وصيغ المذكرات والدعاوى في طبعات محققة وتجليد فاخر يليق بمكتبتك القانونية.',
      primary_cta_text: 'تصفح الفهرس الكامل',
      primary_cta_href: '#catalog',
      secondary_cta_text: 'تصفح الأقسام القانونية',
      secondary_cta_href: '#categories',
      featured_badge_text: 'إصدار مختار',
      featured_book_ids: [],
      stats: [
        { value: '+30', label: 'عاماً من النشر القانوني' },
        { value: '100%', label: 'طبعات محققة ومعتمدة' },
        { value: '27', label: 'محافظة شحن سريع ومؤمّن' },
      ],
    },
  },
  {
    id: 'trust_pillars',
    type: 'trust_pillars',
    is_visible: true,
    is_custom: false,
    data: {
      items: [
        { icon: 'seal', title: 'تحقيق ومراجعة قضائية', description: 'نصوص مدققة ومزودة بأحدث مبادئ محكمة النقض والإدارية العليا.' },
        { icon: 'book', title: 'طبعات فاخرة أصلية', description: 'ورق شمواه مريح للعين وتجليد جلدي مذهب يدوم لسنوات.' },
        { icon: 'package', title: 'شحن مؤمّن لجميع المحافظات', description: 'تغليف خاص يحفظ الكتب والموسوعات حتى باب مكتبك أو منزلك.' },
        { icon: 'search', title: 'خدمة توفير المراجع النادرة', description: 'فريق متخصص لمساعدة الباحثين في توفير الطبعات النادرة والرسائل العلمية.' },
      ],
    },
  },
  {
    id: 'categories',
    type: 'categories',
    is_visible: true,
    is_custom: false,
    data: {
      eyebrow: 'تصفح حسب التخصص',
      title: 'الأقسام والفروع القانونية',
      subtitle: 'اختر التخصص القانوني للانتقال لصفحة القسم واستعراض الكتب مع فلاتر السنة والناشر.',
    },
  },
  {
    id: 'catalog',
    type: 'catalog',
    is_visible: true,
    is_custom: false,
    data: {
      eyebrow: 'الفهرس الكامل',
      title: 'الإصدارات والمراجع القانونية',
    },
  },
  {
    id: 'about_inquiry',
    type: 'about_inquiry',
    is_visible: true,
    is_custom: false,
    data: {
      eyebrow: 'عن مكتبة دار القاضي',
      title: 'في قلب وسط البلد، على بُعد خطوات من دور القضاء',
      description: 'منذ تأسيسها في شارع عبد الخالق ثروت بوسط القاهرة، تحرص مكتبة دار القاضي على تقديم أمهات المراجع القانونية وموسوعات كبار فقهاء القانون المصري والعربي، مع متابعة مستمرة لأحدث التشريعات وأحكام محكمة النقض ومجلس الدولة.',
      address_title: 'المقر الرئيسي',
      address_text: '29 شارع عبد الخالق ثروت، وسط البلد، القاهرة',
      hours_title: 'مواعيد العمل',
      hours_text: 'السبت – الخميس: 9:30 صباحاً حتى 9:30 مساءً',
      form_title: 'استفسر عن كتاب أو اطلب قائمة الإصدارات',
      show_inquiry_form: true,
    },
  },
]

export const useSectionsStore = defineStore('sections', () => {
  const sections = ref(DEFAULT_STORE_SECTIONS)
  const loaded = ref(false)
  let pendingFetch = null

  const topBarSection = computed(() =>
    sections.value.find((s) => s.type === 'top_bar') || null
  )

  const visibleHomeSections = computed(() =>
    sections.value.filter((s) => s && s.type !== 'top_bar' && s.is_visible !== false)
  )

  async function fetchSections() {
    if (loaded.value) return
    if (pendingFetch) return pendingFetch
    pendingFetch = (async () => {
      try {
        const res = await apiRequest('/store/sections', { timeoutMs: 5000 })
        if (Array.isArray(res?.data) && res.data.length > 0) {
          sections.value = res.data
        }
        loaded.value = true
      } catch {
        // Keep default sections
      } finally {
        pendingFetch = null
      }
    })()
    return pendingFetch
  }

  return {
    sections,
    topBarSection,
    visibleHomeSections,
    fetchSections,
  }
})
