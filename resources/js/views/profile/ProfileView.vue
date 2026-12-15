<template>
  <div class="space-y-5">
    <PageHeader :title="$t('profile.pageTitle')" :subtitle="authStore.user?.email" />

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
      <!-- Start Column: Avatar Identity & Preferences -->
      <div class="space-y-5 lg:col-span-4">
        <!-- Avatar & Identity Card -->
        <section class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-6">
          <div class="flex flex-col items-center text-center">
            <button
              type="button"
              class="group relative h-28 w-28 overflow-hidden rounded-3xl bg-[var(--bg)] ring-4 ring-[var(--crimson)]/20 ring-offset-2 ring-offset-[var(--card)] transition-all hover:ring-[var(--crimson)]/50 focus:outline-none"
              :title="$t('profile.clickToChangeAvatar')"
              :disabled="uploadingAvatar"
              @click="triggerFileInput"
            >
              <img
                :src="currentAvatarUrl"
                :alt="authStore.user?.name || $t('profile.pageTitle')"
                class="h-full w-full object-cover transition-transform duration-200 group-hover:scale-105"
                @error="handleAvatarImgError"
              />
              <span
                v-if="uploadingAvatar"
                class="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-black/60 text-white"
              >
                <span class="h-5 w-5 animate-spin rounded-full border-2 border-white border-t-transparent"></span>
                <span class="text-[11px] font-bold">{{ $t('profile.uploadingShort') }}</span>
              </span>
              <span
                v-else
                class="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-black/50 text-white opacity-0 transition-opacity group-hover:opacity-100"
              >
                <Camera class="h-5 w-5" aria-hidden="true" />
                <span class="text-[11px] font-bold">{{ $t('profile.changePhoto') }}</span>
              </span>
            </button>

            <input
              ref="fileInputRef"
              type="file"
              accept="image/jpeg,image/png,image/webp"
              class="hidden"
              @change="handleFileSelected"
            />

            <h2 class="mt-4 text-base font-extrabold text-[var(--text)]">
              {{ authStore.user?.name }}
            </h2>
            <p class="mt-0.5 font-mono text-xs text-[var(--muted)]" dir="ltr">
              {{ authStore.user?.email }}
            </p>

            <div v-if="authStore.roles.length" class="mt-3 flex flex-wrap justify-center gap-1.5">
              <span
                v-for="role in authStore.roles"
                :key="role"
                class="rounded-full bg-[var(--crimson-soft)] px-2.5 py-0.5 text-xs font-bold text-[var(--crimson)]"
              >
                {{ role }}
              </span>
            </div>

            <button
              type="button"
              :disabled="uploadingAvatar"
              class="mt-4 inline-flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)]/70 px-4 py-2 text-xs font-bold text-[var(--text)] transition-colors hover:border-[var(--crimson)]/40 hover:text-[var(--crimson)] disabled:opacity-60"
              @click="triggerFileInput"
            >
              <Upload class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ uploadingAvatar ? $t('profile.uploadingAvatar') : $t('profile.changePhoto') }}</span>
            </button>

            <p class="mt-2 text-[11px] leading-relaxed text-[var(--muted)]">
              {{ $t('profile.avatarHint') }}
            </p>
          </div>
        </section>

        <!-- Preferences Card -->
        <section class="rounded-2xl border border-[var(--border)] bg-[var(--card)] p-5 space-y-5">
          <div class="flex items-center gap-2.5 border-b border-[var(--border)] pb-3">
            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-[var(--crimson-soft)] text-[var(--crimson)]">
              <Palette class="h-4 w-4" aria-hidden="true" />
            </span>
            <h2 class="text-sm font-extrabold text-[var(--text)]">
              {{ $t('profile.preferences') }}
            </h2>
          </div>

          <!-- Theme -->
          <div class="space-y-2">
            <p class="text-xs font-bold text-[var(--text)]">{{ $t('profile.themePreference') }}</p>
            <div class="grid grid-cols-2 gap-2.5">
              <button
                type="button"
                class="flex items-center gap-2 rounded-xl border px-3 py-2.5 text-start text-xs font-bold transition-all"
                :class="!themeStore.isDark
                  ? 'border-[var(--crimson)] bg-[var(--crimson-soft)]/50 text-[var(--crimson)]'
                  : 'border-[var(--border)] bg-[var(--bg)]/50 text-[var(--text)] hover:border-[var(--crimson)]/35'"
                @click="themeStore.setDark(false)"
              >
                <Sun class="h-4 w-4 shrink-0" aria-hidden="true" />
                <span>{{ $t('profile.themeLight') }}</span>
              </button>
              <button
                type="button"
                class="flex items-center gap-2 rounded-xl border px-3 py-2.5 text-start text-xs font-bold transition-all"
                :class="themeStore.isDark
                  ? 'border-[var(--crimson)] bg-[var(--crimson-soft)]/50 text-[var(--crimson)]'
                  : 'border-[var(--border)] bg-[var(--bg)]/50 text-[var(--text)] hover:border-[var(--crimson)]/35'"
                @click="themeStore.setDark(true)"
              >
                <Moon class="h-4 w-4 shrink-0" aria-hidden="true" />
                <span>{{ $t('profile.themeDark') }}</span>
              </button>
            </div>
          </div>

          <!-- Language -->
          <div class="space-y-2">
            <p class="text-xs font-bold text-[var(--text)]">{{ $t('profile.languagePreference') }}</p>
            <div class="grid grid-cols-2 gap-2.5">
              <button
                type="button"
                class="flex items-center justify-between rounded-xl border px-3 py-2.5 text-xs font-bold transition-all"
                :class="$i18n.locale === 'ar'
                  ? 'border-[var(--crimson)] bg-[var(--crimson-soft)]/50 text-[var(--crimson)]'
                  : 'border-[var(--border)] bg-[var(--bg)]/50 text-[var(--text)] hover:border-[var(--crimson)]/35'"
                @click="changeLocale('ar')"
              >
                <span>{{ $t('profile.arabicLabel') }}</span>
                <Check v-if="$i18n.locale === 'ar'" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
              </button>
              <button
                type="button"
                class="flex items-center justify-between rounded-xl border px-3 py-2.5 text-xs font-bold transition-all"
                :class="$i18n.locale === 'en'
                  ? 'border-[var(--crimson)] bg-[var(--crimson-soft)]/50 text-[var(--crimson)]'
                  : 'border-[var(--border)] bg-[var(--bg)]/50 text-[var(--text)] hover:border-[var(--crimson)]/35'"
                @click="changeLocale('en')"
              >
                <span>{{ $t('profile.englishLabel') }}</span>
                <Check v-if="$i18n.locale === 'en'" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
              </button>
            </div>
          </div>
        </section>
      </div>

      <!-- End Column: Personal Info & Security Forms -->
      <div class="space-y-5 lg:col-span-8">
        <!-- Personal Information Form -->
        <form
          class="rounded-2xl border border-[var(--border)] bg-[var(--card)] overflow-hidden"
          @submit.prevent="handleSaveProfile"
        >
          <div class="flex items-center gap-2.5 border-b border-[var(--border)] px-6 py-4">
            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-[var(--crimson-soft)] text-[var(--crimson)]">
              <User class="h-4 w-4" aria-hidden="true" />
            </span>
            <h2 class="text-base font-extrabold text-[var(--text)]">
              {{ $t('profile.personalInfo') }}
            </h2>
          </div>

          <div class="p-6 space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div class="sm:col-span-2">
                <label class="mb-1.5 block text-xs font-bold text-[var(--text)]" for="profile-name">
                  {{ $t('profile.name') }}
                </label>
                <input
                  id="profile-name"
                  v-model="profileForm.name"
                  type="text"
                  required
                  class="w-full rounded-xl border bg-[var(--bg)]/50 px-3.5 py-2.5 text-sm text-[var(--text)] transition-colors focus:border-[var(--crimson)] focus:outline-none"
                  :class="profileErrors.name ? 'border-[var(--crimson)]' : 'border-[var(--border)]'"
                />
                <p v-if="profileErrors.name" class="mt-1 text-xs font-semibold text-[var(--crimson)]">
                  {{ profileErrors.name[0] }}
                </p>
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--text)]" for="profile-email">
                  {{ $t('profile.email') }}
                </label>
                <input
                  id="profile-email"
                  v-model="profileForm.email"
                  type="email"
                  dir="ltr"
                  disabled
                  class="w-full cursor-not-allowed rounded-xl border border-[var(--border)] bg-[var(--bg)]/80 px-3.5 py-2.5 text-sm text-[var(--muted)] opacity-75 focus:outline-none"
                />
                <p v-if="profileErrors.email" class="mt-1 text-xs font-semibold text-[var(--crimson)]">
                  {{ profileErrors.email[0] }}
                </p>
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--text)]" for="profile-phone">
                  {{ $t('profile.phone') }}
                </label>
                <input
                  id="profile-phone"
                  v-model="profileForm.phone"
                  type="tel"
                  dir="ltr"
                  class="w-full rounded-xl border bg-[var(--bg)]/50 px-3.5 py-2.5 text-sm text-[var(--text)] transition-colors focus:border-[var(--crimson)] focus:outline-none"
                  :class="profileErrors.phone ? 'border-[var(--crimson)]' : 'border-[var(--border)]'"
                />
                <p v-if="profileErrors.phone" class="mt-1 text-xs font-semibold text-[var(--crimson)]">
                  {{ profileErrors.phone[0] }}
                </p>
              </div>
            </div>
          </div>

          <div class="flex justify-end border-t border-[var(--border)] bg-[var(--bg)]/40 px-6 py-3.5">
            <button
              type="submit"
              :disabled="savingProfile"
              class="inline-flex items-center gap-2 rounded-xl bg-[var(--crimson)] px-5 py-2.5 text-xs font-bold text-white transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-60"
            >
              <span
                v-if="savingProfile"
                class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-white border-t-transparent"
              ></span>
              <Save v-else class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ $t('profile.saveProfile') }}</span>
            </button>
          </div>
        </form>

        <!-- Security / Change Password Form -->
        <form
          class="rounded-2xl border border-[var(--border)] bg-[var(--card)] overflow-hidden"
          @submit.prevent="handleChangePassword"
        >
          <div class="flex items-center gap-2.5 border-b border-[var(--border)] px-6 py-4">
            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-[var(--gold-soft)] text-[var(--gold-strong)]">
              <KeyRound class="h-4 w-4" aria-hidden="true" />
            </span>
            <h2 class="text-base font-extrabold text-[var(--text)]">
              {{ $t('profile.security') }}
            </h2>
          </div>

          <div class="p-6 space-y-4">
            <div class="flex items-start gap-2.5 rounded-xl border border-[var(--border)] bg-[var(--bg)]/60 px-3.5 py-2.5 text-xs leading-relaxed text-[var(--muted)]">
              <ShieldAlert class="mt-0.5 h-4 w-4 shrink-0 text-[var(--gold-strong)]" aria-hidden="true" />
              <span>{{ $t('profile.passwordSecurityTip') }}</span>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div class="sm:col-span-2">
                <label class="mb-1.5 block text-xs font-bold text-[var(--text)]" for="current-password">
                  {{ $t('profile.currentPassword') }}
                </label>
                <div class="relative">
                  <input
                    id="current-password"
                    v-model="passwordForm.current_password"
                    :type="showCurrentPass ? 'text' : 'password'"
                    dir="ltr"
                    required
                    class="w-full rounded-xl border bg-[var(--bg)]/50 py-2.5 pe-10 ps-3.5 text-sm text-[var(--text)] transition-colors focus:border-[var(--crimson)] focus:outline-none"
                    :class="passwordErrors.current_password ? 'border-[var(--crimson)]' : 'border-[var(--border)]'"
                  />
                  <button
                    type="button"
                    class="absolute inset-y-0 end-0 flex items-center px-3 text-[var(--muted)] hover:text-[var(--text)]"
                    @click="showCurrentPass = !showCurrentPass"
                  >
                    <EyeOff v-if="showCurrentPass" class="h-4 w-4" aria-hidden="true" />
                    <Eye v-else class="h-4 w-4" aria-hidden="true" />
                  </button>
                </div>
                <p v-if="passwordErrors.current_password" class="mt-1 text-xs font-semibold text-[var(--crimson)]">
                  {{ passwordErrors.current_password[0] }}
                </p>
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--text)]" for="new-password">
                  {{ $t('profile.newPassword') }}
                </label>
                <div class="relative">
                  <input
                    id="new-password"
                    v-model="passwordForm.new_password"
                    :type="showNewPass ? 'text' : 'password'"
                    dir="ltr"
                    minlength="8"
                    required
                    class="w-full rounded-xl border bg-[var(--bg)]/50 py-2.5 pe-10 ps-3.5 text-sm text-[var(--text)] transition-colors focus:border-[var(--crimson)] focus:outline-none"
                    :class="passwordErrors.new_password ? 'border-[var(--crimson)]' : 'border-[var(--border)]'"
                  />
                  <button
                    type="button"
                    class="absolute inset-y-0 end-0 flex items-center px-3 text-[var(--muted)] hover:text-[var(--text)]"
                    @click="showNewPass = !showNewPass"
                  >
                    <EyeOff v-if="showNewPass" class="h-4 w-4" aria-hidden="true" />
                    <Eye v-else class="h-4 w-4" aria-hidden="true" />
                  </button>
                </div>
                <p v-if="passwordErrors.new_password" class="mt-1 text-xs font-semibold text-[var(--crimson)]">
                  {{ passwordErrors.new_password[0] }}
                </p>
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--text)]" for="confirm-password">
                  {{ $t('profile.confirmPassword') }}
                </label>
                <input
                  id="confirm-password"
                  v-model="passwordForm.new_password_confirmation"
                  :type="showNewPass ? 'text' : 'password'"
                  dir="ltr"
                  minlength="8"
                  required
                  class="w-full rounded-xl border bg-[var(--bg)]/50 px-3.5 py-2.5 text-sm text-[var(--text)] transition-colors focus:border-[var(--crimson)] focus:outline-none"
                  :class="passwordErrors.new_password_confirmation ? 'border-[var(--crimson)]' : 'border-[var(--border)]'"
                />
                <p
                  v-if="passwordErrors.new_password_confirmation"
                  class="mt-1 text-xs font-semibold text-[var(--crimson)]"
                >
                  {{ passwordErrors.new_password_confirmation[0] }}
                </p>
              </div>
            </div>
          </div>

          <div class="flex justify-end border-t border-[var(--border)] bg-[var(--bg)]/40 px-6 py-3.5">
            <button
              type="submit"
              :disabled="savingPassword"
              class="inline-flex items-center gap-2 rounded-xl bg-[var(--crimson)] px-5 py-2.5 text-xs font-bold text-white transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-60"
            >
              <span
                v-if="savingPassword"
                class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-white border-t-transparent"
              ></span>
              <KeyRound v-else class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ $t('profile.savePassword') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  Camera,
  Check,
  Eye,
  EyeOff,
  KeyRound,
  Moon,
  Palette,
  Save,
  ShieldAlert,
  Sun,
  Upload,
  User,
} from 'lucide-vue-next';
import PageHeader from '../../components/ui/PageHeader.vue';
import { useAuthStore } from '../../stores/auth';
import { useThemeStore } from '../../stores/theme';
import { useNotificationStore } from '../../stores/notification';
import { setLanguage } from '../../i18n';

