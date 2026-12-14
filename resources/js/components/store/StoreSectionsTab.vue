<template>
  <div class="space-y-3">
    <!-- Compact Studio Action Bar -->
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[var(--border)] bg-[var(--card)] px-4 py-3 sm:px-5">
      <div class="flex flex-wrap items-center gap-2.5">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-sm sm:text-base font-bold text-[var(--text)]">{{ $t('storeManagement.sectionsTitle') }}</h2>
            <span
              class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold"
              :class="hasUnsavedChanges
                ? 'bg-amber-500/15 text-amber-600'
                : 'bg-emerald-500/15 text-emerald-600'"
            >
              <span
                class="h-1.5 w-1.5 rounded-full"
                :class="hasUnsavedChanges ? 'bg-amber-500 animate-pulse' : 'bg-emerald-500'"
                aria-hidden="true"
              />
              {{ hasUnsavedChanges ? $t('storeManagement.unsavedChanges') : $t('storeManagement.published') }}
            </span>
          </div>
          <p class="mt-0.5 text-xs text-[var(--muted)]">{{ $t('storeManagement.sectionsSubtitle') }}</p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <!-- Unified Add Section Picker -->
        <div ref="addMenuRef" class="relative">
          <button
            type="button"
            class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-xs font-bold text-[var(--text)] transition-colors hover:border-[var(--crimson)] hover:text-[var(--crimson)] cursor-pointer"
            @click="showAddMenu = !showAddMenu"
          >
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>{{ $t('storeManagement.addSection') }}</span>
            <ChevronDown class="h-3.5 w-3.5 text-[var(--muted)] transition-transform" :class="showAddMenu ? 'rotate-180' : ''" aria-hidden="true" />
          </button>

          <div
            v-if="showAddMenu"
            class="absolute end-0 top-full z-30 mt-2 w-72 rounded-2xl border border-[var(--border)] bg-[var(--card)] p-2 shadow-xl"
          >
            <button
              type="button"
              class="flex w-full items-start gap-3 rounded-xl p-2.5 text-start transition-colors hover:bg-[var(--bg)] cursor-pointer"
              @click="handleAddCustomSection('custom_cta')"
            >
              <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-rose-500/10 text-rose-600">
                <MousePointerClick class="h-4 w-4" aria-hidden="true" />
              </span>
              <span class="min-w-0">
                <span class="block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.addCtaSection') }}</span>
                <span class="mt-0.5 block text-[11px] text-[var(--muted)]">{{ $t('storeManagement.addCtaSectionDesc') }}</span>
              </span>
            </button>
            <button
              type="button"
              class="mt-1 flex w-full items-start gap-3 rounded-xl p-2.5 text-start transition-colors hover:bg-[var(--bg)] cursor-pointer"
              @click="handleAddCustomSection('custom_cards')"
            >
              <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-500/10 text-amber-600">
                <Layers class="h-4 w-4" aria-hidden="true" />
              </span>
              <span class="min-w-0">
                <span class="block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.addCardsSection') }}</span>
                <span class="mt-0.5 block text-[11px] text-[var(--muted)]">{{ $t('storeManagement.addCardsSectionDesc') }}</span>
              </span>
            </button>
          </div>
        </div>

        <button
          v-if="hasUnsavedChanges"
          type="button"
          :disabled="saving"
          class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs font-bold text-[var(--muted)] transition-colors hover:text-[var(--text)] cursor-pointer"
          @click="discardChanges"
        >
          <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
          <span>{{ $t('storeManagement.discardChanges') }}</span>
        </button>

        <button
          type="button"
          :disabled="saving || loading"
          class="inline-flex h-9 items-center gap-2 rounded-xl bg-[var(--crimson)] px-4 text-xs font-bold text-white shadow-sm shadow-[var(--crimson)]/20 transition-colors hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
          @click="saveAllSections"
        >
          <Save class="h-4 w-4" aria-hidden="true" />
          <span>{{ saving ? $t('common.saving') : $t('storeManagement.saveAndPublish') }}</span>
        </button>
      </div>
    </div>

    <div v-if="loading" class="rounded-2xl border border-[var(--border)] bg-[var(--card)] py-14 text-center text-sm text-[var(--muted)]">
      {{ $t('common.loading') }}
    </div>

    <!-- Studio Split: 4 cols Sidebar (Layers / Inspector) + 8 cols Live Canvas -->
    <div v-else class="grid grid-cols-1 items-start gap-4 xl:grid-cols-12">
      <!-- Sidebar Column -->
      <div class="xl:col-span-4 xl:sticky xl:top-4">
        <!-- Inspector Editor (when a section is selected) -->
        <div
          v-if="activeSection"
          class="overflow-hidden rounded-2xl border border-[var(--crimson)]/40 bg-[var(--card)] shadow-sm"
        >
          <div class="flex items-center justify-between gap-2 border-b border-[var(--border)] bg-[var(--bg)]/60 px-4 py-3">
            <div class="flex items-center gap-2 min-w-0">
              <button
                type="button"
                class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--card)] text-[var(--text)] transition-colors hover:border-[var(--crimson)] cursor-pointer"
                :title="$t('common.previous')"
                @click="selectedId = null"
              >
                <ArrowRight class="h-4 w-4 rtl:rotate-0 ltr:rotate-180" aria-hidden="true" />
              </button>
              <span
                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg"
                :class="sectionMeta(activeSection.type).badgeClass"
              >
                <component :is="sectionMeta(activeSection.type).icon" class="h-3.5 w-3.5" aria-hidden="true" />
              </span>
              <span class="truncate text-xs font-bold text-[var(--text)]">{{ sectionLabel(activeSection.type) }}</span>
            </div>
            <button
              type="button"
              class="inline-flex h-8 shrink-0 items-center gap-1 rounded-lg bg-[var(--crimson)] px-3 text-xs font-bold text-white transition-colors hover:bg-[var(--crimson-hover)] cursor-pointer"
              @click="selectedId = null"
            >
              <Check class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ $t('storeManagement.applySectionChanges') }}</span>
            </button>
          </div>

          <div class="max-h-[640px] space-y-3.5 overflow-y-auto p-4 text-sm">
            <!-- Top Bar Fields -->
            <template v-if="activeSection.type === 'top_bar'">
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.topBarPhone') }}</label>
                <input v-model="activeSection.data.phone" type="text" dir="ltr" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
              </div>

              <label class="flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3 text-xs font-bold text-[var(--text)] cursor-pointer">
                <input v-model="activeSection.data.is_animated" type="checkbox" class="h-4 w-4 accent-[var(--crimson)]" />
                <span>{{ $t('storeManagement.topBarAnimated') }}</span>
              </label>

              <div class="space-y-2.5">
                <div class="flex items-center justify-between">
                  <span class="text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.topBarItems') }}</span>
                  <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg border border-[var(--border)] px-2.5 py-1 text-xs font-bold text-[var(--text)] hover:border-[var(--crimson)] cursor-pointer"
                    @click="activeSection.data.items.push({ icon: 'sparkle', text: '' })"
                  >
                    <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{ $t('storeManagement.addTopBarItem') }}</span>
                  </button>
                </div>

                <div
                  v-for="(item, tIdx) in activeSection.data.items"
                  :key="tIdx"
                  class="flex items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2"
                >
                  <select v-model="item.icon" class="h-8 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2 text-xs text-[var(--text)]">
                    <option value="truck">{{ $t('storeManagement.icons.truck') }}</option>
                    <option value="pin">{{ $t('storeManagement.icons.pin') }}</option>
                    <option value="sparkle">{{ $t('storeManagement.icons.sparkle') }}</option>
                    <option value="seal">{{ $t('storeManagement.icons.seal') }}</option>
                    <option value="book">{{ $t('storeManagement.icons.book') }}</option>
                    <option value="package">{{ $t('storeManagement.icons.package') }}</option>
                  </select>
                  <input
                    v-model="item.text"
                    type="text"
                    :placeholder="$t('storeManagement.topBarItemText')"
                    class="h-8 flex-1 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
                  />
                  <button
                    type="button"
                    class="rounded-lg p-1 text-[var(--muted)] hover:text-red-600 cursor-pointer"
                    @click="activeSection.data.items.splice(tIdx, 1)"
                  >
                    <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                  </button>
                </div>
              </div>
            </template>

            <!-- Hero Fields -->
            <template v-else-if="activeSection.type === 'hero'">
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionBadge') }}</label>
                <input v-model="activeSection.data.badge_text" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
              </div>
              <div class="grid gap-2 sm:grid-cols-3">
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.titlePrefix') }}</label>
                  <input v-model="activeSection.data.title_prefix" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.titleHighlight') }}</label>
                  <input v-model="activeSection.data.title_highlight" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.titleSuffix') }}</label>
                  <input v-model="activeSection.data.title_suffix" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
                </div>
              </div>
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionDescription') }}</label>
                <textarea v-model="activeSection.data.description" rows="3" class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2.5 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
              </div>
              <div class="grid gap-2 sm:grid-cols-2">
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.primaryBtnText') }}</label>
                  <input v-model="activeSection.data.primary_cta_text" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.primaryBtnHref') }}</label>
                  <input v-model="activeSection.data.primary_cta_href" type="text" dir="ltr" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.secondaryBtnText') }}</label>
                  <input v-model="activeSection.data.secondary_cta_text" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.secondaryBtnHref') }}</label>
                  <input v-model="activeSection.data.secondary_cta_href" type="text" dir="ltr" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
                </div>
              </div>
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.featuredBadgeText') }}</label>
                <input v-model="activeSection.data.featured_badge_text" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none" />
              </div>

              <!-- Featured Books Picker -->
              <div class="space-y-1.5 border-t border-[var(--border)] pt-3">
                <label class="block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.selectFeaturedBooks') }}</label>
                <div v-if="booksLoading" class="text-xs text-[var(--muted)]">{{ $t('storeManagement.loadingBooks') }}</div>
                <div v-else class="max-h-36 space-y-1 overflow-y-auto rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2">
                  <label
                    v-for="book in storeBooks"
                    :key="book.id"
                    class="flex items-center gap-2 rounded-lg px-2 py-1 text-xs hover:bg-[var(--card)] cursor-pointer"
                  >
                    <input
                      type="checkbox"
                      :checked="isFeaturedBookSelected(book.id)"
                      class="h-3.5 w-3.5 accent-[var(--crimson)]"
                      @change="toggleFeaturedBook(book.id)"
                    />
                    <span class="truncate font-medium text-[var(--text)]">{{ book.title }}</span>
                  </label>
                </div>
              </div>

              <!-- Hero Stats -->
              <div class="space-y-2 border-t border-[var(--border)] pt-3">
                <span class="block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.heroStats') }}</span>
                <div v-for="(stat, sIdx) in activeSection.data.stats" :key="sIdx" class="grid grid-cols-3 gap-2">
                  <input v-model="stat.value" type="text" dir="ltr" class="h-8 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-2.5 text-xs text-[var(--text)]" />
                  <input v-model="stat.label" type="text" class="col-span-2 h-8 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-2.5 text-xs text-[var(--text)]" />
                </div>
              </div>
            </template>

            <!-- Trust Pillars & Custom Cards -->
            <template v-else-if="activeSection.type === 'trust_pillars' || activeSection.type === 'custom_cards'">
              <template v-if="activeSection.type === 'custom_cards'">
                <div class="grid gap-2 sm:grid-cols-2">
                  <div>
                    <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionEyebrow') }}</label>
                    <input v-model="activeSection.data.eyebrow" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                  </div>
                  <div>
                    <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionTitle') }}</label>
                    <input v-model="activeSection.data.title" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                  </div>
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionDescription') }}</label>
                  <input v-model="activeSection.data.subtitle" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                </div>
              </template>

              <div class="space-y-2.5">
                <div class="flex items-center justify-between">
                  <span class="text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.cardsList') }}</span>
                  <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg border border-[var(--border)] px-2.5 py-1 text-xs font-bold text-[var(--text)] hover:border-[var(--crimson)] cursor-pointer"
                    @click="activeSection.data.items.push({ icon: 'sparkle', title: '', description: '' })"
                  >
                    <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{{ $t('storeManagement.addCardItem') }}</span>
                  </button>
                </div>
                <div
                  v-for="(item, iIdx) in activeSection.data.items"
                  :key="iIdx"
                  class="space-y-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2.5"
                >
                  <div class="flex items-center gap-2">
                    <select v-model="item.icon" class="h-8 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2 text-xs text-[var(--text)]">
                      <option value="seal">{{ $t('storeManagement.icons.seal') }}</option>
                      <option value="book">{{ $t('storeManagement.icons.book') }}</option>
                      <option value="package">{{ $t('storeManagement.icons.package') }}</option>
                      <option value="search">{{ $t('storeManagement.icons.search') }}</option>
                      <option value="scales">{{ $t('storeManagement.icons.scales') }}</option>
                      <option value="sparkle">{{ $t('storeManagement.icons.sparkle') }}</option>
                    </select>
                    <input v-model="item.title" type="text" :placeholder="$t('storeManagement.sectionTitle')" class="h-8 flex-1 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 text-xs text-[var(--text)]" />
                    <button
                      type="button"
                      class="rounded-lg p-1 text-[var(--muted)] hover:text-red-600 cursor-pointer"
                      @click="activeSection.data.items.splice(iIdx, 1)"
                    >
                      <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                  </div>
                  <textarea v-model="item.description" rows="2" :placeholder="$t('storeManagement.sectionDescription')" class="w-full rounded-lg border border-[var(--border)] bg-[var(--card)] p-2 text-xs text-[var(--text)]" />
                </div>
              </div>
            </template>

            <!-- Categories & Catalog Headings -->
            <template v-else-if="activeSection.type === 'categories' || activeSection.type === 'catalog'">
              <p class="rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2.5 text-xs text-[var(--muted)]">
                {{ $t('storeManagement.dynamicCatalogNote') }}
              </p>
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionEyebrow') }}</label>
                <input v-model="activeSection.data.eyebrow" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionTitle') }}</label>
                <input v-model="activeSection.data.title" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
              </div>
              <div v-if="activeSection.type === 'categories'">
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionDescription') }}</label>
                <textarea v-model="activeSection.data.subtitle" rows="2" class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2.5 text-xs text-[var(--text)]" />
              </div>
            </template>

            <!-- About & Inquiry -->
            <template v-else-if="activeSection.type === 'about_inquiry'">
              <div class="grid gap-2 sm:grid-cols-2">
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionEyebrow') }}</label>
                  <input v-model="activeSection.data.eyebrow" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionTitle') }}</label>
                  <input v-model="activeSection.data.title" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                </div>
              </div>
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionDescription') }}</label>
                <textarea v-model="activeSection.data.description" rows="3" class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2.5 text-xs text-[var(--text)]" />
              </div>
              <div class="grid gap-2 sm:grid-cols-2">
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.addressTitle') }}</label>
                  <input v-model="activeSection.data.address_title" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.addressText') }}</label>
                  <input v-model="activeSection.data.address_text" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.hoursTitle') }}</label>
                  <input v-model="activeSection.data.hours_title" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.hoursText') }}</label>
                  <input v-model="activeSection.data.hours_text" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                </div>
              </div>
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.inquiryFormTitle') }}</label>
                <input v-model="activeSection.data.form_title" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
              </div>
              <label class="flex items-center gap-2 text-xs font-bold text-[var(--text)] cursor-pointer">
                <input v-model="activeSection.data.show_inquiry_form" type="checkbox" class="h-4 w-4 accent-[var(--crimson)]" />
                <span>{{ $t('storeManagement.showInquiryForm') }}</span>
              </label>
            </template>

            <!-- Custom CTA -->
            <template v-else-if="activeSection.type === 'custom_cta'">
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionEyebrow') }}</label>
                <input v-model="activeSection.data.eyebrow" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionTitle') }}</label>
                <input v-model="activeSection.data.title" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.sectionDescription') }}</label>
                <textarea v-model="activeSection.data.description" rows="3" class="w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] p-2.5 text-xs text-[var(--text)]" />
              </div>
              <div class="grid gap-2 sm:grid-cols-2">
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.primaryBtnText') }}</label>
                  <input v-model="activeSection.data.button_text" type="text" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.primaryBtnHref') }}</label>
                  <input v-model="activeSection.data.button_href" type="text" dir="ltr" class="h-9 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-xs text-[var(--text)]" />
                </div>
              </div>
            </template>
          </div>
        </div>

        <!-- Layers List (when no section is selected) -->
        <div v-else class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
          <div class="flex items-center justify-between border-b border-[var(--border)] bg-[var(--bg)]/60 px-4 py-2.5">
            <span class="text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.layersTitle') }}</span>
            <span class="text-[11px] font-medium text-[var(--muted)]">{{ $t('storeManagement.dragToReorder') }}</span>
          </div>

          <div class="space-y-2 p-3">
            <div
              v-for="(section, idx) in sections"
              :key="section.id"
              draggable="true"
              class="group flex items-center justify-between gap-2 rounded-xl border bg-[var(--bg)]/70 p-2.5 transition-all hover:border-[var(--crimson)]/50 hover:bg-[var(--card)]"
              :class="[
                !section.is_visible ? 'opacity-55' : '',
                dragOverIdx === idx ? 'border-[var(--crimson)] ring-2 ring-[var(--crimson)]/20' : 'border-[var(--border)]',
              ]"
              @dragstart="onDragStart(idx, $event)"
              @dragover.prevent="onDragOver(idx)"
              @dragleave="onDragLeave(idx)"
              @drop="onDrop(idx)"
              @dragend="onDragEnd"
            >
              <div class="flex items-center gap-2 min-w-0 flex-1">
                <!-- Drag Handle -->
                <span
                  class="flex h-7 w-5 shrink-0 items-center justify-center rounded text-[var(--muted)] group-hover:text-[var(--text)] cursor-grab active:cursor-grabbing"
                  :title="$t('storeManagement.dragToReorder')"
                >
                  <GripVertical class="h-4 w-4" aria-hidden="true" />
                </span>

                <!-- Section Icon -->
                <span
                  class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg"
                  :class="sectionMeta(section.type).badgeClass"
                >
                  <component :is="sectionMeta(section.type).icon" class="h-4 w-4" aria-hidden="true" />
                </span>

                <!-- Label & Smart Summary -->
                <button
                  type="button"
                  class="min-w-0 flex-1 text-start cursor-pointer"
                  @click="selectSection(section.id)"
                >
                  <div class="flex flex-wrap items-center gap-1.5">
                    <span class="truncate text-xs font-bold text-[var(--text)] group-hover:text-[var(--crimson)] transition-colors">
                      {{ sectionLabel(section.type) }}
                    </span>
                    <span
                      v-if="section.is_custom"
                      class="rounded-full bg-[var(--crimson)]/10 px-1.5 py-0.5 text-[10px] font-bold text-[var(--crimson)]"
                    >
                      {{ $t('storeManagement.customBadge') }}
                    </span>
                    <span
                      v-if="!section.is_visible"
                      class="rounded-full bg-slate-500/15 px-1.5 py-0.5 text-[10px] font-bold text-slate-500"
                    >
                      {{ $t('storeManagement.hidden') }}
                    </span>
                  </div>
                  <p class="mt-0.5 truncate text-[11px] text-[var(--muted)]">
                    {{ sectionSummary(section) }}
                  </p>
                </button>
              </div>

              <!-- Quick Actions -->
              <div class="flex items-center gap-1 shrink-0">
                <div class="hidden sm:flex items-center gap-0.5 opacity-0 group-hover:opacity-100 transition-opacity">
                  <button
                    type="button"
                    :disabled="idx === 0"
                    class="rounded-md p-1 text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] disabled:opacity-30 cursor-pointer"
                    :title="$t('storeManagement.moveUp')"
                    @click="moveSection(idx, -1)"
                  >
                    <ArrowUp class="h-3.5 w-3.5" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    :disabled="idx === sections.length - 1"
                    class="rounded-md p-1 text-[var(--muted)] hover:bg-[var(--bg)] hover:text-[var(--text)] disabled:opacity-30 cursor-pointer"
                    :title="$t('storeManagement.moveDown')"
                    @click="moveSection(idx, 1)"
                  >
                    <ArrowDown class="h-3.5 w-3.5" aria-hidden="true" />
                  </button>
                </div>

                <button
                  type="button"
                  class="rounded-lg border border-[var(--border)] bg-[var(--card)] p-1.5 text-[var(--text)] hover:border-[var(--crimson)] cursor-pointer"
                  :title="section.is_visible ? $t('storeManagement.hide') : $t('storeManagement.show')"
                  @click="section.is_visible = !section.is_visible"
                >
                  <Eye v-if="section.is_visible" class="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" />
                  <EyeOff v-else class="h-3.5 w-3.5 text-[var(--muted)]" aria-hidden="true" />
                </button>

                <button
                  type="button"
                  class="rounded-lg border border-[var(--border)] bg-[var(--card)] p-1.5 text-[var(--text)] hover:border-[var(--crimson)] hover:text-[var(--crimson)] cursor-pointer"
                  :title="$t('common.edit')"
                  @click="selectSection(section.id)"
                >
                  <Pencil class="h-3.5 w-3.5" aria-hidden="true" />
                </button>

                <button
                  v-if="section.is_custom"
                  type="button"
                  class="rounded-lg border border-[var(--border)] bg-[var(--card)] p-1.5 text-[var(--muted)] hover:border-red-500/40 hover:text-red-600 cursor-pointer"
                  :title="$t('common.delete')"
                  @click="removeSection(idx)"
                >
                  <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
              </div>
            </div>

            <!-- Quick Add Section Footer Button -->
            <button
              type="button"
              class="mt-1 flex w-full items-center justify-center gap-1.5 rounded-xl border border-dashed border-[var(--border)] py-2.5 text-xs font-bold text-[var(--muted)] transition-colors hover:border-[var(--crimson)] hover:text-[var(--crimson)] cursor-pointer"
              @click="showAddMenu = true"
            >
              <Plus class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ $t('storeManagement.addSection') }}</span>
            </button>
          </div>
        </div>
      </div>

      <!-- Live Canvas Column (8 cols) -->
      <div class="xl:col-span-8">
        <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)] shadow-sm">
          <!-- Browser / Device Chrome Bar -->
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border)] bg-[var(--bg)] px-4 py-2.5">
            <div class="flex items-center gap-3">
              <div class="hidden sm:flex items-center gap-1.5" aria-hidden="true">
                <span class="h-2.5 w-2.5 rounded-full bg-rose-400/80" />
                <span class="h-2.5 w-2.5 rounded-full bg-amber-400/80" />
                <span class="h-2.5 w-2.5 rounded-full bg-emerald-400/80" />
              </div>
              <div class="flex items-center gap-2 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 py-1">
                <span class="h-2 w-2 rounded-full bg-emerald-500" aria-hidden="true" />
                <span class="text-[11px] font-bold text-[var(--text)]">{{ $t('storeManagement.livePreviewTitle') }}</span>
                <span class="hidden md:inline text-[11px] text-[var(--muted)]">· {{ $t('storeManagement.clickSectionToEdit') }}</span>
              </div>
            </div>

            <div class="flex items-center gap-1 rounded-lg border border-[var(--border)] bg-[var(--card)] p-0.5">
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-[11px] font-bold transition-colors cursor-pointer"
                :class="previewMode === 'desktop' ? 'bg-[var(--crimson)] text-white' : 'text-[var(--muted)] hover:text-[var(--text)]'"
                @click="previewMode = 'desktop'"
              >
                <Monitor class="h-3.5 w-3.5" aria-hidden="true" />
                <span>{{ $t('storeManagement.previewDesktop') }}</span>
              </button>
              <button
                type="button"
                class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-[11px] font-bold transition-colors cursor-pointer"
                :class="previewMode === 'mobile' ? 'bg-[var(--crimson)] text-white' : 'text-[var(--muted)] hover:text-[var(--text)]'"
                @click="previewMode = 'mobile'"
              >
                <Smartphone class="h-3.5 w-3.5" aria-hidden="true" />
                <span>{{ $t('storeManagement.previewMobile') }}</span>
              </button>
            </div>
          </div>

          <!-- Canvas Viewport -->
          <div class="max-h-[720px] overflow-y-auto bg-[#F4F1EA] p-4 sm:p-5 text-[#18181B]">
            <div
              class="mx-auto overflow-hidden rounded-xl border border-[#E2DDD0] bg-[#FAF8F4] shadow-md transition-all duration-200"
              :class="previewMode === 'mobile' ? 'max-w-[390px] ring-4 ring-[#162133]/10' : 'w-full'"
            >
              <template v-for="section in visiblePreviewSections" :key="section.id">
                <div
                  class="group relative cursor-pointer border-b border-[#E8E2D5] transition-all hover:ring-2 hover:ring-inset hover:ring-[#9E1B32]/70"
                  :class="selectedId === section.id ? 'ring-2 ring-inset ring-[#9E1B32]' : ''"
                  @click="selectSection(section.id)"
                >
                  <!-- Hover / Selected Section Tag -->
                  <div
                    class="pointer-events-none absolute end-2 top-2 z-10 flex items-center gap-1.5 rounded-full bg-[#162133]/90 px-2.5 py-1 text-[10px] font-bold text-white opacity-0 shadow-sm backdrop-blur-sm transition-opacity group-hover:opacity-100"
                    :class="selectedId === section.id ? '!opacity-100 !bg-[#9E1B32]' : ''"
                  >
                    <Pencil class="h-2.5 w-2.5" aria-hidden="true" />
                    <span>{{ sectionLabel(section.type) }}</span>
                  </div>

                  <!-- Preview: Top Bar -->
                  <div v-if="section.type === 'top_bar'" class="bg-[#162133] px-4 py-2 text-xs text-[#FAF8F4]">
                    <div class="flex items-center justify-between gap-3">
                      <div class="flex flex-wrap items-center gap-3 overflow-hidden">
                        <span v-for="(item, idx) in (section.data?.items || [])" :key="idx" class="inline-flex items-center gap-1.5 whitespace-nowrap">
                          <span class="h-1.5 w-1.5 rounded-full bg-[#C99A3E]" />
                          <span>{{ item.text }}</span>
                        </span>
                      </div>
                      <span v-if="section.data?.phone" dir="ltr" class="font-semibold text-white/95 shrink-0">
                        {{ section.data.phone }}
                      </span>
                    </div>
                  </div>

                  <!-- Preview: Hero -->
                  <div v-else-if="section.type === 'hero'" class="bg-gradient-to-b from-[#FAF8F4] to-[#F3EFE6] p-6 sm:p-7">
                    <div class="grid gap-5" :class="previewMode === 'desktop' ? 'sm:grid-cols-12 items-center' : 'grid-cols-1'">
                      <div :class="previewMode === 'desktop' ? 'sm:col-span-7' : ''">
                        <span v-if="section.data?.badge_text" class="inline-block rounded-full border border-[#C99A3E]/50 bg-white px-3 py-0.5 text-[11px] font-bold text-[#9E1B32]">
                          {{ section.data.badge_text }}
                        </span>
                        <h3 class="mt-2.5 text-xl sm:text-2xl font-bold leading-snug text-[#18181B]">
                          {{ section.data?.title_prefix }}
                          <span class="text-[#9E1B32]">{{ section.data?.title_highlight }}</span>
                          {{ section.data?.title_suffix }}
                        </h3>
                        <p class="mt-2 line-clamp-2 text-xs leading-relaxed text-[#6D6A63]">{{ section.data?.description }}</p>
                        <div class="mt-4 flex flex-wrap gap-2">
                          <span v-if="section.data?.primary_cta_text" class="rounded-lg bg-[#9E1B32] px-4 py-2 text-xs font-bold text-white shadow-sm">
                            {{ section.data.primary_cta_text }}
                          </span>
                          <span v-if="section.data?.secondary_cta_text" class="rounded-lg border border-[#E8E2D5] bg-white px-4 py-2 text-xs font-bold text-[#18181B]">
                            {{ section.data.secondary_cta_text }}
                          </span>
                        </div>
                        <div v-if="Array.isArray(section.data?.stats)" class="mt-5 grid grid-cols-3 gap-3 border-t border-[#E8E2D5] pt-3.5">
                          <div v-for="(st, i) in section.data.stats" :key="i">
                            <p class="text-sm font-bold text-[#9E1B32]">{{ st.value }}</p>
                            <p class="text-[11px] text-[#6D6A63] truncate">{{ st.label }}</p>
                          </div>
                        </div>
                      </div>

                      <!-- Featured Book Card (Real Book Data) -->
                      <div :class="previewMode === 'desktop' ? 'sm:col-span-5' : ''" class="rounded-xl border border-[#E8E2D5] bg-white p-4 shadow-sm">
                        <span class="inline-block rounded bg-[#C99A3E]/15 px-2.5 py-0.5 text-[10px] font-bold text-[#9E1B32]">
                          {{ section.data?.featured_badge_text || $t('storeManagement.heroFeaturedBadge') }}
                        </span>
                        <div class="mt-3 flex items-center gap-3">
                          <img
                            v-if="previewFeaturedBook(section.data)?.image_url"
                            :src="previewFeaturedBook(section.data).image_url"
                            :alt="previewFeaturedTitle(section.data)"
                            class="h-20 w-14 shrink-0 rounded-md object-cover border border-[#E8E2D5]"
                          />
                          <div
                            v-else
                            class="flex h-20 w-14 shrink-0 items-center justify-center rounded-md bg-gradient-to-br from-[#9E1B32] to-[#741223] text-white shadow-inner"
                          >
                            <BookOpen class="h-6 w-6 opacity-90" aria-hidden="true" />
                          </div>
                          <div class="min-w-0 flex-1">
                            <p class="line-clamp-2 text-xs font-bold text-[#18181B]">{{ previewFeaturedTitle(section.data) }}</p>
                            <p class="mt-1 text-[11px] text-[#6D6A63]">{{ previewFeaturedMeta(section.data) }}</p>
                            <p v-if="previewFeaturedBook(section.data)?.price" class="mt-1 text-xs font-bold text-[#9E1B32]">
                              {{ previewFeaturedBook(section.data).price }} {{ $t('common.currency') }}
                            </p>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Preview: Trust Pillars -->
                  <div v-else-if="section.type === 'trust_pillars'" class="bg-white p-5">
                    <div class="grid gap-3" :class="previewMode === 'desktop' ? 'sm:grid-cols-4' : 'grid-cols-2'">
                      <div v-for="(item, pIdx) in (section.data?.items || [])" :key="pIdx" class="rounded-xl border border-[#E8E2D5] bg-[#FAF8F4]/50 p-3">
                        <p class="text-xs font-bold text-[#9E1B32]">{{ item.title }}</p>
                        <p class="mt-1 line-clamp-2 text-[11px] leading-relaxed text-[#6D6A63]">{{ item.description }}</p>
                      </div>
                    </div>
                  </div>

                  <!-- Preview: Categories -->
                  <div v-else-if="section.type === 'categories'" class="p-5 sm:p-6">
                    <span class="text-[11px] font-bold text-[#9E1B32]">{{ section.data?.eyebrow }}</span>
                    <h4 class="mt-0.5 text-base font-bold text-[#18181B]">{{ section.data?.title }}</h4>
                    <p class="mt-0.5 text-xs text-[#6D6A63]">{{ section.data?.subtitle }}</p>
                    <div class="mt-3.5 grid gap-2.5" :class="previewMode === 'desktop' ? 'grid-cols-4' : 'grid-cols-2'">
                      <div
                        v-for="(catName, cIdx) in previewCategories"
                        :key="cIdx"
                        class="flex items-center gap-2 rounded-xl border border-[#E8E2D5] bg-white px-3 py-3 text-xs font-bold text-[#18181B] shadow-2xs"
                      >
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-[#9E1B32]/10 text-[#9E1B32]">
                          <LayoutGrid class="h-3.5 w-3.5" aria-hidden="true" />
                        </span>
                        <span class="truncate">{{ catName }}</span>
                      </div>
                    </div>
                  </div>

                  <!-- Preview: Catalog (Real Books when available) -->
                  <div v-else-if="section.type === 'catalog'" class="bg-white p-5 sm:p-6">
                    <span class="text-[11px] font-bold text-[#9E1B32]">{{ section.data?.eyebrow }}</span>
                    <h4 class="mt-0.5 text-base font-bold text-[#18181B]">{{ section.data?.title }}</h4>
                    <div class="mt-3.5 grid gap-3" :class="previewMode === 'desktop' ? 'grid-cols-4' : 'grid-cols-2'">
                      <div
                        v-for="(book, bIdx) in previewCatalogBooks"
                        :key="book.id || bIdx"
                        class="rounded-xl border border-[#E8E2D5] bg-[#FAF8F4] p-2.5"
                      >
                        <div class="flex h-16 items-center justify-center rounded-lg bg-[#EDE7D9] text-[#9E1B32]">
                          <img
                            v-if="book.image_url"
                            :src="book.image_url"
                            :alt="book.title"
                            class="h-full w-full rounded-lg object-cover"
                          />
                          <BookOpen v-else class="h-5 w-5 opacity-70" aria-hidden="true" />
                        </div>
                        <p class="mt-2 truncate text-[11px] font-bold text-[#18181B]">{{ book.title }}</p>
                        <p v-if="book.price" class="mt-0.5 text-[11px] font-bold text-[#9E1B32]">
                          {{ book.price }} {{ $t('common.currency') }}
                        </p>
                      </div>
                    </div>
                  </div>

                  <!-- Preview: About & Inquiry -->
                  <div v-else-if="section.type === 'about_inquiry'" class="p-5 sm:p-6">
                    <div class="grid gap-4" :class="previewMode === 'desktop' && section.data?.show_inquiry_form !== false ? 'sm:grid-cols-2' : 'grid-cols-1'">
                      <div>
                        <span class="text-[11px] font-bold text-[#9E1B32]">{{ section.data?.eyebrow }}</span>
                        <h4 class="mt-0.5 text-base font-bold text-[#18181B]">{{ section.data?.title }}</h4>
                        <p class="mt-1.5 line-clamp-2 text-xs leading-relaxed text-[#6D6A63]">{{ section.data?.description }}</p>
                        <div class="mt-3 grid grid-cols-2 gap-2.5 text-[11px]">
                          <div class="rounded-xl border border-[#E8E2D5] bg-white p-2.5">
                            <strong class="block text-[#18181B]">{{ section.data?.address_title }}</strong>
                            <p class="mt-0.5 truncate text-[#6D6A63]">{{ section.data?.address_text }}</p>
                          </div>
                          <div class="rounded-xl border border-[#E8E2D5] bg-white p-2.5">
                            <strong class="block text-[#18181B]">{{ section.data?.hours_title }}</strong>
                            <p class="mt-0.5 truncate text-[#6D6A63]">{{ section.data?.hours_text }}</p>
                          </div>
                        </div>
                      </div>
                      <div v-if="section.data?.show_inquiry_form !== false" class="rounded-xl border border-[#E8E2D5] bg-white p-3.5">
                        <p class="text-xs font-bold text-[#18181B]">{{ section.data?.form_title }}</p>
                        <div class="mt-2.5 space-y-2">
                          <div class="h-6 rounded-md bg-[#FAF8F4] border border-[#E8E2D5]" />
                          <div class="h-10 rounded-md bg-[#FAF8F4] border border-[#E8E2D5]" />
                          <div class="h-7 rounded-md bg-[#162133]" />
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Preview: Custom CTA -->
                  <div v-else-if="section.type === 'custom_cta'" class="bg-[#F3EFE6] p-6 text-center">
                    <span class="text-[11px] font-bold text-[#9E1B32]">{{ section.data?.eyebrow }}</span>
                    <h4 class="mt-1 text-lg font-bold text-[#18181B]">{{ section.data?.title }}</h4>
                    <p class="mx-auto mt-1 max-w-md text-xs text-[#6D6A63]">{{ section.data?.description }}</p>
                    <span v-if="section.data?.button_text" class="mt-3.5 inline-block rounded-lg bg-[#9E1B32] px-5 py-2 text-xs font-bold text-white">
                      {{ section.data.button_text }}
                    </span>
                  </div>

                  <!-- Preview: Custom Cards -->
                  <div v-else-if="section.type === 'custom_cards'" class="p-5 sm:p-6">
                    <div class="text-center">
                      <span class="text-[11px] font-bold text-[#9E1B32]">{{ section.data?.eyebrow }}</span>
                      <h4 class="mt-0.5 text-base font-bold text-[#18181B]">{{ section.data?.title }}</h4>
                      <p class="mt-0.5 text-xs text-[#6D6A63]">{{ section.data?.subtitle }}</p>
                    </div>
                    <div class="mt-3.5 grid gap-2.5" :class="previewMode === 'desktop' ? 'sm:grid-cols-3' : 'grid-cols-1'">
                      <div v-for="(card, cIdx) in (section.data?.items || [])" :key="cIdx" class="rounded-xl border border-[#E8E2D5] bg-white p-3">
                        <p class="text-xs font-bold text-[#9E1B32]">{{ card.title }}</p>
                        <p class="mt-1 line-clamp-2 text-[11px] text-[#6D6A63]">{{ card.description }}</p>
                      </div>
                    </div>
                  </div>
                </div>
              </template>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
  ArrowDown,
  ArrowRight,
  ArrowUp,
  BookOpen,
  Check,
  ChevronDown,
  Eye,
  EyeOff,
  GripVertical,
  Info,
  Layers,
  LayoutGrid,
  Megaphone,
  Monitor,
  MousePointerClick,
  Pencil,
  Plus,
  RotateCcw,
  Save,
  ShieldCheck,
  Smartphone,
  Sparkles,
  Trash2,
} from 'lucide-vue-next';
import api from '../../services/api';
import alert from '../../services/alert';

