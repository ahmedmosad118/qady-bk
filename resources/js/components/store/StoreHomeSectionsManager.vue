<template>
  <div class="space-y-4">
    <!-- Header Bar -->
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[var(--border)] bg-[var(--card)] px-4 py-3.5 sm:px-5">
      <div>
        <h2 class="text-sm font-bold text-[var(--text)] sm:text-base">
          {{ $t('storeManagement.homeSections.title') }}
        </h2>
        <p class="mt-0.5 text-xs text-[var(--muted)]">
          {{ $t('storeManagement.homeSections.subtitle') }}
        </p>
      </div>

      <button
        type="button"
        class="inline-flex h-10 shrink-0 items-center gap-2 rounded-xl bg-[var(--crimson)] px-4 text-xs font-bold text-white shadow-sm shadow-[var(--crimson)]/20 transition-colors hover:bg-[var(--crimson-hover)] cursor-pointer sm:text-sm"
        @click="startCreate"
      >
        <Plus class="h-4 w-4" aria-hidden="true" />
        <span>{{ $t('storeManagement.homeSections.addNew') }}</span>
      </button>
    </div>

    <div
      v-if="loading"
      class="rounded-2xl border border-[var(--border)] bg-[var(--card)] py-14 text-center text-sm text-[var(--muted)]"
    >
      {{ $t('common.loading') }}
    </div>

    <div v-else class="grid grid-cols-1 items-start gap-4 xl:grid-cols-12">
      <!-- Right Column: Sections List -->
      <div class="space-y-2.5 xl:col-span-5">
        <div
          v-if="sections.length === 0"
          class="rounded-2xl border border-dashed border-[var(--border)] bg-[var(--card)] px-6 py-12 text-center"
        >
          <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[var(--bg)] text-[var(--muted)]">
            <Layers class="h-6 w-6" aria-hidden="true" />
          </span>
          <h3 class="mt-3 text-sm font-bold text-[var(--text)]">
            {{ $t('storeManagement.homeSections.emptyTitle') }}
          </h3>
          <p class="mt-1 text-xs leading-relaxed text-[var(--muted)]">
            {{ $t('storeManagement.homeSections.emptyDesc') }}
          </p>
          <button
            type="button"
            class="mt-4 inline-flex h-9 items-center gap-1.5 rounded-xl bg-[var(--crimson)] px-4 text-xs font-bold text-white transition-colors hover:bg-[var(--crimson-hover)] cursor-pointer"
            @click="startCreate"
          >
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>{{ $t('storeManagement.homeSections.addNew') }}</span>
          </button>
        </div>

        <div
          v-for="(sec, idx) in sections"
          v-else
          :key="sec.id"
          class="group rounded-2xl border bg-[var(--card)] p-3.5 transition-all"
          :class="editingId === sec.id
            ? 'border-[var(--crimson)] ring-2 ring-[var(--crimson)]/10'
            : 'border-[var(--border)] hover:border-[var(--crimson)]/40'"
        >
          <div class="flex items-start justify-between gap-2.5">
            <!-- Reorder + Title + Badges -->
            <div class="flex min-w-0 flex-1 items-start gap-2.5">
              <div class="flex shrink-0 flex-col gap-1 pt-0.5">
                <button
                  type="button"
                  :disabled="idx === 0 || reordering"
                  class="inline-flex h-6 w-6 items-center justify-center rounded-md border border-[var(--border)] bg-[var(--bg)] text-[var(--muted)] transition-colors hover:border-[var(--crimson)] hover:text-[var(--crimson)] disabled:opacity-35 cursor-pointer"
                  :title="$t('storeManagement.moveUp')"
                  :aria-label="$t('storeManagement.moveUp')"
                  @click="moveSection(idx, -1)"
                >
                  <ArrowUp class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  :disabled="idx === sections.length - 1 || reordering"
                  class="inline-flex h-6 w-6 items-center justify-center rounded-md border border-[var(--border)] bg-[var(--bg)] text-[var(--muted)] transition-colors hover:border-[var(--crimson)] hover:text-[var(--crimson)] disabled:opacity-35 cursor-pointer"
                  :title="$t('storeManagement.moveDown')"
                  :aria-label="$t('storeManagement.moveDown')"
                  @click="moveSection(idx, 1)"
                >
                  <ArrowDown class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
              </div>

              <button
                type="button"
                class="min-w-0 flex-1 text-start cursor-pointer"
                @click="startEdit(sec)"
              >
                <div class="flex flex-wrap items-center gap-1.5">
                  <span
                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-bold"
                    :class="sec.section_type === 'promo_banner'
                      ? 'bg-amber-500/15 text-amber-700 dark:text-amber-400'
                      : sec.section_type === 'about_library'
                        ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400'
                        : 'bg-[var(--crimson-soft)] text-[var(--crimson)]'"
                  >
                    <ImageIcon v-if="sec.section_type === 'promo_banner' && sec.media_type !== 'video'" class="h-3 w-3" aria-hidden="true" />
                    <Film v-else-if="sec.section_type === 'promo_banner' && sec.media_type === 'video'" class="h-3 w-3" aria-hidden="true" />
                    <Landmark v-else-if="sec.section_type === 'about_library'" class="h-3 w-3" aria-hidden="true" />
                    <BookOpen v-else class="h-3 w-3" aria-hidden="true" />
                    {{
                      sec.section_type === 'promo_banner'
                        ? $t('storeManagement.homeSections.typePromoBanner')
                        : sec.section_type === 'about_library'
                          ? $t('storeManagement.homeSections.typeAboutLibrary')
                          : $t('storeManagement.homeSections.typeProductCollection')
                    }}
                  </span>

                  <span
                    v-if="sec.section_type === 'product_collection'"
                    class="rounded-full border border-[var(--border)] bg-[var(--bg)] px-2 py-0.5 text-[11px] font-semibold text-[var(--muted)]"
                  >
                    {{
                      sec.products?.length
                        ? $t('storeManagement.homeSections.booksBadge', { count: sec.products.length })
                        : $t('storeManagement.homeSections.autoBadge')
                    }}
                  </span>
                  <span
                    v-else-if="sec.section_type === 'about_library'"
                    class="rounded-full border border-[var(--border)] bg-[var(--bg)] px-2 py-0.5 text-[11px] font-semibold text-[var(--muted)]"
                  >
                    {{
                      sec.banner_image_url
                        ? $t('storeManagement.homeSections.aboutBadge')
                        : $t('storeManagement.homeSections.aboutTextOnlyBadge')
                    }}
                  </span>
                  <span
                    v-else
                    class="rounded-full border border-[var(--border)] bg-[var(--bg)] px-2 py-0.5 text-[11px] font-semibold text-[var(--muted)]"
                  >
                    {{
                      sec.media_type === 'video'
                        ? $t('storeManagement.homeSections.bannerVideoBadge')
                        : $t('storeManagement.homeSections.bannerImageBadge')
                    }}
                  </span>
                </div>

                <h3 class="mt-1.5 truncate text-sm font-bold text-[var(--text)]">
                  {{ sec.title }}
                </h3>
                <p
                  v-if="sec.section_type === 'promo_banner' && sec.headline"
                  class="mt-0.5 truncate text-xs text-[var(--muted)]"
                >
                  {{ sec.headline }}
                </p>
                <p
                  v-else-if="sec.section_type === 'about_library' && sec.body"
                  class="mt-0.5 truncate text-xs text-[var(--muted)]"
                >
                  {{ sec.body }}
                </p>
              </button>
            </div>

            <!-- Quick Toggle + Edit + Delete -->
            <div class="flex shrink-0 items-center gap-1">
              <button
                type="button"
                role="switch"
                :aria-checked="!!sec.is_enabled"
                :title="sec.is_enabled ? $t('storeManagement.visible') : $t('storeManagement.hidden')"
                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors cursor-pointer"
                :class="sec.is_enabled ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-700'"
                @click="toggleEnabled(sec)"
              >
                <span
                  class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition-transform"
                  :class="sec.is_enabled ? 'ltr:translate-x-6 rtl:-translate-x-6' : 'ltr:translate-x-1 rtl:-translate-x-1'"
                />
              </button>

              <button
                type="button"
                class="rounded-lg p-1.5 text-[var(--muted)] transition-colors hover:bg-[var(--bg)] hover:text-[var(--text)] cursor-pointer"
                :title="$t('common.edit')"
                @click="startEdit(sec)"
              >
                <Pencil class="h-4 w-4" aria-hidden="true" />
              </button>

              <button
                type="button"
                class="rounded-lg p-1.5 text-[var(--muted)] transition-colors hover:bg-[var(--crimson-soft)] hover:text-[var(--crimson)] cursor-pointer"
                :title="$t('common.delete')"
                @click="deleteSection(sec)"
              >
                <Trash2 class="h-4 w-4" aria-hidden="true" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Left Column: Section Editor -->
      <div class="xl:col-span-7 xl:sticky xl:top-4">
        <div
          v-if="!editorOpen"
          class="rounded-2xl border border-dashed border-[var(--border)] bg-[var(--card)] px-6 py-16 text-center"
        >
          <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[var(--bg)] text-[var(--muted)]">
            <SlidersHorizontal class="h-6 w-6" aria-hidden="true" />
          </span>
          <p class="mx-auto mt-3 max-w-md text-xs leading-relaxed text-[var(--muted)] sm:text-sm">
            {{ $t('storeManagement.homeSections.selectHint') }}
          </p>
        </div>

        <form
          v-else
          class="overflow-hidden rounded-2xl border border-[var(--crimson)]/35 bg-[var(--card)] shadow-sm"
          @submit.prevent="saveSection"
        >
          <div class="flex items-center justify-between gap-3 border-b border-[var(--border)] bg-[var(--bg)]/60 px-5 py-3.5">
            <h3 class="text-sm font-bold text-[var(--text)] sm:text-base">
              {{
                editingId
                  ? $t('storeManagement.homeSections.editSectionTitle')
                  : $t('storeManagement.homeSections.newSectionTitle')
              }}
            </h3>
            <button
              type="button"
              class="inline-flex h-8 items-center gap-1 rounded-lg border border-[var(--border)] bg-[var(--card)] px-3 text-xs font-bold text-[var(--muted)] transition-colors hover:text-[var(--text)] cursor-pointer"
              @click="closeEditor"
            >
              <X class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ $t('storeManagement.homeSections.cancelEdit') }}</span>
            </button>
          </div>

          <div class="space-y-4 p-5">
            <!-- Section Type & Status -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.homeSections.typeLabel') }}
                </label>
                <div class="grid grid-cols-3 gap-2">
                  <button
                    type="button"
                    class="flex items-center justify-center gap-1.5 rounded-xl border px-2.5 py-2.5 text-xs font-bold transition-colors cursor-pointer"
                    :class="form.section_type === 'product_collection'
                      ? 'border-[var(--crimson)] bg-[var(--crimson-soft)] text-[var(--crimson)]'
                      : 'border-[var(--border)] bg-[var(--bg)] text-[var(--muted)] hover:text-[var(--text)]'"
                    @click="selectSectionType('product_collection')"
                  >
                    <BookOpen class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ $t('storeManagement.homeSections.typeProductCollection') }}</span>
                  </button>
                  <button
                    type="button"
                    class="flex items-center justify-center gap-1.5 rounded-xl border px-2.5 py-2.5 text-xs font-bold transition-colors cursor-pointer"
                    :class="form.section_type === 'promo_banner'
                      ? 'border-[var(--crimson)] bg-[var(--crimson-soft)] text-[var(--crimson)]'
                      : 'border-[var(--border)] bg-[var(--bg)] text-[var(--muted)] hover:text-[var(--text)]'"
                    @click="selectSectionType('promo_banner')"
                  >
                    <ImageIcon class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ $t('storeManagement.homeSections.typePromoBanner') }}</span>
                  </button>
                  <button
                    type="button"
                    class="flex items-center justify-center gap-1.5 rounded-xl border px-2.5 py-2.5 text-xs font-bold transition-colors cursor-pointer"
                    :class="form.section_type === 'about_library'
                      ? 'border-[var(--crimson)] bg-[var(--crimson-soft)] text-[var(--crimson)]'
                      : 'border-[var(--border)] bg-[var(--bg)] text-[var(--muted)] hover:text-[var(--text)]'"
                    @click="selectSectionType('about_library')"
                  >
                    <Landmark class="h-4 w-4 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ $t('storeManagement.homeSections.typeAboutLibrary') }}</span>
                  </button>
                </div>
              </div>

              <div class="flex items-end">
                <label class="flex w-full cursor-pointer items-center justify-between rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 py-2.5">
                  <span class="text-xs font-bold text-[var(--text)]">
                    {{ $t('storeManagement.homeSections.enabledLabel') }}
                  </span>
                  <input
                    v-model="form.is_enabled"
                    type="checkbox"
                    class="h-4 w-4 accent-[var(--crimson)]"
                  />
                </label>
              </div>
            </div>

            <!-- Title -->
            <div>
              <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                {{ $t('storeManagement.homeSections.titleLabel') }} <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="form.title"
                type="text"
                required
                class="h-10 w-full rounded-xl border bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                :class="errors.title ? 'border-rose-500' : 'border-[var(--border)]'"
              />
              <p v-if="errors.title?.[0]" class="mt-1 text-xs font-semibold text-rose-500">
                {{ errors.title[0] }}
              </p>
            </div>

            <!-- PROMO BANNER FIELDS -->
            <template v-if="form.section_type === 'promo_banner'">
              <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.headlineLabel') }}
                  </label>
                  <input
                    v-model="form.headline"
                    type="text"
                    class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  />
                </div>
                <div>
                  <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.ctaLabel') }}
                  </label>
                  <input
                    v-model="form.cta_label"
                    type="text"
                    :placeholder="$t('storeManagement.homeSections.ctaDefault')"
                    class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  />
                </div>
              </div>

              <!-- Media Type Toggle -->
              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.homeSections.mediaTypeLabel') }}
                </label>
                <div class="grid grid-cols-2 gap-2 sm:w-64">
                  <button
                    type="button"
                    class="flex items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-bold transition-colors cursor-pointer"
                    :class="form.media_type === 'image'
                      ? 'border-[var(--crimson)] bg-[var(--crimson-soft)] text-[var(--crimson)]'
                      : 'border-[var(--border)] bg-[var(--bg)] text-[var(--muted)]'"
                    @click="form.media_type = 'image'"
                  >
                    <ImageIcon class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{ $t('storeManagement.homeSections.mediaImage') }}</span>
                  </button>
                  <button
                    type="button"
                    class="flex items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-bold transition-colors cursor-pointer"
                    :class="form.media_type === 'video'
                      ? 'border-[var(--crimson)] bg-[var(--crimson-soft)] text-[var(--crimson)]'
                      : 'border-[var(--border)] bg-[var(--bg)] text-[var(--muted)]'"
                    @click="form.media_type = 'video'"
                  >
                    <Film class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{ $t('storeManagement.homeSections.mediaVideo') }}</span>
                  </button>
                </div>
              </div>

              <!-- Banner Image Upload -->
              <ImageUploadField
                v-if="form.media_type === 'image'"
                v-model="form.banner_image"
                :current-url="form.banner_image_url"
                :label="$t('storeManagement.homeSections.bannerImageLabel')"
                :hint="$t('storeManagement.homeSections.bannerImageHint')"
                :max-size-mb="8"
                :error="errors.banner_image?.[0] || ''"
                @remove="removeBannerImage"
              />

              <!-- Banner Video Upload -->
              <div v-else class="space-y-2">
                <label class="block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.homeSections.bannerVideoLabel') }}
                </label>
                <div class="flex flex-wrap items-center gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3">
                  <video
                    v-if="videoPreviewUrl"
                    :src="videoPreviewUrl"
                    controls
                    muted
                    class="h-24 w-40 rounded-lg border border-[var(--border)] bg-black object-cover"
                  />
                  <div class="space-y-1.5">
                    <div class="flex flex-wrap gap-2">
                      <button
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[var(--border)] bg-[var(--card)] px-3 text-xs font-bold text-[var(--text)] hover:bg-[var(--bg)] cursor-pointer"
                        @click="videoInputRef?.click()"
                      >
                        <Upload class="h-4 w-4" aria-hidden="true" />
                        <span>
                          {{
                            videoPreviewUrl
                              ? $t('storeManagement.homeSections.changeVideo')
                              : $t('storeManagement.homeSections.chooseVideo')
                          }}
                        </span>
                      </button>
                      <button
                        v-if="videoPreviewUrl"
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-xs font-bold text-[var(--muted)] hover:bg-[var(--crimson-soft)] hover:text-[var(--crimson)] cursor-pointer"
                        @click="removeBannerVideo"
                      >
                        <Trash2 class="h-4 w-4" aria-hidden="true" />
                        <span>{{ $t('storeManagement.homeSections.removeVideo') }}</span>
                      </button>
                    </div>
                    <p class="text-xs text-[var(--muted)]">
                      {{ $t('storeManagement.homeSections.bannerVideoHint') }}
                    </p>
                  </div>
                </div>
                <input
                  ref="videoInputRef"
                  type="file"
                  class="hidden"
                  accept="video/mp4,video/webm"
                  @change="onVideoChange"
                />
                <p v-if="videoLocalError || errors.banner_video?.[0]" class="text-xs font-semibold text-rose-500">
                  {{ videoLocalError || errors.banner_video?.[0] }}
                </p>
              </div>

              <!-- Link Source -->
              <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.linkSourceLabel') }}
                  </label>
                  <select
                    v-model="form.link_source"
                    class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  >
                    <option value="catalog">{{ $t('storeManagement.homeSections.linkCatalog') }}</option>
                    <option value="category">{{ $t('storeManagement.homeSections.linkCategory') }}</option>
                    <option value="custom_url">{{ $t('storeManagement.homeSections.linkCustomUrl') }}</option>
                  </select>
                </div>

                <div v-if="form.link_source === 'category'">
                  <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.targetCategoryLabel') }} <span class="text-rose-500">*</span>
                  </label>
                  <SearchableSelect
                    v-model="form.link_category_id"
                    :fetch-options="fetchBannerCategoryOptions"
                    :selected-option-data="selectedBannerCategoryOption"
                    :placeholder="$t('storeManagement.homeSections.selectCategoryPlaceholder')"
                  />
                  <p v-if="errors.link_category_id?.[0]" class="mt-1 text-xs font-semibold text-rose-500">
                    {{ errors.link_category_id[0] }}
                  </p>
                </div>

                <div v-else-if="form.link_source === 'custom_url'">
                  <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.targetUrlLabel') }} <span class="text-rose-500">*</span>
                  </label>
                  <input
                    v-model="form.link_url"
                    type="text"
                    dir="ltr"
                    placeholder="/category/12"
                    class="h-10 w-full rounded-xl border bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                    :class="errors.link_url ? 'border-rose-500' : 'border-[var(--border)]'"
                  />
                  <p v-if="errors.link_url?.[0]" class="mt-1 text-xs font-semibold text-rose-500">
                    {{ errors.link_url[0] }}
                  </p>
                </div>
              </div>
            </template>

            <!-- ABOUT LIBRARY FIELDS -->
            <template v-else-if="form.section_type === 'about_library'">
              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.homeSections.aboutEyebrowLabel') }}
                </label>
                <input
                  v-model="form.headline"
                  type="text"
                  :placeholder="$t('storeManagement.homeSections.aboutEyebrowPlaceholder')"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                />
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.homeSections.aboutBodyLabel') }}
                </label>
                <textarea
                  v-model="form.body"
                  rows="6"
                  maxlength="5000"
                  :placeholder="$t('storeManagement.homeSections.aboutBodyPlaceholder')"
                  class="w-full rounded-xl border bg-[var(--bg)] px-3.5 py-2.5 text-sm leading-relaxed text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  :class="errors.body ? 'border-rose-500' : 'border-[var(--border)]'"
                />
                <p v-if="errors.body?.[0]" class="mt-1 text-xs font-semibold text-rose-500">
                  {{ errors.body[0] }}
                </p>
              </div>

              <ImageUploadField
                v-model="form.banner_image"
                :current-url="form.banner_image_url"
                :label="$t('storeManagement.homeSections.aboutImageLabel')"
                :hint="$t('storeManagement.homeSections.aboutImageHint')"
                :max-size-mb="8"
                :error="errors.banner_image?.[0] || ''"
                @remove="removeBannerImage"
              />

              <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.ctaLabel') }}
                  </label>
                  <input
                    v-model="form.cta_label"
                    type="text"
                    :placeholder="$t('storeManagement.homeSections.ctaDefault')"
                    class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  />
                  <p class="mt-1 text-[11px] text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.aboutCtaHint') }}
                  </p>
                </div>

                <div>
                  <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.linkSourceLabel') }}
                  </label>
                  <select
                    v-model="form.link_source"
                    class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  >
                    <option value="">{{ $t('storeManagement.homeSections.noLink') }}</option>
                    <option value="catalog">{{ $t('storeManagement.homeSections.linkCatalog') }}</option>
                    <option value="category">{{ $t('storeManagement.homeSections.linkCategory') }}</option>
                    <option value="custom_url">{{ $t('storeManagement.homeSections.linkCustomUrl') }}</option>
                  </select>
                </div>
              </div>

              <div v-if="form.link_source === 'category'">
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.homeSections.targetCategoryLabel') }} <span class="text-rose-500">*</span>
                </label>
                <SearchableSelect
                  v-model="form.link_category_id"
                  :fetch-options="fetchBannerCategoryOptions"
                  :selected-option-data="selectedBannerCategoryOption"
                  :placeholder="$t('storeManagement.homeSections.selectCategoryPlaceholder')"
                />
                <p v-if="errors.link_category_id?.[0]" class="mt-1 text-xs font-semibold text-rose-500">
                  {{ errors.link_category_id[0] }}
                </p>
              </div>

              <div v-else-if="form.link_source === 'custom_url'">
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.homeSections.targetUrlLabel') }} <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="form.link_url"
                  type="text"
                  dir="ltr"
                  placeholder="/category/12"
                  class="h-10 w-full rounded-xl border bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  :class="errors.link_url ? 'border-rose-500' : 'border-[var(--border)]'"
                />
                <p v-if="errors.link_url?.[0]" class="mt-1 text-xs font-semibold text-rose-500">
                  {{ errors.link_url[0] }}
                </p>
              </div>
            </template>

            <!-- PRODUCT COLLECTION FIELDS -->
            <template v-else>
              <div>
                <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                  {{ $t('storeManagement.homeSections.subtitleLabel') }}
                </label>
                <input
                  v-model="form.subtitle"
                  type="text"
                  class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                />
              </div>

              <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.collectionSourceLabel') }}
                  </label>
                  <select
                    v-model="form.collection_source"
                    class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  >
                    <option value="manual">{{ $t('storeManagement.homeSections.sourceManual') }}</option>
                    <option value="most_demanded">{{ $t('storeManagement.homeSections.sourceMostDemanded') }}</option>
                    <option value="newest">{{ $t('storeManagement.homeSections.sourceNewest') }}</option>
                    <option value="discounted">{{ $t('storeManagement.homeSections.sourceDiscounted') }}</option>
                  </select>
                </div>

                <div>
                  <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.itemsLimitLabel') }}
                  </label>
                  <input
                    v-model.number="form.items_limit"
                    type="number"
                    min="2"
                    max="24"
                    class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  />
                </div>
              </div>

              <!-- Enable Category Filter Toggle -->
              <label class="flex cursor-pointer items-start justify-between gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3.5">
                <div>
                  <span class="block text-xs font-bold text-[var(--text)]">
                    {{ $t('storeManagement.homeSections.enableCategoryFilterLabel') }}
                  </span>
                  <span class="mt-0.5 block text-[11px] text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.enableCategoryFilterHint') }}
                  </span>
                </div>
                <input
                  v-model="form.enable_category_filter"
                  type="checkbox"
                  class="mt-0.5 h-4 w-4 shrink-0 accent-[var(--crimson)]"
                />
              </label>

              <!-- Section Categories Picker -->
              <div
                v-if="form.enable_category_filter"
                class="space-y-2.5 rounded-xl border border-[var(--border)] bg-[var(--bg)]/50 p-3.5"
              >
                <div class="flex items-center justify-between">
                  <label class="text-xs font-bold text-[var(--text)]">
                    {{ $t('storeManagement.homeSections.categoriesLabel') }}
                  </label>
                  <span class="text-[11px] font-semibold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.selectedCategoriesCount', { count: form.categories.length }) }}
                  </span>
                </div>

                <SearchableSelect
                  v-model="pendingCategoryId"
                  :fetch-options="fetchFilterCategoryOptions"
                  :exclude-values="form.categories.map((c) => c.id)"
                  :placeholder="$t('storeManagement.homeSections.searchCategoriesPlaceholder')"
                  @change="onAddCategory"
                />

                <div v-if="form.categories.length > 0" class="flex flex-wrap gap-2 pt-1">
                  <span
                    v-for="cat in form.categories"
                    :key="cat.id"
                    class="inline-flex items-center gap-1.5 rounded-full border border-[var(--crimson)]/25 bg-[var(--card)] px-3 py-1 text-xs font-bold text-[var(--text)]"
                  >
                    <span>{{ cat.name }}</span>
                    <button
                      type="button"
                      class="rounded-full p-0.5 text-[var(--muted)] hover:bg-[var(--crimson-soft)] hover:text-[var(--crimson)] cursor-pointer"
                      @click="removeCategory(cat.id)"
                    >
                      <X class="h-3 w-3" aria-hidden="true" />
                    </button>
                  </span>
                </div>
              </div>

              <!-- Manual Products Picker -->
              <div
                v-if="form.collection_source === 'manual'"
                class="space-y-2.5 rounded-xl border border-[var(--border)] bg-[var(--bg)]/50 p-3.5"
              >
                <div class="flex items-center justify-between gap-2">
                  <div>
                    <label class="block text-xs font-bold text-[var(--text)]">
                      {{ $t('storeManagement.homeSections.productsLabel') }}
                    </label>
                    <p
                      v-if="form.enable_category_filter && form.categories.length > 0"
                      class="mt-0.5 text-[11px] text-[var(--muted)]"
                    >
                      {{ $t('storeManagement.homeSections.productsFilteredHint') }}
                    </p>
                  </div>
                  <span class="shrink-0 text-[11px] font-semibold text-[var(--muted)]">
                    {{ $t('storeManagement.homeSections.selectedProductsCount', { count: form.products.length }) }}
                  </span>
                </div>

                <SearchableSelect
                  v-model="pendingProductId"
                  :fetch-options="fetchCollectionProductOptions"
                  :exclude-values="form.products.map((p) => p.id)"
                  :placeholder="$t('storeManagement.homeSections.searchProductsPlaceholder')"
                  @change="onAddProduct"
                />

                <div v-if="form.products.length > 0" class="space-y-1.5 pt-1">
                  <div
                    v-for="(prod, pIdx) in form.products"
                    :key="prod.id"
                    class="flex items-center justify-between gap-2 rounded-xl border border-[var(--border)] bg-[var(--card)] px-3 py-2"
                  >
                    <div class="flex min-w-0 items-center gap-2.5">
                      <img
                        v-if="prod.cover_image_url"
                        :src="prod.cover_image_url"
                        alt=""
                        class="h-9 w-7 shrink-0 rounded border border-[var(--border)] object-cover"
                      />
                      <span
                        v-else
                        class="flex h-9 w-7 shrink-0 items-center justify-center rounded border border-[var(--border)] bg-[var(--bg)] text-[var(--muted)]"
                      >
                        <BookOpen class="h-3.5 w-3.5" aria-hidden="true" />
                      </span>
                      <span class="truncate text-xs font-bold text-[var(--text)]">{{ prod.name }}</span>
                    </div>

                    <div class="flex shrink-0 items-center gap-1">
                      <button
                        type="button"
                        :disabled="pIdx === 0"
                        class="inline-flex h-6 w-6 items-center justify-center rounded border border-[var(--border)] text-[var(--muted)] hover:text-[var(--text)] disabled:opacity-35 cursor-pointer"
                        @click="moveProduct(pIdx, -1)"
                      >
                        <ArrowUp class="h-3 w-3" aria-hidden="true" />
                      </button>
                      <button
                        type="button"
                        :disabled="pIdx === form.products.length - 1"
                        class="inline-flex h-6 w-6 items-center justify-center rounded border border-[var(--border)] text-[var(--muted)] hover:text-[var(--text)] disabled:opacity-35 cursor-pointer"
                        @click="moveProduct(pIdx, 1)"
                      >
                        <ArrowDown class="h-3 w-3" aria-hidden="true" />
                      </button>
                      <button
                        type="button"
                        class="inline-flex h-6 w-6 items-center justify-center rounded text-[var(--muted)] hover:bg-[var(--crimson-soft)] hover:text-[var(--crimson)] cursor-pointer"
                        @click="removeProduct(prod.id)"
                      >
                        <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </template>
          </div>

          <div class="flex items-center justify-end gap-2 border-t border-[var(--border)] bg-[var(--bg)]/50 px-5 py-3.5">
            <button
              type="button"
              class="inline-flex h-9 items-center rounded-xl border border-[var(--border)] bg-[var(--card)] px-4 text-xs font-bold text-[var(--muted)] hover:text-[var(--text)] cursor-pointer"
              @click="closeEditor"
            >
              {{ $t('storeManagement.homeSections.cancelEdit') }}
            </button>
            <button
              type="submit"
              :disabled="saving"
              class="inline-flex h-9 items-center gap-2 rounded-xl bg-[var(--crimson)] px-5 text-xs font-bold text-white shadow-sm shadow-[var(--crimson)]/20 transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
            >
              <Save class="h-4 w-4" aria-hidden="true" />
              <span>
                {{
                  saving
                    ? $t('common.saving')
                    : editingId
                      ? $t('storeManagement.homeSections.saveSection')
                      : $t('storeManagement.homeSections.createSection')
                }}
              </span>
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
  ArrowDown,
  ArrowUp,
  BookOpen,
  Film,
  Image as ImageIcon,
  Landmark,
  Layers,
  Pencil,
  Plus,
  Save,
  SlidersHorizontal,
  Trash2,
  Upload,
  X,
} from 'lucide-vue-next';
import api from '../../services/api';
import alert from '../../services/alert';
import { useNotificationStore } from '../../stores/notification';
import { createPaginatedFetcher } from '../../utils/selectFetchers';
import ImageUploadField from '../common/ImageUploadField.vue';
import SearchableSelect from '../common/SearchableSelect.vue';

