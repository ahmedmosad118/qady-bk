<template>
  <header class="sticky top-0 z-40 flex w-full border-b border-[var(--border)] bg-[var(--card)] transition-colors">
    <div class="flex grow items-center justify-between px-3 py-1.5 sm:px-4 md:px-6">
      <!-- Mobile sidebar toggle -->
      <div class="flex items-center gap-3">
        <button
          type="button"
          class="rounded-lg p-1.5 text-[var(--muted)] transition-colors hover:bg-[var(--bg)] hover:text-[var(--text)] lg:hidden"
          :aria-label="$t('common.dashboard')"
          :title="$t('common.dashboard')"
          @click="$emit('toggle-sidebar')"
        >
          <Menu class="h-5 w-5" aria-hidden="true" />
        </button>
      </div>

      <!-- Actions: notifications, language, theme, profile -->
      <div class="ms-auto flex items-center gap-2 sm:gap-3">
        <!-- Pending Store Orders Notifications -->
        <div v-if="canViewStoreNotifications" ref="notifMenuRef" class="relative">
          <button
            type="button"
            class="relative flex h-8 w-8 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--card)] text-[var(--text)] transition-colors hover:border-[var(--crimson)]/35 cursor-pointer"
            :aria-label="$t('header.notifications')"
            :title="$t('header.notifications')"
            aria-haspopup="menu"
            :aria-expanded="notifOpen"
            @click="toggleNotifications"
          >
            <Bell class="h-4 w-4" :class="notifStore.pendingCount > 0 ? 'text-[var(--crimson)]' : ''" aria-hidden="true" />
            <span
              v-if="notifStore.pendingCount > 0"
              class="absolute -top-1.5 -end-1.5 inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-[var(--crimson)] px-1 text-[10px] font-extrabold leading-none text-white shadow-sm ring-2 ring-[var(--card)]"
            >
              {{ notifStore.pendingCount > 99 ? '99+' : notifStore.pendingCount }}
            </span>
          </button>

          <div
            v-if="notifOpen"
            class="absolute end-0 z-50 mt-1.5 w-80 overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)] shadow-xl sm:w-96"
            role="menu"
          >
            <div class="flex items-center justify-between border-b border-[var(--border)] px-4 py-3">
              <div class="flex items-center gap-2">
                <span class="text-sm font-extrabold text-[var(--text)]">{{ $t('header.pendingOrdersTitle') }}</span>
                <span
                  v-if="notifStore.pendingCount > 0"
                  class="rounded-full bg-[var(--crimson-soft)] px-2 py-0.5 text-[11px] font-extrabold text-[var(--crimson)]"
                >
                  {{ notifStore.pendingCount }}
                </span>
              </div>
              <button
                type="button"
                class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-[var(--muted)] transition-colors hover:bg-[var(--bg)] hover:text-[var(--text)] cursor-pointer"
                :title="$t('common.refresh')"
                @click.stop="notifStore.fetchPendingOrders()"
              >
                <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': notifStore.loading }" aria-hidden="true" />
              </button>
            </div>

            <div class="custom-scrollbar max-h-80 overflow-y-auto divide-y divide-[var(--border)]">
              <div
                v-if="notifStore.pendingOrders.length === 0"
                class="flex flex-col items-center justify-center gap-1.5 px-4 py-8 text-center"
              >
                <CheckCircle2 class="h-7 w-7 text-emerald-500/80" aria-hidden="true" />
                <p class="text-xs font-bold text-[var(--text)]">{{ $t('header.noPendingOrders') }}</p>
                <p class="text-[11px] text-[var(--muted)]">{{ $t('header.noPendingOrdersDesc') }}</p>
              </div>

              <button
                v-for="order in notifStore.pendingOrders"
                :key="order.id"
                type="button"
                class="flex w-full items-start justify-between gap-3 px-4 py-3 text-start transition-colors hover:bg-[var(--bg)]/70 cursor-pointer"
                role="menuitem"
                @click="goToPendingOrders"
              >
                <div class="min-w-0 flex-1">
                  <div class="flex items-center gap-2">
                    <span class="text-xs font-extrabold text-[var(--text)]">{{ order.order_number }}</span>
                    <span class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold text-amber-600 dark:text-amber-400">
                      {{ $t('header.needsAction') }}
                    </span>
                  </div>
                  <p class="mt-0.5 truncate text-xs font-medium text-[var(--muted)]">{{ order.customer_name }}</p>
                  <p class="mt-0.5 text-[11px] text-[var(--muted)]">{{ formatDate(order.created_at) }}</p>
                </div>
                <span class="shrink-0 text-xs font-extrabold text-[var(--crimson)]">
                  {{ formatMoney(order.total) }}
                </span>
              </button>
            </div>

            <div class="border-t border-[var(--border)] bg-[var(--bg)]/60 p-2">
              <button
                type="button"
                class="flex w-full items-center justify-center gap-1.5 rounded-xl py-2 text-xs font-bold text-[var(--crimson)] transition-colors hover:bg-[var(--crimson-soft)] cursor-pointer"
                @click="goToPendingOrders"
              >
                <ShoppingBag class="h-3.5 w-3.5" aria-hidden="true" />
                <span>{{ $t('header.viewAllPendingOrders') }}</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Language switcher -->
        <div ref="langMenuRef" class="relative">
          <button
            type="button"
            class="flex h-8 items-center gap-1.5 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 text-sm font-semibold text-[var(--text)] transition-colors hover:border-[var(--crimson)]/35"
            :aria-label="$t('header.language')"
            :title="$t('header.language')"
            aria-haspopup="menu"
            :aria-expanded="langOpen"
            @click="langOpen = !langOpen"
          >
            <Globe class="h-4 w-4 text-[var(--crimson)]" aria-hidden="true" />
            <span class="hidden sm:inline">{{ currentLocaleLabel }}</span>
            <span class="sm:hidden">{{ locale.toUpperCase() }}</span>
          </button>

          <div
            v-if="langOpen"
            class="absolute end-0 z-50 mt-1.5 w-36 rounded-xl border border-[var(--border)] bg-[var(--card)] p-1.5 shadow-xl"
            role="menu"
          >
            <button
              type="button"
              class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-semibold text-[var(--text)] transition-colors hover:bg-[var(--bg)]"
              :class="{ 'bg-[var(--crimson-soft)] text-[var(--crimson)]': locale === 'ar' }"
              role="menuitem"
              @click="switchLocale('ar')"
            >
              <span>{{ $t('header.arabic') }}</span>
              <Check v-if="locale === 'ar'" class="h-4 w-4 text-[var(--crimson)]" aria-hidden="true" />
            </button>
            <button
              type="button"
              class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-semibold text-[var(--text)] transition-colors hover:bg-[var(--bg)]"
              :class="{ 'bg-[var(--crimson-soft)] text-[var(--crimson)]': locale === 'en' }"
              role="menuitem"
              @click="switchLocale('en')"
            >
              <span>{{ $t('header.english') }}</span>
              <Check v-if="locale === 'en'" class="h-4 w-4 text-[var(--crimson)]" aria-hidden="true" />
            </button>
          </div>
        </div>

        <!-- Dark mode toggle -->
        <button
          type="button"
          class="flex h-8 w-8 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--card)] text-[var(--text)] transition-colors hover:border-[var(--crimson)]/35"
          :aria-label="themeStore.isDark ? $t('header.lightMode') : $t('header.darkMode')"
          :title="themeStore.isDark ? $t('header.lightMode') : $t('header.darkMode')"
          @click="themeStore.toggleTheme"
        >
          <Sun v-if="themeStore.isDark" class="h-4 w-4 text-[var(--gold)]" aria-hidden="true" />
          <Moon v-else class="h-4 w-4" aria-hidden="true" />
        </button>

        <!-- User dropdown -->
        <DropdownUser />
      </div>
    </div>
  </header>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { Menu, Globe, Sun, Moon, Check, Bell, RefreshCw, CheckCircle2, ShoppingBag } from 'lucide-vue-next';