const authStore = useAuthStore();
const themeStore = useThemeStore();
const notificationStore = useNotificationStore();
const { t } = useI18n();

const fileInputRef = ref(null);
const localPreviewUrl = ref(null);
const uploadingAvatar = ref(false);

const profileForm = ref({
  name: '',
  email: '',
  phone: '',
});
const profileErrors = ref({});
const savingProfile = ref(false);

const passwordForm = ref({
  current_password: '',
  new_password: '',
  new_password_confirmation: '',
});
const passwordErrors = ref({});
const savingPassword = ref(false);
const showCurrentPass = ref(false);
const showNewPass = ref(false);

const generateSvgFallback = (name) => {
  const initial = Array.from((name || 'U').trim())[0] || 'U';
  return `data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" width="128" height="128"><rect width="128" height="128" rx="36" fill="%23F7E6E9"/><text x="50%" y="54%" font-family="Almarai, sans-serif" font-weight="900" font-size="54" fill="%23A3162B" dominant-baseline="middle" text-anchor="middle">${encodeURIComponent(initial)}</text></svg>`;
};

const currentAvatarUrl = computed(() => {
  if (localPreviewUrl.value) {
    return localPreviewUrl.value;
  }
  if (authStore.user?.avatar_url && !authStore.user.avatar_url.includes('ui-avatars.com')) {
    return authStore.user.avatar_url;
  }
  return generateSvgFallback(authStore.user?.name);
});