const { t } = useI18n();
const notificationStore = useNotificationStore();

const loading = ref(true);
const saving = ref(false);
const reordering = ref(false);
const sections = ref([]);

const editorOpen = ref(false);
const editingId = ref(null);
const errors = ref({});

const pendingCategoryId = ref(null);
const pendingProductId = ref(null);

const videoInputRef = ref(null);
const videoLocalError = ref('');
const videoObjectUrl = ref(null);

const emptyForm = () => ({
  section_type: 'product_collection',
  title: '',
  subtitle: '',
  body: '',
  headline: '',
  cta_label: t('storeManagement.homeSections.ctaDefault'),
  media_type: 'image',
  link_source: 'catalog',
  link_category_id: null,
  link_category: null,
  link_url: '',
  collection_source: 'most_demanded',
  items_limit: 8,
  enable_category_filter: false,
  is_enabled: true,
  categories: [],
  products: [],
  banner_image: null,
  banner_image_url: null,
  remove_banner_image: false,
  banner_video: null,
  banner_video_url: null,
  remove_banner_video: false,
});

const form = ref(emptyForm());

const revokeVideoUrl = () => {
  if (videoObjectUrl.value) {
    URL.revokeObjectURL(videoObjectUrl.value);
    videoObjectUrl.value = null;
  }
};

