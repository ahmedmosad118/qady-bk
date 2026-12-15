<template>
  <div class="mb-3.5 text-start">
    <label v-if="label" :for="inputId" class="mb-1.5 block text-sm font-bold text-gray-700 dark:text-gray-300">
      {{ label }}
    </label>

    <div class="flex items-center gap-4">
      <!-- Preview -->
      <div
        class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-xl border bg-[var(--bg)]"
        :class="displayError ? 'border-rose-500' : 'border-[var(--border)]'"
      >
        <img v-if="hasFile && !isPdf" :src="previewSrc" :alt="label" class="h-full w-full object-cover" />
        <span v-else-if="hasFile && isPdf" class="flex flex-col items-center gap-1 text-[var(--crimson)]">
          <FileText class="h-7 w-7" aria-hidden="true" />
          <span class="rounded bg-[var(--crimson-soft)] px-1.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wide">
            PDF
          </span>
        </span>
        <span v-else class="flex flex-col items-center gap-1 text-[var(--muted)]">
          <FileUp class="h-6 w-6" aria-hidden="true" />
          <span class="text-[11px] font-medium">{{ $t('fileUpload.empty') }}</span>
        </span>
      </div>

      <!-- Actions -->
      <div class="min-w-0 space-y-2">
        <div class="flex flex-wrap items-center gap-2">
          <button
            type="button"
            class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[var(--border)] bg-[var(--card)] px-3 text-sm font-bold text-[var(--text)] transition-colors hover:bg-[var(--bg)]"
            @click="fileInputRef?.click()"
          >
            <Upload class="h-4 w-4" aria-hidden="true" />
            {{ hasFile ? $t('fileUpload.change') : $t('fileUpload.choose') }}
          </button>
          <a
            v-if="previewSrc && isPdf"
            :href="previewSrc"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[var(--border)] bg-[var(--card)] px-3 text-sm font-bold text-[var(--text)] transition-colors hover:bg-[var(--bg)]"
          >
            <ExternalLink class="h-4 w-4" aria-hidden="true" />
            {{ $t('fileUpload.viewFile') }}
          </a>
          <button
            v-if="hasFile"
            type="button"
            class="inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-bold text-[var(--muted)] transition-colors hover:bg-[var(--crimson-soft)] hover:text-[var(--crimson)]"
            @click="removeFile"
          >
            <Trash2 class="h-4 w-4" aria-hidden="true" />
            {{ $t('fileUpload.remove') }}
          </button>
        </div>
        <p v-if="displayFileName && isPdf" class="truncate text-xs font-semibold text-[var(--text)]" dir="ltr">
          {{ displayFileName }}
        </p>
        <p v-if="hint" class="text-xs text-[var(--muted)]">{{ hint }}</p>
      </div>
    </div>

    <input
      :id="inputId"
      ref="fileInputRef"
      type="file"
      class="hidden"
      :accept="accept"
      @change="onFileChange"
    />

    <p v-if="displayError" class="mt-1.5 text-xs font-semibold text-rose-500">{{ displayError }}</p>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ExternalLink, FileText, FileUp, Trash2, Upload } from 'lucide-vue-next';

/**
 * Single file picker supporting PDFs and images with preview.
 *
 * - `modelValue`: the newly chosen File (null when none was chosen).
 * - `currentUrl`: URL of the file already saved on the server.
 * - `currentMime`: MIME type of the saved file.
 * - `currentName`: filename of the saved file.
 * - emits `remove` when the user removes the saved file.
 */
const props = defineProps({
  modelValue: { type: [File, null], default: null },
  currentUrl: { type: String, default: null },
  currentMime: { type: String, default: null },
  currentName: { type: String, default: null },
  label: { type: String, default: '' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  maxSizeMb: { type: Number, default: 10 },
  accept: { type: String, default: 'application/pdf,image/jpeg,image/png,image/webp,image/gif' },
});

const emit = defineEmits(['update:modelValue', 'remove']);
const { t } = useI18n();

const inputId = `file-upload-${Math.random().toString(36).slice(2, 8)}`;
const fileInputRef = ref(null);
const localError = ref('');
const objectUrl = ref(null);

const revokeObjectUrl = () => {
  if (objectUrl.value) {
    URL.revokeObjectURL(objectUrl.value);
    objectUrl.value = null;
  }
};

watch(
  () => props.modelValue,
  (file) => {
    revokeObjectUrl();
    if (file) objectUrl.value = URL.createObjectURL(file);
  },
  { immediate: true }
);

onBeforeUnmount(revokeObjectUrl);

const previewSrc = computed(() => objectUrl.value || props.currentUrl || null);
const hasFile = computed(() => Boolean(props.modelValue || props.currentUrl));

const isPdf = computed(() => {
  if (props.modelValue) {
    return props.modelValue.type === 'application/pdf' || props.modelValue.name.toLowerCase().endsWith('.pdf');
  }
  if (props.currentMime) {
    return props.currentMime === 'application/pdf';
  }
  return Boolean(props.currentUrl && props.currentUrl.toLowerCase().split('?')[0].endsWith('.pdf'));
});

const displayFileName = computed(() => props.modelValue?.name || props.currentName || '');
const displayError = computed(() => localError.value || props.error);

const isAllowedFile = (file) => {
  const allowed = props.accept.split(',').map((type) => type.trim().toLowerCase());
  if (file.type && allowed.includes(file.type.toLowerCase())) {
    return true;
  }
  if (allowed.includes('application/pdf') && file.name.toLowerCase().endsWith('.pdf')) {
    return true;
  }
  return false;
};

const onFileChange = (event) => {
  const file = event.target.files?.[0];
  event.target.value = '';
  if (!file) return;

  if (!isAllowedFile(file)) {
    localError.value = t('fileUpload.invalidType');
    return;
  }
  if (file.size > props.maxSizeMb * 1024 * 1024) {
    localError.value = t('fileUpload.tooLarge', { max: props.maxSizeMb });
    return;
  }

  localError.value = '';
  emit('update:modelValue', file);
};

const removeFile = () => {
  localError.value = '';
  if (props.modelValue) {
    emit('update:modelValue', null);
    if (props.currentUrl) return;
  }
  emit('remove');
};
</script>