const { t } = useI18n();

const sections = ref([]);
const savedSnapshot = ref('[]');
const loading = ref(false);
const saving = ref(false);
const selectedId = ref(null);
const previewMode = ref('desktop');

const showAddMenu = ref(false);
const addMenuRef = ref(null);

const draggedIdx = ref(null);
const dragOverIdx = ref(null);

const storeBooks = ref([]);
const booksLoading = ref(false);

const activeSection = computed(() =>
  sections.value.find((s) => s.id === selectedId.value) || null
);

const visiblePreviewSections = computed(() =>
  sections.value.filter((s) => s && s.is_visible !== false)
);

const hasUnsavedChanges = computed(() =>
  JSON.stringify(sections.value) !== savedSnapshot.value
);

const SECTION_META_MAP = {
  top_bar: { icon: Megaphone, badgeClass: 'bg-slate-500/10 text-slate-600' },
  hero: { icon: Sparkles, badgeClass: 'bg-rose-500/10 text-rose-600' },
  trust_pillars: { icon: ShieldCheck, badgeClass: 'bg-emerald-500/10 text-emerald-600' },
  categories: { icon: LayoutGrid, badgeClass: 'bg-indigo-500/10 text-indigo-600' },
  catalog: { icon: BookOpen, badgeClass: 'bg-amber-500/10 text-amber-600' },
  about_inquiry: { icon: Info, badgeClass: 'bg-sky-500/10 text-sky-600' },
  custom_cta: { icon: MousePointerClick, badgeClass: 'bg-rose-500/10 text-rose-600' },
  custom_cards: { icon: Layers, badgeClass: 'bg-amber-500/10 text-amber-600' },
};