onBeforeUnmount(revokeVideoUrl);

const videoPreviewUrl = computed(() => videoObjectUrl.value || form.value.banner_video_url || null);

const selectedBannerCategoryOption = computed(() => {
  if (!form.value.link_category) return null;
  return {
    value: form.value.link_category.id,
    label: form.value.link_category.name,
  };
});

const fetchShopCategoryOptions = createPaginatedFetcher(
  '/product-categories',
  () => ({}),
  (cat) => ({
    value: cat.id,
    label: cat.name,
    raw: cat,
  })
);

const fetchBannerCategoryOptions = fetchShopCategoryOptions;
const fetchFilterCategoryOptions = fetchShopCategoryOptions;

const fetchCollectionProductOptions = async ({ search = '', page = 1, perPage = 10 } = {}) => {
  const params = {
    is_active: 1,
    show_in_shop: 1,
    page,
    per_page: perPage,
  };
  if (search) params.search = search;

  if (form.value.enable_category_filter && form.value.categories.length === 1) {
    params.category_id = form.value.categories[0].id;
  }

  const res = await api.get('/products', { params });
  let rows = Array.isArray(res.data?.data) ? res.data.data : [];
  const meta = res.data?.meta || null;

  if (form.value.enable_category_filter && form.value.categories.length > 1) {
    const allowedIds = new Set(form.value.categories.map((c) => Number(c.id)));
    rows = rows.filter((p) => allowedIds.has(Number(p.category_id)));
  }

  return {
    options: rows.map((p) => ({
      value: p.id,
      label: p.barcode ? `${p.name} (${p.barcode})` : p.name,
      raw: p,
    })),
    hasMore: meta ? Number(meta.current_page) < Number(meta.last_page) : false,
    total: meta ? Number(meta.total) : rows.length,
    currentPage: meta ? Number(meta.current_page) : page,
    lastPage: meta ? Number(meta.last_page) : page,
  };
};

