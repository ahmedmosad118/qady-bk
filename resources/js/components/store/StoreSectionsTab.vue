<template>
  <div class="space-y-4">
    <!-- Sub-Tabs Switcher -->
    <div class="inline-flex flex-wrap items-center gap-1.5 rounded-2xl border border-[var(--border)] bg-[var(--card)] p-1.5">
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-colors cursor-pointer sm:text-sm"
        :class="subTab === 'homeSections'
          ? 'bg-[var(--crimson)] text-white shadow-sm'
          : 'text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]'"
        @click="subTab = 'homeSections'"
      >
        <Layers class="h-4 w-4" aria-hidden="true" />
        <span>{{ $t('storeManagement.homeSections.subTabHomeSections') }}</span>
      </button>
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-colors cursor-pointer sm:text-sm"
        :class="subTab === 'topBar'
          ? 'bg-[var(--crimson)] text-white shadow-sm'
          : 'text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]'"
        @click="subTab = 'topBar'"
      >
        <Megaphone class="h-4 w-4" aria-hidden="true" />
        <span>{{ $t('storeManagement.homeSections.subTabLegacyStudio') }}</span>
      </button>
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-colors cursor-pointer sm:text-sm"
        :class="subTab === 'footer'
          ? 'bg-[var(--crimson)] text-white shadow-sm'
          : 'text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)]'"
        @click="subTab = 'footer'"
      >
        <PanelBottom class="h-4 w-4" aria-hidden="true" />
        <span>{{ $t('storeManagement.homeSections.subTabFooter') }}</span>
      </button>
    </div>

    <StoreHomeSectionsManager v-if="subTab === 'homeSections'" />

    <!-- Top Bar Settings Panel -->
    <div v-else-if="subTab === 'topBar'" class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] px-5 py-4">
        <div>
          <h2 class="text-sm font-bold text-[var(--text)] sm:text-base">
            {{ $t('storeManagement.sectionTypes.top_bar') }}
          </h2>
          <p class="mt-0.5 text-xs text-[var(--muted)]">
            {{ $t('storeManagement.topBarItems') }}
          </p>
        </div>

        <button
          type="button"
          :disabled="saving || loading"
          class="inline-flex h-9 items-center gap-2 rounded-xl bg-[var(--crimson)] px-4 text-xs font-bold text-white shadow-sm shadow-[var(--crimson)]/20 transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
          @click="saveSections"
        >
          <Save class="h-4 w-4" aria-hidden="true" />
          <span>{{ saving ? $t('common.saving') : $t('storeManagement.saveAndPublish') }}</span>
        </button>
      </div>

      <div v-if="loading" class="py-12 text-center text-sm text-[var(--muted)]">
        {{ $t('common.loading') }}
      </div>

      <div v-else-if="topBarSection" class="space-y-4 p-5">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label class="flex cursor-pointer items-center justify-between rounded-xl border border-[var(--border)] bg-[var(--bg)] px-4 py-3">
            <span class="text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.visible') }}</span>
            <input
              v-model="topBarSection.is_visible"
              type="checkbox"
              class="h-4 w-4 accent-[var(--crimson)]"
            />
          </label>

          <label class="flex cursor-pointer items-center justify-between rounded-xl border border-[var(--border)] bg-[var(--bg)] px-4 py-3">
            <span class="text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.topBarAnimated') }}</span>
            <input
              v-model="topBarSection.data.is_animated"
              type="checkbox"
              class="h-4 w-4 accent-[var(--crimson)]"
            />
          </label>
        </div>

        <div class="sm:max-w-sm">
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
            {{ $t('storeManagement.topBarPhone') }}
          </label>
          <input
            v-model="topBarSection.data.phone"
            type="text"
            dir="ltr"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-end text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </div>

        <div class="space-y-2.5">
          <div class="flex items-center justify-between">
            <label class="text-xs font-bold text-[var(--muted)]">
              {{ $t('storeManagement.topBarItems') }}
            </label>
            <button
              type="button"
              class="inline-flex h-8 items-center gap-1 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-3 text-xs font-bold text-[var(--text)] hover:border-[var(--crimson)] cursor-pointer"
              @click="addTopBarItem"
            >
              <Plus class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ $t('storeManagement.addTopBarItem') }}</span>
            </button>
          </div>

          <div
            v-for="(item, idx) in (topBarSection.data.items || [])"
            :key="idx"
            class="flex flex-wrap items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2.5"
          >
            <select
              v-model="item.icon"
              class="h-9 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 text-xs font-semibold text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            >
              <option value="truck">{{ $t('storeManagement.icons.truck') }}</option>
              <option value="pin">{{ $t('storeManagement.icons.pin') }}</option>
              <option value="sparkle">{{ $t('storeManagement.icons.sparkle') }}</option>
              <option value="seal">{{ $t('storeManagement.icons.seal') }}</option>
              <option value="book">{{ $t('storeManagement.icons.book') }}</option>
              <option value="package">{{ $t('storeManagement.icons.package') }}</option>
              <option value="scales">{{ $t('storeManagement.icons.scales') }}</option>
            </select>

            <input
              v-model="item.text"
              type="text"
              :placeholder="$t('storeManagement.topBarItemText')"
              class="h-9 min-w-[200px] flex-1 rounded-lg border border-[var(--border)] bg-[var(--card)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />

            <button
              type="button"
              class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[var(--muted)] hover:bg-[var(--crimson-soft)] hover:text-[var(--crimson)] cursor-pointer"
              :title="$t('common.delete')"
              @click="removeTopBarItem(idx)"
            >
              <Trash2 class="h-4 w-4" aria-hidden="true" />
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Footer Settings Panel -->
    <div v-else class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] px-5 py-4">
        <div>
          <h2 class="text-sm font-bold text-[var(--text)] sm:text-base">
            {{ $t('storeManagement.footerSettings.title') }}
          </h2>
          <p class="mt-0.5 text-xs text-[var(--muted)]">
            {{ $t('storeManagement.footerSettings.subtitle') }}
          </p>
        </div>

        <button
          type="button"
          :disabled="saving || loading"
          class="inline-flex h-9 items-center gap-2 rounded-xl bg-[var(--crimson)] px-4 text-xs font-bold text-white shadow-sm shadow-[var(--crimson)]/20 transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
          @click="saveSections"
        >
          <Save class="h-4 w-4" aria-hidden="true" />
          <span>{{ saving ? $t('common.saving') : $t('storeManagement.saveAndPublish') }}</span>
        </button>
      </div>

      <div v-if="loading" class="py-12 text-center text-sm text-[var(--muted)]">
        {{ $t('common.loading') }}
      </div>

      <div v-else-if="footerSection" class="space-y-4 p-5">
        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
            {{ $t('storeManagement.footerSettings.headline') }}
          </label>
          <input
            v-model="footerSection.data.headline"
            type="text"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </div>

        <div class="space-y-2.5">
          <div class="flex items-center justify-between">
            <label class="text-xs font-bold text-[var(--muted)]">
              {{ $t('storeManagement.footerSettings.highlights') }}
            </label>
            <button
              type="button"
              class="inline-flex h-8 items-center gap-1 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-3 text-xs font-bold text-[var(--text)] hover:border-[var(--crimson)] cursor-pointer"
              @click="addFooterHighlight"
            >
              <Plus class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ $t('storeManagement.footerSettings.addHighlight') }}</span>
            </button>
          </div>

          <div
            v-for="(_, idx) in (footerSection.data.highlights || [])"
            :key="`fh-${idx}`"
            class="flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2.5"
          >
            <input
              v-model="footerSection.data.highlights[idx]"
              type="text"
              :placeholder="$t('storeManagement.footerSettings.highlightPlaceholder')"
              class="h-9 flex-1 rounded-lg border border-[var(--border)] bg-[var(--card)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
            <button
              type="button"
              class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[var(--muted)] hover:bg-[var(--crimson-soft)] hover:text-[var(--crimson)] cursor-pointer"
              :title="$t('common.delete')"
              @click="removeFooterHighlight(idx)"
            >
              <Trash2 class="h-4 w-4" aria-hidden="true" />
            </button>
          </div>
        </div>

        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
            {{ $t('storeManagement.footerSettings.description') }}
          </label>
          <textarea
            v-model="footerSection.data.description"
            rows="3"
            class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 py-2.5 text-sm leading-relaxed text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </div>

        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
            {{ $t('storeManagement.footerSettings.tagline') }}
          </label>
          <input
            v-model="footerSection.data.tagline"
            type="text"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
              {{ $t('storeManagement.footerSettings.address') }}
            </label>
            <input
              v-model="footerSection.data.address"
              type="text"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
              {{ $t('storeManagement.footerSettings.phone') }}
            </label>
            <input
              v-model="footerSection.data.phone"
              type="text"
              dir="ltr"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-end text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
        </div>

        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
            {{ $t('storeManagement.footerSettings.bottomTagline') }}
          </label>
          <input
            v-model="footerSection.data.bottom_tagline"
            type="text"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Layers, Megaphone, PanelBottom, Plus, Save, Trash2 } from 'lucide-vue-next';