const revokeLocalPreview = () => {
  if (localPreviewUrl.value && localPreviewUrl.value.startsWith('blob:')) {
    URL.revokeObjectURL(localPreviewUrl.value);
  }
};

const handleAvatarImgError = (e) => {
  if (!localPreviewUrl.value) {
    e.target.src = generateSvgFallback(authStore.user?.name);
  }
};

const triggerFileInput = () => {
  fileInputRef.value?.click();
};

const handleFileSelected = async (e) => {
  const file = e.target.files?.[0];
  if (!file) return;

  if (file.size > 4 * 1024 * 1024) {
    notificationStore.error(t('profile.avatarTooLarge'));
    if (fileInputRef.value) fileInputRef.value.value = '';
    return;
  }

  revokeLocalPreview();
  const objectUrl = URL.createObjectURL(file);
  localPreviewUrl.value = objectUrl;

  uploadingAvatar.value = true;
  const res = await authStore.uploadAvatar(file);
  uploadingAvatar.value = false;

  if (res.success) {
    revokeLocalPreview();
    localPreviewUrl.value = res.avatar_url || authStore.user?.avatar_url || null;
    notificationStore.success(res.message || t('profile.avatarSuccess'));
  } else {
    revokeLocalPreview();
    localPreviewUrl.value = null;
    notificationStore.error(res.message || t('profile.avatarUploadFailed'));
  }

  if (fileInputRef.value) {
    fileInputRef.value.value = '';
  }
};