const sectionMeta = (type) => SECTION_META_MAP[type] || { icon: Layers, badgeClass: 'bg-slate-500/10 text-slate-600' };

const sectionLabel = (type) => t(`storeManagement.sectionTypes.${type}`);

const sectionSummary = (section) => {
  const d = section.data || {};
  if (d.title) return d.title;
  if (d.title_prefix) return `${d.title_prefix} ${d.title_highlight || ''}`.trim();
  if (d.eyebrow) return d.eyebrow;
  const count = Array.isArray(d.items) ? d.items.length : 0;
  return t('storeManagement.itemsCount', { count });
};

const selectSection = (id) => {
  selectedId.value = id;
  const target = sections.value.find((s) => s.id === id);
  if (!target) return;
  if (target.type === 'top_bar' && !Array.isArray(target.data.items)) {
    target.data.items = [];
  }
  if (target.type === 'hero') {
    target.data.stats = Array.isArray(target.data.stats) ? target.data.stats : [];
    target.data.featured_book_ids = Array.isArray(target.data.featured_book_ids) ? target.data.featured_book_ids : [];
  }
  if ((target.type === 'trust_pillars' || target.type === 'custom_cards') && !Array.isArray(target.data.items)) {
    target.data.items = [];
  }
};

const isFeaturedBookSelected = (bookId) => {
  const ids = activeSection.value?.data?.featured_book_ids || [];
  return ids.some((id) => String(id) === String(bookId));
};

