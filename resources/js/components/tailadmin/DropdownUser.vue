<template>
  <div class="relative" ref="dropdownRef">
    <button
      type="button"
      @click="isOpen = !isOpen"
      class="group flex items-center gap-2 rounded-xl p-1 transition-colors hover:bg-[var(--bg)] cursor-pointer"
      :title="authStore.user?.name || $t('header.user')"
    >
      <div class="relative">
        <img
          :src="currentAvatarUrl"
          @error="handleAvatarError"
          alt=""
          class="h-8 w-8 rounded-full object-cover ring-2 ring-[var(--crimson)]/20 transition-all group-hover:ring-[var(--crimson)]/50"
        />
        <span class="absolute -bottom-0.5 -end-0.5 h-2.5 w-2.5 rounded-full bg-[var(--success)] ring-2 ring-[var(--card)]"></span>
      </div>
      <ChevronDown
        class="h-3.5 w-3.5 text-[var(--muted)] transition-transform duration-200 group-hover:text-[var(--text)]"
        :class="{ 'rotate-180': isOpen }"
      />
    </button>

    <!-- Dropdown Menu -->
    <div
      v-if="isOpen"
      class="absolute end-0 z-50 mt-2.5 w-72 overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)] p-2 shadow-xl shadow-black/5 dark:shadow-black/30 animate-in fade-in zoom-in-95 duration-150"
    >
      <!-- User Summary Header -->
      <div class="mb-2 flex items-center gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)]/60 p-3 text-start">
        <img
          :src="currentAvatarUrl"
          @error="handleAvatarError"
          alt=""
          class="h-11 w-11 shrink-0 rounded-xl object-cover ring-2 ring-[var(--crimson)]/20"
        />
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-extrabold text-[var(--text)]">
            {{ authStore.user?.name }}
          </p>
          <p class="truncate font-mono text-xs text-[var(--muted)]" dir="ltr">
            {{ authStore.user?.email }}
          </p>
          <div v-if="authStore.roles.length" class="mt-1.5 flex flex-wrap gap-1">
            <span
              v-for="role in authStore.roles"
              :key="role"
              class="rounded-full bg-[var(--crimson-soft)] px-2 py-0.5 text-[11px] font-bold text-[var(--crimson)]"
            >
              {{ role }}
            </span>
          </div>
        </div>
      </div>

      <!-- Navigation Links -->
      <div class="space-y-1">
        <router-link
          to="/profile"
          @click="isOpen = false"
          active-class="bg-[var(--crimson-soft)]/70 text-[var(--crimson)]"
          class="group flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-start text-sm font-semibold text-[var(--text)] transition-colors hover:bg-[var(--bg)]"
        >
          <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[var(--crimson-soft)] text-[var(--crimson)]">
            <User class="h-4 w-4" aria-hidden="true" />
          </span>
          <span>{{ $t('header.profile') }}</span>
        </router-link>

        <router-link
          to="/settings"
          @click="isOpen = false"
          active-class="bg-[var(--crimson-soft)]/70 text-[var(--crimson)]"
          class="group flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-start text-sm font-semibold text-[var(--text)] transition-colors hover:bg-[var(--bg)]"
        >
          <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[var(--bg)] text-[var(--muted)] transition-colors group-hover:text-[var(--text)]">
            <Settings class="h-4 w-4" aria-hidden="true" />
          </span>
          <span>{{ $t('header.settings') }}</span>
        </router-link>
      </div>

      <div class="my-2 border-t border-[var(--border)]"></div>

      <!-- Logout -->
      <button
        type="button"
        @click="handleLogout"
        class="flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-start text-sm font-bold text-[var(--crimson)] transition-colors hover:bg-[var(--crimson-soft)]/60 cursor-pointer"
      >
        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[var(--crimson-soft)] text-[var(--crimson)]">
          <LogOut class="h-4 w-4" aria-hidden="true" />
        </span>
        <span>{{ $t('header.logout') }}</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import { ChevronDown, User, Settings, LogOut } from 'lucide-vue-next';
import { useAuthStore } from '../../stores/auth';

const authStore = useAuthStore();
const router = useRouter();
const isOpen = ref(false);
const dropdownRef = ref(null);

const generateSvgFallback = (name) => {
  const initial = Array.from((name || 'U').trim())[0] || 'U';
  return `data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" width="128" height="128"><rect width="128" height="128" rx="64" fill="%23F7E6E9"/><text x="50%" y="54%" font-family="Almarai, sans-serif" font-weight="900" font-size="54" fill="%23A3162B" dominant-baseline="middle" text-anchor="middle">${encodeURIComponent(initial)}</text></svg>`;
};

const currentAvatarUrl = computed(() => {
  if (authStore.user?.avatar_url && !authStore.user.avatar_url.includes('ui-avatars.com')) {
    return authStore.user.avatar_url;
  }
  return generateSvgFallback(authStore.user?.name);
});

const handleAvatarError = (e) => {
  e.target.src = generateSvgFallback(authStore.user?.name);
};

const handleLogout = async () => {
  isOpen.value = false;
  await authStore.logout();
  router.push('/login');
};

const handleClickOutside = (e) => {
  if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
    isOpen.value = false;
  }
};

onMounted(() => document.addEventListener('click', handleClickOutside));
onUnmounted(() => document.removeEventListener('click', handleClickOutside));
</script>
