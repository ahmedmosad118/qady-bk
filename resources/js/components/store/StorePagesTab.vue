<template>
  <div class="space-y-4">
    <!-- Top Header & Save Bar -->
    <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] px-5 py-4">
        <div>
          <h2 class="text-sm font-bold text-[var(--text)] sm:text-base">
            {{ $t('storeManagement.pages.title') }}
          </h2>
          <p class="mt-0.5 text-xs text-[var(--muted)]">
            {{ $t('storeManagement.pages.subtitle') }}
          </p>
        </div>

        <button
          type="button"
          :disabled="saving || loading"
          class="inline-flex h-10 items-center gap-2 rounded-xl bg-[var(--crimson)] px-5 text-xs font-bold text-white shadow-sm shadow-[var(--crimson)]/20 transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
          @click="savePages"
        >
          <Save class="h-4 w-4" aria-hidden="true" />
          <span>{{ saving ? $t('common.saving') : $t('storeManagement.saveAndPublish') }}</span>
        </button>
      </div>

      <div v-if="loading" class="py-12 text-center text-sm text-[var(--muted)]">
        {{ $t('common.loading') }}
      </div>

      <div v-else class="grid grid-cols-1 gap-0 lg:grid-cols-12">
        <!-- Page Selector Sidebar -->
        <div class="border-b border-[var(--border)] p-4 lg:col-span-4 lg:border-b-0 lg:border-e">
          <p class="mb-2.5 px-1 text-xs font-bold text-[var(--muted)]">
            {{ $t('storeManagement.pages.pagesListTitle') }}
          </p>
          <div class="space-y-1.5">
            <button
              v-for="item in pageOrder"
              :key="item.slug"
              type="button"
              class="flex w-full items-center justify-between gap-2 rounded-xl border px-3.5 py-3 text-start transition-colors cursor-pointer"
              :class="activeSlug === item.slug
                ? 'border-[var(--crimson)] bg-[var(--crimson)]/10 text-[var(--text)]'
                : 'border-[var(--border)] bg-[var(--bg)] text-[var(--text)] hover:border-[var(--crimson)]/40'"
              @click="activeSlug = item.slug"
            >
              <div class="flex min-w-0 items-center gap-2.5">
                <component :is="item.icon" class="h-4 w-4 shrink-0 text-[var(--crimson)]" aria-hidden="true" />
                <div class="min-w-0">
                  <span class="block truncate text-xs font-bold sm:text-sm">
                    {{ form.pages[item.slug]?.title || $t(item.labelKey) }}
                  </span>
                  <span class="block truncate font-mono text-[11px] text-[var(--muted)]" dir="ltr">
                    /{{ item.slug }}
                  </span>
                </div>
              </div>
              <span
                class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold"
                :class="form.pages[item.slug]?.is_published
                  ? 'bg-emerald-500/10 text-emerald-600'
                  : 'bg-slate-500/10 text-slate-500'"
              >
                {{ form.pages[item.slug]?.is_published ? $t('storeManagement.published') : $t('common.inactive') }}
              </span>
            </button>
          </div>

          <!-- Pricing Currency Note (EGP) -->
          <div class="mt-5 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3.5">
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">
              {{ $t('storeManagement.pages.pricingCurrencyNoteLabel') }}
            </label>
            <textarea
              v-model="form.pricing_currency_note"
              rows="3"
              maxlength="500"
              class="w-full rounded-xl border border-[var(--border)] bg-[var(--card)] px-3 py-2 text-xs leading-relaxed text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
              :placeholder="$t('storeManagement.pages.pricingCurrencyNotePlaceholder')"
            />
            <p class="mt-1.5 text-[11px] text-[var(--muted)]">
              {{ $t('storeManagement.pages.pricingCurrencyNoteHint') }}
            </p>
          </div>
        </div>

        <!-- Active Page Editor -->
        <div v-if="activePage" class="space-y-5 p-5 lg:col-span-8">
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] pb-3.5">
            <div>
              <h3 class="text-sm font-extrabold text-[var(--text)] sm:text-base">
                {{ $t(activeMeta.labelKey) }}
              </h3>
              <p class="mt-0.5 font-mono text-xs text-[var(--muted)]" dir="ltr">
                /{{ activePage.slug }}
              </p>
            </div>

            <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 py-2 text-xs font-bold text-[var(--text)]">
              <input
                v-model="activePage.is_published"
                type="checkbox"
                class="h-4 w-4 accent-[var(--crimson)]"
              />
              <span>{{ $t('storeManagement.pages.isPublished') }}</span>
            </label>
          </div>

          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                {{ $t('storeManagement.pages.pageTitle') }}
              </label>
              <input
                v-model="activePage.title"
                type="text"
                maxlength="200"
                required
                class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
              />
            </div>

            <div>
              <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                {{ $t('storeManagement.pages.pageSubtitle') }}
              </label>
              <input
                v-model="activePage.subtitle"
                type="text"
                maxlength="400"
                class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
              />
            </div>
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
              {{ $t('storeManagement.pages.pageContent') }}
            </label>
            <textarea
              v-model="activePage.content"
              :rows="activeSlug === 'contact-us' ? 5 : 14"
              maxlength="30000"
              class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3.5 text-sm leading-relaxed text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
              :placeholder="$t('storeManagement.pages.pageContentPlaceholder')"
            />
            <p class="mt-1.5 text-[11px] text-[var(--muted)]">
              {{ $t('storeManagement.pages.pageContentHint') }}
            </p>
          </div>

          <!-- Contact Us Structured Details -->
          <div
            v-if="activeSlug === 'contact-us'"
            class="space-y-4 rounded-2xl border border-[var(--border)] bg-[var(--bg)] p-4 sm:p-5"
          >
            <div class="border-b border-[var(--border)] pb-3">
              <h4 class="text-sm font-bold text-[var(--text)]">
                {{ $t('storeManagement.pages.contactInfoTitle') }}
              </h4>
              <p class="mt-0.5 text-xs text-[var(--muted)]">
                {{ $t('storeManagement.pages.contactInfoSubtitle') }}
              </p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.pages.contactEmail') }}
                </label>
                <input
                  v-model="form.contact.email"
                  type="email"
                  dir="ltr"
                  maxlength="150"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--card)] px-3.5 text-start text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                />
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.pages.contactPhone') }}
                </label>
                <input
                  v-model="form.contact.phone"
                  type="text"
                  dir="ltr"
                  maxlength="50"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--card)] px-3.5 text-start text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                />
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.pages.contactWhatsapp') }}
                </label>
                <input
                  v-model="form.contact.whatsapp"
                  type="text"
                  dir="ltr"
                  maxlength="50"
                  placeholder="201229619599"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--card)] px-3.5 text-start text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                />
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.pages.contactWorkingHours') }}
                </label>
                <input
                  v-model="form.contact.working_hours"
                  type="text"
                  maxlength="250"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--card)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                />
              </div>
            </div>

            <div>
              <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                {{ $t('storeManagement.pages.contactAddress') }}
              </label>
              <input
                v-model="form.contact.address"
                type="text"
                maxlength="500"
                class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--card)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
              />
            </div>

            <div>
              <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                {{ $t('storeManagement.pages.contactMapUrl') }}
              </label>
              <input
                v-model="form.contact.map_url"
                type="url"
                dir="ltr"
                maxlength="1000"
                placeholder="https://maps.google.com/?q=..."
                class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--card)] px-3.5 text-start text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
              />
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { BookOpen, FileText, Mail, RotateCcw, Save, Truck } from 'lucide-vue-next';
import api from '../../services/api';
import alert from '../../services/alert';