const toggleFeaturedBook = (bookId) => {
  if (!activeSection.value) return;
  const current = Array.isArray(activeSection.value.data.featured_book_ids)
    ? [...activeSection.value.data.featured_book_ids]
    : [];
  const existsIdx = current.findIndex((id) => String(id) === String(bookId));
  if (existsIdx >= 0) {
    current.splice(existsIdx, 1);
  } else if (current.length < 3) {
    current.push(bookId);
  }
  activeSection.value.data.featured_book_ids = current;
};

const previewFeaturedBook = (heroData) => {
  const ids = Array.isArray(heroData?.featured_book_ids) ? heroData.featured_book_ids : [];
  if (ids.length > 0) {
    const match = storeBooks.value.find((b) => String(b.id) === String(ids[0]));
    if (match) return match;
  }
  return storeBooks.value[0] || null;
};

const previewFeaturedTitle = (heroData) => {
  return previewFeaturedBook(heroData)?.title || t('storeManagement.defaultFeaturedBook');
};

const previewFeaturedMeta = (heroData) => {
  const ids = Array.isArray(heroData?.featured_book_ids) ? heroData.featured_book_ids : [];
  return ids.length > 0
    ? t('storeManagement.selectedCount', { count: ids.length })
    : t('storeManagement.latestThreeAuto');
};