const loadSections = async () => {
  loading.value = true;
  try {
    const res = await api.get('/store/settings/home-sections');
    sections.value = Array.isArray(res.data?.data) ? res.data.data : [];
  } catch (err) {
    notificationStore.error(err.response?.data?.message || t('common.errorTitle'), t('common.errorTitle'));
  } finally {
    loading.value = false;
  }
};

const startCreate = () => {
  revokeVideoUrl();
  videoLocalError.value = '';
  errors.value = {};
  editingId.value = null;
  form.value = emptyForm();
  editorOpen.value = true;
};

const startEdit = (section) => {
  revokeVideoUrl();
  videoLocalError.value = '';
  errors.value = {};
  editingId.value = section.id;
  const isAbout = section.section_type === 'about_library';
  form.value = {
    section_type: section.section_type || 'product_collection',
    title: section.title || '',
    subtitle: section.subtitle || '',
    body: section.body || '',
    headline: section.headline || '',
    cta_label: isAbout ? (section.cta_label || '') : (section.cta_label || t('storeManagement.homeSections.ctaDefault')),
    media_type: section.media_type || 'image',
    link_source: isAbout ? (section.link_source || '') : (section.link_source || 'catalog'),
    link_category_id: section.link_category_id ?? null,
    link_category: section.link_category || null,
    link_url: section.link_url || '',
    collection_source: section.collection_source || 'manual',
    items_limit: Number(section.items_limit || 8),
    enable_category_filter: !!section.enable_category_filter,
    is_enabled: section.is_enabled !== false,
    categories: Array.isArray(section.categories) ? [...section.categories] : [],
    products: Array.isArray(section.products) ? [...section.products] : [],
    banner_image: null,
    banner_image_url: section.banner_image_url || null,
    remove_banner_image: false,
    banner_video: null,
    banner_video_url: section.banner_video_url || null,
    remove_banner_video: false,
  };
  editorOpen.value = true;
};