import api from '../../services/api';
import { useNotificationStore } from '../../stores/notification';
import StoreHomeSectionsManager from './StoreHomeSectionsManager.vue';

const { t } = useI18n();
const notificationStore = useNotificationStore();

const subTab = ref('homeSections');
const allSections = ref([]);
const loading = ref(false);
const saving = ref(false);

const topBarSection = computed(() =>
  allSections.value.find((s) => s.type === 'top_bar') || null
);

const footerSection = computed(() =>
  allSections.value.find((s) => s.type === 'footer') || null
);

const loadSections = async () => {
  loading.value = true;
  try {
    const res = await api.get('/store/settings/sections');
    allSections.value = Array.isArray(res.data?.data) ? res.data.data : [];
    if (topBarSection.value && !Array.isArray(topBarSection.value.data?.items)) {
      topBarSection.value.data = { ...(topBarSection.value.data || {}), items: [] };
    }
    if (footerSection.value && !Array.isArray(footerSection.value.data?.highlights)) {
      footerSection.value.data = { ...(footerSection.value.data || {}), highlights: [] };
    }
  } catch (err) {
    notificationStore.error(err.response?.data?.message || t('common.errorTitle'), t('common.errorTitle'));
  } finally {
    loading.value = false;
  }
};

const addTopBarItem = () => {
  if (!topBarSection.value) return;
  if (!Array.isArray(topBarSection.value.data.items)) {
    topBarSection.value.data.items = [];
  }
  topBarSection.value.data.items.push({ icon: 'sparkle', text: '' });
};

const removeTopBarItem = (idx) => {
  if (!topBarSection.value?.data?.items) return;
  topBarSection.value.data.items.splice(idx, 1);
};

const addFooterHighlight = () => {
  if (!footerSection.value) return;
  if (!Array.isArray(footerSection.value.data.highlights)) {
    footerSection.value.data.highlights = [];
  }
  footerSection.value.data.highlights.push('');
};

const removeFooterHighlight = (idx) => {
  if (!footerSection.value?.data?.highlights) return;
  footerSection.value.data.highlights.splice(idx, 1);
};

const saveSections = async () => {
  saving.value = true;
  try {
    const res = await api.put('/store/settings/sections', { sections: allSections.value });
    allSections.value = Array.isArray(res.data?.data) ? res.data.data : allSections.value;
    notificationStore.success(res.data?.message || t('common.successSave'), t('common.successTitle'));
  } catch (err) {
    notificationStore.error(err.response?.data?.message || t('common.errorTitle'), t('common.errorTitle'));
  } finally {
    saving.value = false;
  }
};

onMounted(loadSections);
</script>