const previewCategories = computed(() => {
  const names = [...new Set(storeBooks.value.map((b) => b.category_name || b.category?.name).filter(Boolean))].slice(0, 4);
  if (names.length > 0) return names;
  return Array.from({ length: 4 }, () => t('storeManagement.catalogCategoryPlaceholder'));
});

const previewCatalogBooks = computed(() => {
  if (storeBooks.value.length > 0) return storeBooks.value.slice(0, 4);
  return Array.from({ length: 4 }, (_, i) => ({
    id: `placeholder-${i}`,
    title: t('storeManagement.catalogBookPlaceholder'),
    price: null,
    image_url: null,
  }));
});

const loadSections = async () => {
  loading.value = true;
  try {
    const res = await api.get('/store/settings/sections');
    const list = Array.isArray(res?.data?.data) ? res.data.data : [];
    sections.value = list;
    savedSnapshot.value = JSON.stringify(list);
  } catch {
    sections.value = [];
  } finally {
    loading.value = false;
  }
};

const loadBooks = async () => {
  booksLoading.value = true;
  try {
    const res = await api.get('/store/books');
    storeBooks.value = Array.isArray(res?.data?.data) ? res.data.data : [];
  } catch {
    storeBooks.value = [];
  } finally {
    booksLoading.value = false;
  }
};