const selectSectionType = (type) => {
  form.value.section_type = type;
  if (!editingId.value) {
    if (type === 'about_library') {
      form.value.cta_label = '';
      form.value.link_source = '';
    } else if (type === 'promo_banner') {
      if (!form.value.cta_label) {
        form.value.cta_label = t('storeManagement.homeSections.ctaDefault');
      }
      if (!form.value.link_source) {
        form.value.link_source = 'catalog';
      }
    }
  }
};

const closeEditor = () => {
  revokeVideoUrl();
  editorOpen.value = false;
  editingId.value = null;
  errors.value = {};
};

const removeBannerImage = () => {
  form.value.banner_image = null;
  form.value.banner_image_url = null;
  form.value.remove_banner_image = true;
};

const onVideoChange = (event) => {
  const file = event.target.files?.[0];
  event.target.value = '';
  if (!file) return;

  videoLocalError.value = '';
  if (!['video/mp4', 'video/webm'].includes(file.type)) {
    videoLocalError.value = t('storeManagement.homeSections.videoInvalidType');
    return;
  }
  if (file.size > 50 * 1024 * 1024) {
    videoLocalError.value = t('storeManagement.homeSections.videoTooLarge');
    return;
  }

  revokeVideoUrl();
  videoObjectUrl.value = URL.createObjectURL(file);
  form.value.banner_video = file;
  form.value.remove_banner_video = false;
};