import { useThemeStore } from '../../stores/theme';
import { useAuthStore } from '../../stores/auth';
import { useStoreNotificationsStore } from '../../stores/storeNotifications';
import { formatMoney } from '../../utils/format';
import { formatDate } from '../../utils/date';
import { setLanguage } from '../../i18n';
import DropdownUser from './DropdownUser.vue';

defineEmits(['toggle-sidebar']);

const router = useRouter();
const themeStore = useThemeStore();
const authStore = useAuthStore();
const notifStore = useStoreNotificationsStore();
const { locale, t } = useI18n();

const canViewStoreNotifications = computed(() =>
  authStore.hasPermission(['governorates.view', 'coupons.view'])
);

const langOpen = ref(false);
const langMenuRef = ref(null);
const notifOpen = ref(false);
const notifMenuRef = ref(null);

const currentLocaleLabel = computed(() => {
  return locale.value === 'ar' ? t('header.arabic') : t('header.english');
});

const switchLocale = (target) => {
  setLanguage(target);
  langOpen.value = false;
};

const toggleNotifications = () => {
  notifOpen.value = !notifOpen.value;
  if (notifOpen.value) {
    langOpen.value = false;
    notifStore.fetchPendingOrders();
  }
};

const goToPendingOrders = () => {
  notifOpen.value = false;
  router.push({ name: 'store.management', query: { tab: 'orders', status: 'pending' } });
};

const handleClickOutside = (e) => {
  if (langMenuRef.value && !langMenuRef.value.contains(e.target)) {
    langOpen.value = false;
  }
  if (notifMenuRef.value && !notifMenuRef.value.contains(e.target)) {
    notifOpen.value = false;
  }
};

onMounted(() => {
  document.addEventListener('click', handleClickOutside);
  themeStore.initTheme();
  if (canViewStoreNotifications.value) {
    notifStore.startPolling(30000);
  }
});

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside);
  notifStore.stopPolling();
});
</script>