const moveSection = (idx, delta) => {
  const target = idx + delta;
  if (target < 0 || target >= sections.value.length) return;
  const list = [...sections.value];
  const [item] = list.splice(idx, 1);
  list.splice(target, 0, item);
  sections.value = list;
};

const onDragStart = (idx, event) => {
  draggedIdx.value = idx;
  if (event?.dataTransfer) {
    event.dataTransfer.effectAllowed = 'move';
  }
};

const onDragOver = (idx) => {
  if (draggedIdx.value === null || draggedIdx.value === idx) return;
  dragOverIdx.value = idx;
};

const onDragLeave = (idx) => {
  if (dragOverIdx.value === idx) {
    dragOverIdx.value = null;
  }
};

const onDrop = (idx) => {
  if (draggedIdx.value === null || draggedIdx.value === idx) {
    dragOverIdx.value = null;
    return;
  }
  const list = [...sections.value];
  const [moved] = list.splice(draggedIdx.value, 1);
  list.splice(idx, 0, moved);
  sections.value = list;
  draggedIdx.value = null;
  dragOverIdx.value = null;
};

const onDragEnd = () => {
  draggedIdx.value = null;
  dragOverIdx.value = null;
};

const handleAddCustomSection = (type) => {
  showAddMenu.value = false;
  addCustomSection(type);
};