const removeBannerVideo = () => {
  revokeVideoUrl();
  form.value.banner_video = null;
  form.value.banner_video_url = null;
  form.value.remove_banner_video = true;
};

const onAddCategory = (val, option) => {
  if (!val || !option?.raw) return;
  if (!form.value.categories.some((c) => Number(c.id) === Number(val))) {
    form.value.categories.push({ id: option.raw.id, name: option.raw.name });
  }
  pendingCategoryId.value = null;
};

const removeCategory = (id) => {
  form.value.categories = form.value.categories.filter((c) => Number(c.id) !== Number(id));
};

const onAddProduct = (val, option) => {
  if (!val || !option?.raw) return;
  if (!form.value.products.some((p) => Number(p.id) === Number(val))) {
    form.value.products.push({
      id: option.raw.id,
      name: option.raw.name,
      cover_image_url: option.raw.cover_image_url || null,
    });
  }
  pendingProductId.value = null;
};

const removeProduct = (id) => {
  form.value.products = form.value.products.filter((p) => Number(p.id) !== Number(id));
};

const moveProduct = (idx, delta) => {
  const target = idx + delta;
  if (target < 0 || target >= form.value.products.length) return;
  const copy = [...form.value.products];
  const [item] = copy.splice(idx, 1);
  copy.splice(target, 0, item);
  form.value.products = copy;
};

