<template>
  <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
    <!-- Toolbar -->
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] p-4">
      <div class="flex flex-wrap items-center gap-2.5">
        <div class="relative w-full sm:w-72">
          <input
            v-model="filters.search"
            type="text"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] placeholder:text-[var(--muted)] focus:border-[var(--crimson)] focus:outline-none"
            :placeholder="$t('storeManagement.contactMessages.searchPlaceholder')"
            @input="debouncedLoad"
          />
        </div>

        <select
          v-model="filters.status"
          class="h-10 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs font-bold text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          @change="loadMessages(1)"
        >
          <option value="">{{ $t('storeManagement.allStatuses') }}</option>
          <option v-for="statusKey in statusKeys" :key="statusKey" :value="statusKey">
            {{ $t(`storeManagement.contactMessages.statuses.${statusKey}`) }}
          </option>
        </select>

        <span
          v-if="meta.new_count > 0"
          class="inline-flex items-center rounded-full bg-[var(--crimson)]/10 px-3 py-1 text-xs font-extrabold text-[var(--crimson)]"
        >
          {{ $t('storeManagement.contactMessages.newCountBadge', { count: meta.new_count }) }}
        </span>
      </div>

      <button
        type="button"
        class="inline-flex h-10 items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-xs font-bold text-[var(--text)] hover:bg-[var(--card)] cursor-pointer"
        @click="loadMessages(meta.current_page)"
      >
        <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
        <span>{{ $t('common.refresh') }}</span>
      </button>
    </div>

    <!-- Table -->
    <div class="overflow-x-auto">
      <table class="w-full text-start text-sm">
        <thead class="border-b border-[var(--border)] bg-[var(--bg)] text-xs font-bold text-[var(--muted)]">
          <tr>
            <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.contactMessages.senderColumn') }}</th>
            <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.contactMessages.subjectColumn') }}</th>
            <th class="px-5 py-3.5 text-center">{{ $t('common.status') }}</th>
            <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.dateColumn') }}</th>
            <th class="px-5 py-3.5 text-end">{{ $t('common.actions') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[var(--border)]">
          <tr v-if="loading">
            <td colspan="5" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.loading') }}</td>
          </tr>
          <tr v-else-if="messages.length === 0">
            <td colspan="5" class="py-12 text-center text-sm text-[var(--muted)]">
              {{ $t('storeManagement.contactMessages.empty') }}
            </td>
          </tr>
          <tr
            v-for="msg in messages"
            v-else
            :key="msg.id"
            class="transition-colors hover:bg-[var(--bg)]/60"
            :class="msg.status === 'new' ? 'bg-[var(--crimson)]/[0.03]' : ''"
          >
            <td class="px-5 py-3.5">
              <div class="font-bold text-[var(--text)]">{{ msg.name }}</div>
              <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-[var(--muted)]">
                <span v-if="msg.phone" dir="ltr" class="font-mono">{{ msg.phone }}</span>
                <span v-if="msg.email" dir="ltr">{{ msg.email }}</span>
              </div>
            </td>
            <td class="max-w-md px-5 py-3.5">
              <div class="truncate font-bold text-[var(--text)]">
                {{ msg.subject || $t('storeManagement.contactMessages.noSubject') }}
              </div>
              <p class="mt-0.5 line-clamp-1 text-xs text-[var(--muted)]">
                {{ msg.message }}
              </p>
            </td>
            <td class="px-5 py-3.5 text-center whitespace-nowrap">
              <span
                class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold"
                :class="statusClasses[msg.status] || 'bg-slate-500/10 text-slate-600'"
              >
                {{ $t(`storeManagement.contactMessages.statuses.${msg.status || 'new'}`) }}
              </span>
            </td>
            <td class="px-5 py-3.5 text-xs text-[var(--muted)] whitespace-nowrap">
              {{ formatDate(msg.created_at) }}
            </td>
            <td class="px-5 py-3.5 text-end whitespace-nowrap">
              <div class="inline-flex items-center gap-1.5">
                <button
                  type="button"
                  class="inline-flex items-center gap-1.5 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-3 py-1.5 text-xs font-bold text-[var(--text)] transition-colors hover:border-[var(--crimson)] hover:text-[var(--crimson)] cursor-pointer"
                  @click="openMessageDrawer(msg)"
                >
                  <Eye class="h-3.5 w-3.5" aria-hidden="true" />
                  <span>{{ $t('storeManagement.viewDetails') }}</span>
                </button>
                <button
                  type="button"
                  class="rounded-lg p-1.5 text-[var(--muted)] hover:bg-red-500/10 hover:text-red-600 cursor-pointer"
                  :title="$t('common.delete')"
                  @click="deleteMessage(msg)"
                >
                  <Trash2 class="h-4 w-4" aria-hidden="true" />
                </button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <div v-if="meta.last_page > 1" class="flex items-center justify-between border-t border-[var(--border)] px-5 py-3 text-xs text-[var(--muted)]">
      <span>{{ $t('common.paginationSummary', { current: meta.current_page, last: meta.last_page, total: meta.total }) }}</span>
      <div class="flex items-center gap-2">
        <button
          type="button"
          class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold text-[var(--text)] disabled:opacity-40 cursor-pointer"
          :disabled="meta.current_page <= 1"
          @click="loadMessages(meta.current_page - 1)"
        >
          {{ $t('common.previous') }}
        </button>
        <button
          type="button"
          class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold text-[var(--text)] disabled:opacity-40 cursor-pointer"
          :disabled="meta.current_page >= meta.last_page"
          @click="loadMessages(meta.current_page + 1)"
        >
          {{ $t('common.next') }}
        </button>
      </div>
    </div>

    <!-- Message Details Drawer -->
    <AppDrawer
      :open="drawer.open"
      :title="$t('storeManagement.contactMessages.drawerTitle')"
      side="end"
      width-class="max-w-xl"
      @close="drawer.open = false"
    >
      <div v-if="drawer.message" class="space-y-5 text-sm">
        <div class="grid gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-4 sm:grid-cols-2">
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.contactMessages.senderColumn') }}</span>
            <strong class="text-[var(--text)]">{{ drawer.message.name }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.dateColumn') }}</span>
            <strong class="text-[var(--text)]">{{ formatDate(drawer.message.created_at) }}</strong>
          </div>
          <div v-if="drawer.message.phone">
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.phoneLabel') }}</span>
            <a :href="`tel:${drawer.message.phone}`" dir="ltr" class="font-mono font-bold text-[var(--crimson)] hover:underline">
              {{ drawer.message.phone }}
            </a>
          </div>
          <div v-if="drawer.message.email">
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.pages.contactEmail') }}</span>
            <a :href="`mailto:${drawer.message.email}`" dir="ltr" class="break-all font-bold text-[var(--crimson)] hover:underline">
              {{ drawer.message.email }}
            </a>
          </div>
        </div>

        <div class="space-y-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-4">
          <div class="text-xs font-bold text-[var(--muted)]">
            {{ drawer.message.subject || $t('storeManagement.contactMessages.noSubject') }}
          </div>
          <p class="whitespace-pre-line text-sm leading-7 text-[var(--text)]">
            {{ drawer.message.message }}
          </p>
        </div>

        <form class="space-y-4 border-t border-[var(--border)] pt-4" @submit.prevent="saveMessageStatus">
          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">
              {{ $t('common.status') }}
            </label>
            <select
              v-model="statusForm.status"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            >
              <option v-for="statusKey in statusKeys" :key="statusKey" :value="statusKey">
                {{ $t(`storeManagement.contactMessages.statuses.${statusKey}`) }}
              </option>
            </select>
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-bold text-[var(--text)]">
              {{ $t('storeManagement.contactMessages.adminNotesLabel') }}
            </label>
            <textarea
              v-model="statusForm.admin_notes"
              rows="3"
              maxlength="2000"
              class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
              :placeholder="$t('storeManagement.contactMessages.adminNotesPlaceholder')"
            />
          </div>

          <div class="flex justify-end gap-2">
            <button
              type="button"
              class="h-10 rounded-xl border border-[var(--border)] px-4 text-xs font-bold text-[var(--text)] cursor-pointer"
              @click="drawer.open = false"
            >
              {{ $t('common.cancel') }}
            </button>
            <button
              type="submit"
              :disabled="saving"
              class="h-10 rounded-xl bg-[var(--crimson)] px-5 text-xs font-bold text-white hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
            >
              {{ saving ? $t('common.saving') : $t('common.save') }}
            </button>
          </div>
        </form>
      </div>
    </AppDrawer>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Eye, RefreshCw, Trash2 } from 'lucide-vue-next';
import api from '../../services/api';
import alert from '../../services/alert';
import { formatDate } from '../../utils/date';
import AppDrawer from '../ui/AppDrawer.vue';

const { t } = useI18n();

const statusKeys = ['new', 'read', 'replied', 'archived'];
const statusClasses = {
  new: 'bg-[var(--crimson)]/10 text-[var(--crimson)]',
  read: 'bg-sky-500/10 text-sky-700',
  replied: 'bg-emerald-500/10 text-emerald-700',
  archived: 'bg-slate-500/10 text-slate-500',
};

const messages = ref([]);
const loading = ref(false);
const saving = ref(false);
const filters = reactive({ search: '', status: '' });
const meta = reactive({ current_page: 1, last_page: 1, total: 0, new_count: 0 });
const drawer = reactive({ open: false, message: null });
const statusForm = reactive({ status: 'read', admin_notes: '' });

let searchTimer = null;
const debouncedLoad = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => loadMessages(1), 300);
};