const addCustomSection = (type) => {
  const id = `${type}_${Date.now()}`;
  const data = type === 'custom_cta'
    ? {
        eyebrow: t('storeManagement.customBadge'),
        title: t('storeManagement.defaultCtaTitle'),
        description: '',
        button_text: t('storeManagement.defaultCtaButton'),
        button_href: '#catalog',
      }
    : {
        eyebrow: t('storeManagement.customBadge'),
        title: t('storeManagement.defaultCardsTitle'),
        subtitle: '',
        items: [{ icon: 'sparkle', title: t('storeManagement.defaultCardItemTitle'), description: '' }],
      };

  sections.value.push({ id, type, is_visible: true, is_custom: true, data });
  selectSection(id);
};

const removeSection = (idx) => {
  const removed = sections.value[idx];
  if (removed && selectedId.value === removed.id) {
    selectedId.value = null;
  }
  sections.value.splice(idx, 1);
};

const discardChanges = () => {
  sections.value = JSON.parse(savedSnapshot.value);
  selectedId.value = null;
};

const saveAllSections = async () => {
  saving.value = true;
  try {
    const res = await api.put('/store/settings/sections', { sections: sections.value });
    const list = Array.isArray(res?.data?.data) ? res.data.data : sections.value;
    sections.value = list;
    savedSnapshot.value = JSON.stringify(list);
    alert.success({ title: t('common.successSave') });
  } catch {
    alert.error({ title: t('common.validationError') });
  } finally {
    saving.value = false;
  }
};

const handleClickOutside = (event) => {
  if (showAddMenu.value && addMenuRef.value && !addMenuRef.value.contains(event.target)) {
    showAddMenu.value = false;
  }
};

onMounted(() => {
  loadSections();
  loadBooks();
  document.addEventListener('click', handleClickOutside);
});

onBeforeUnmount(() => {
  document.removeEventListener('click', handleClickOutside);
});
</script>
