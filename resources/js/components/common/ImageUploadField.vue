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
        <img v-if="previewSrc" :src="previewSrc" :alt="label" class="h-full w-full object-cover" />
        <span v-else class="flex flex-col items-center gap-1 text-[var(--muted)]">
          <ImageIcon class="h-6 w-6" aria-hidden="true" />
          <span class="text-[11px] font-medium">{{ $t('imageUpload.empty') }}</span>
        </span>
      </div>

      <!-- Actions -->
      <div class="min-w-0 space-y-2">
        <div class="flex flex-wrap gap-2">
          <button
            type="button"
            class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[var(--border)] bg-[var(--card)] px-3 text-sm font-bold text-[var(--text)] transition-colors hover:bg-[var(--bg)]"
            @click="fileInputRef?.click()"
          >
            <Upload class="h-4 w-4" aria-hidden="true" />
            {{ previewSrc ? $t('imageUpload.change') : $t('imageUpload.choose') }}
          </button>
          <button
            v-if="previewSrc"
            type="button"
            class="inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-bold text-[var(--muted)] transition-colors hover:bg-[var(--crimson-soft)] hover:text-[var(--crimson)]"
            @click="removeImage"
          >
            <Trash2 class="h-4 w-4" aria-hidden="true" />
            {{ $t('imageUpload.remove') }}
          </button>
        </div>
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
import { Image as ImageIcon, Trash2, Upload } from 'lucide-vue-next';

/**
 * Single image picker with preview.
 *
 * - `modelValue`: the newly chosen File (null when none was chosen).
 * - `currentUrl`: URL of the image already saved on the server.
 * - emits `remove` when the user removes the saved image (so the parent can send remove_image).
 */
const props = defineProps({
  modelValue: { type: [File, null], default: null },
  currentUrl: { type: String, default: null },
  label: { type: String, default: '' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  maxSizeMb: { type: Number, default: 5 },
  accept: { type: String, default: 'image/jpeg,image/png,image/webp,image/gif' },
});

const emit = defineEmits(['update:modelValue', 'remove']);
const { t } = useI18n();

const inputId = `image-upload-${Math.random().toString(36).slice(2, 8)}`;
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
const displayError = computed(() => localError.value || props.error);

const onFileChange = (event) => {
  const file = event.target.files?.[0];
  event.target.value = '';
  if (!file) return;

  const allowed = props.accept.split(',').map((type) => type.trim());
  if (!allowed.includes(file.type)) {
    localError.value = t('imageUpload.invalidType');
    return;
  }
  if (file.size > props.maxSizeMb * 1024 * 1024) {
    localError.value = t('imageUpload.tooLarge', { max: props.maxSizeMb });
    return;
  }

  localError.value = '';
  emit('update:modelValue', file);
};

const removeImage = () => {
  localError.value = '';
  if (props.modelValue) {
    emit('update:modelValue', null);
    // A newly chosen file was discarded; the saved image (if any) is still shown and kept.
    if (props.currentUrl) return;
  }
  emit('remove');
};
</script>