const { t } = useI18n();

const pageOrder = [
  { slug: 'terms-and-conditions', labelKey: 'storeManagement.pages.slugs.terms', icon: FileText },
  { slug: 'delivery-policy', labelKey: 'storeManagement.pages.slugs.delivery', icon: Truck },
  { slug: 'refund-policy', labelKey: 'storeManagement.pages.slugs.refund', icon: RotateCcw },
  { slug: 'about-us', labelKey: 'storeManagement.pages.slugs.about', icon: BookOpen },
  { slug: 'contact-us', labelKey: 'storeManagement.pages.slugs.contact', icon: Mail },
];

const loading = ref(false);
const saving = ref(false);
const activeSlug = ref('terms-and-conditions');

const form = reactive({
  pricing_currency_note: '',
  contact: {
    email: '',
    phone: '',
    whatsapp: '',
    address: '',
    working_hours: '',
    map_url: '',
  },
  pages: {},
});

const activePage = computed(() => form.pages[activeSlug.value] || null);
const activeMeta = computed(
  () => pageOrder.find((item) => item.slug === activeSlug.value) || pageOrder[0]
);

const hydrateForm = (data) => {
  form.pricing_currency_note = data?.pricing_currency_note ?? '';
  form.contact.email = data?.contact?.email ?? '';
  form.contact.phone = data?.contact?.phone ?? '';
  form.contact.whatsapp = data?.contact?.whatsapp ?? '';
  form.contact.address = data?.contact?.address ?? '';
  form.contact.working_hours = data?.contact?.working_hours ?? '';
  form.contact.map_url = data?.contact?.map_url ?? '';

  const incomingPages = data?.pages || {};
  const nextPages = {};
  for (const item of pageOrder) {
    const src = incomingPages[item.slug] || {};
    nextPages[item.slug] = {
      slug: item.slug,
      title: src.title ?? '',
      subtitle: src.subtitle ?? '',
      content: src.content ?? '',
      is_published: src.is_published !== undefined ? Boolean(src.is_published) : true,
    };
  }
  form.pages = nextPages;
};

const loadPages = async () => {
  loading.value = true;
  try {
    const res = await api.get('/store/settings/pages');
    hydrateForm(res?.data?.data || {});
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    loading.value = false;
  }
};

const savePages = async () => {
  saving.value = true;
  try {
    const payload = {
      pricing_currency_note: form.pricing_currency_note,
      contact: {
        email: form.contact.email || null,
        phone: form.contact.phone || null,
        whatsapp: form.contact.whatsapp || null,
        address: form.contact.address || null,
        working_hours: form.contact.working_hours || null,
        map_url: form.contact.map_url || null,
      },
      pages: pageOrder.map((item) => ({
        slug: item.slug,
        title: form.pages[item.slug]?.title || '',
        subtitle: form.pages[item.slug]?.subtitle || '',
        content: form.pages[item.slug]?.content || '',
        is_published: Boolean(form.pages[item.slug]?.is_published),
      })),
    };

    const res = await api.put('/store/settings/pages', payload);
    hydrateForm(res?.data?.data || {});
    alert.success({ title: t('common.successSave') });
  } catch (err) {
    const errors = err.response?.data?.errors;
    const msg = errors ? Object.values(errors)[0]?.[0] : err.response?.data?.message;
    alert.error({ title: t('common.validationError'), text: msg || '' });
  } finally {
    saving.value = false;
  }
};

onMounted(() => {
  loadPages();
});
</script>