const buildFormData = (isUpdate) => {
  const f = form.value;
  const body = new FormData();

  body.append('section_type', f.section_type);
  body.append('title', f.title || '');
  body.append('is_enabled', f.is_enabled ? '1' : '0');

  if (f.section_type === 'promo_banner') {
    body.append('headline', f.headline || '');
    body.append('cta_label', f.cta_label || '');
    body.append('media_type', f.media_type || 'image');
    body.append('link_source', f.link_source || 'catalog');
    body.append('link_category_id', f.link_source === 'category' && f.link_category_id ? String(f.link_category_id) : '');
    body.append('link_url', f.link_source === 'custom_url' ? (f.link_url || '') : '');

    if (f.banner_image instanceof File) {
      body.append('banner_image', f.banner_image);
    } else if (f.remove_banner_image) {
      body.append('remove_banner_image', '1');
    }

    if (f.banner_video instanceof File) {
      body.append('banner_video', f.banner_video);
    } else if (f.remove_banner_video) {
      body.append('remove_banner_video', '1');
    }
  } else if (f.section_type === 'about_library') {
    body.append('headline', f.headline || '');
    body.append('body', f.body || '');
    body.append('cta_label', f.cta_label || '');
    body.append('media_type', 'image');
    body.append('link_source', f.link_source || '');
    body.append('link_category_id', f.link_source === 'category' && f.link_category_id ? String(f.link_category_id) : '');
    body.append('link_url', f.link_source === 'custom_url' ? (f.link_url || '') : '');

    if (f.banner_image instanceof File) {
      body.append('banner_image', f.banner_image);
    } else if (f.remove_banner_image) {
      body.append('remove_banner_image', '1');
    }
  } else {
    body.append('subtitle', f.subtitle || '');
    body.append('collection_source', f.collection_source || 'manual');
    body.append('items_limit', String(Math.max(2, Math.min(24, Number(f.items_limit || 8)))));
    body.append('enable_category_filter', f.enable_category_filter ? '1' : '0');
    body.append('sync_categories', '1');
    body.append('sync_products', '1');

    if (f.enable_category_filter) {
      f.categories.forEach((cat) => body.append('category_ids[]', String(cat.id)));
    }
    if (f.collection_source === 'manual') {
      f.products.forEach((prod) => body.append('product_ids[]', String(prod.id)));
    }
  }

  if (isUpdate) {
    body.append('_method', 'PUT');
  }

  return body;
};