const loadMessages = async (page = 1) => {
  loading.value = true;
  try {
    const { data } = await api.get('/store/contact-messages', {
      params: {
        page,
        per_page: 15,
        search: filters.search || undefined,
        status: filters.status || undefined,
      },
    });
    messages.value = data.data || [];
    Object.assign(meta, data.meta || { current_page: 1, last_page: 1, total: 0, new_count: 0 });
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    loading.value = false;
  }
};

const openMessageDrawer = async (msg) => {
  drawer.message = msg;
  statusForm.status = msg.status === 'new' ? 'read' : msg.status;
  statusForm.admin_notes = msg.admin_notes || '';
  drawer.open = true;

  if (msg.status === 'new') {
    try {
      const { data } = await api.patch(`/store/contact-messages/${msg.id}`, {
        status: 'read',
        admin_notes: msg.admin_notes || null,
      });
      if (data?.data) {
        drawer.message = data.data;
        const idx = messages.value.findIndex((item) => item.id === msg.id);
        if (idx !== -1) messages.value[idx] = data.data;
        meta.new_count = Math.max(0, meta.new_count - 1);
      }
    } catch {
      // Keep open even if auto-read fails
    }
  }
};

const saveMessageStatus = async () => {
  if (!drawer.message) return;
  saving.value = true;
  try {
    const { data } = await api.patch(`/store/contact-messages/${drawer.message.id}`, {
      status: statusForm.status,
      admin_notes: statusForm.admin_notes || null,
    });
    if (data?.data) {
      drawer.message = data.data;
    }
    alert.success({ title: t('common.successSave') });
    drawer.open = false;
    await loadMessages(meta.current_page);
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    saving.value = false;
  }
};

const deleteMessage = async (msg) => {
  const confirmed = await alert.confirmDelete();
  if (!confirmed) return;
  try {
    await api.delete(`/store/contact-messages/${msg.id}`);
    alert.success({ title: t('common.successDelete') });
    await loadMessages(meta.current_page);
  } catch {
    alert.error({ title: t('common.errorTitle') });
  }
};

onMounted(() => {
  loadMessages(1);
});
</script>