const populateProfileData = () => {
  if (authStore.user) {
    profileForm.value = {
      name: authStore.user.name || '',
      email: authStore.user.email || '',
      phone: authStore.user.phone || '',
    };
  }
};

const handleSaveProfile = async () => {
  savingProfile.value = true;
  profileErrors.value = {};

  const res = await authStore.updateProfile({
    name: profileForm.value.name,
    email: authStore.user?.email || profileForm.value.email,
    phone: profileForm.value.phone,
  });
  savingProfile.value = false;

  if (res.success) {
    notificationStore.success(res.message || t('profile.profileUpdated'));
  } else {
    if (res.errors) {
      profileErrors.value = res.errors;
    }
    notificationStore.error(res.message);
  }
};

const handleChangePassword = async () => {
  savingPassword.value = true;
  passwordErrors.value = {};

  const res = await authStore.changePassword(passwordForm.value);
  savingPassword.value = false;

  if (res.success) {
    notificationStore.success(res.message || t('profile.passwordUpdated'));
    passwordForm.value = {
      current_password: '',
      new_password: '',
      new_password_confirmation: '',
    };
  } else {
    if (res.errors) {
      passwordErrors.value = res.errors;
    }
    notificationStore.error(res.message);
  }
};

const changeLocale = (locale) => {
  setLanguage(locale);
};

onMounted(() => {
  populateProfileData();
});

onBeforeUnmount(() => {
  revokeLocalPreview();
});
</script>