const saveSection = async () => {
  saving.value = true;
  errors.value = {};

  try {
    const isUpdate = Boolean(editingId.value);
    const url = isUpdate
      ? `/store/settings/home-sections/${editingId.value}`
      : '/store/settings/home-sections';

    const res = await api.post(url, buildFormData(isUpdate));
    notificationStore.success(res.data?.message || t('common.successSave'), t('common.successTitle'));
    closeEditor();
    await loadSections();
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      errors.value = err.response.data.errors;
      notificationStore.error(t('common.validationError'), t('common.errorTitle'));
    } else {
      notificationStore.error(err.response?.data?.message || t('common.errorTitle'), t('common.errorTitle'));
    }
  } finally {
    saving.value = false;
  }
};

const toggleEnabled = async (section) => {
  const next = !section.is_enabled;
  section.is_enabled = next;

  try {
    await api.patch(`/store/settings/home-sections/${section.id}/toggle`, { is_enabled: next });
  } catch (err) {
    section.is_enabled = !next;
    notificationStore.error(err.response?.data?.message || t('common.errorTitle'), t('common.errorTitle'));
  }
};

const moveSection = async (idx, delta) => {
  const target = idx + delta;
  if (target < 0 || target >= sections.value.length || reordering.value) return;

  const previous = [...sections.value];
  const copy = [...sections.value];
  const [item] = copy.splice(idx, 1);
  copy.splice(target, 0, item);
  sections.value = copy;

  reordering.value = true;
  try {
    await api.put('/store/settings/home-sections/reorder', {
      ids: copy.map((s) => s.id),
    });
  } catch (err) {
    sections.value = previous;
    notificationStore.error(
      err.response?.data?.message || t('storeManagement.homeSections.saveOrderError'),
      t('common.errorTitle')
    );
  } finally {
    reordering.value = false;
  }
};

const deleteSection = async (section) => {
  const confirmed = await alert.confirmDelete({
    title: t('storeManagement.homeSections.deleteConfirmTitle'),
    text: t('storeManagement.homeSections.deleteConfirmText', { title: section.title }),
    confirmButtonText: t('common.delete'),
    cancelButtonText: t('common.cancel'),
  });

  if (!confirmed) return;

  try {
    const res = await api.delete(`/store/settings/home-sections/${section.id}`);
    notificationStore.success(res.data?.message || t('common.successDelete'), t('common.successTitle'));
    if (editingId.value === section.id) {
      closeEditor();
    }
    await loadSections();
  } catch (err) {
    notificationStore.error(err.response?.data?.message || t('common.errorTitle'), t('common.errorTitle'));
  }
};

onMounted(loadSections);
</script>
