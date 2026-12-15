<template>
  <div class="space-y-4">
    <div class="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--card)]">
      <FilterToolbar
        v-model:search="filters.search"
        :search-placeholder="$t('common.searchPlaceholder')"
        :active-filters-count="activeFiltersCount"
        @search="debouncedLoad"
        @apply="loadRemittances(1)"
        @reset="resetFilters"
      >
        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">{{ $t('storeManagement.shippingCompany') }}</label>
          <select
            v-model="filters.shipping_company_id"
            class="h-11 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
          >
            <option value="">{{ $t('storeManagement.allShippingCompanies') }}</option>
            <option v-for="c in companies" :key="c.id" :value="c.id">{{ c.name }}</option>
          </select>
        </div>

        <div>
          <label class="mb-1.5 block text-xs font-bold text-[var(--muted)]">{{ $t('common.status') }}</label>
          <select
            v-model="filters.status"
            class="h-11 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] outline-none focus:border-[var(--crimson)]"
          >
            <option value="">{{ $t('storeManagement.allStatuses') }}</option>
            <option value="posted">{{ $t('storeManagement.remittanceStatuses.posted') }}</option>
            <option value="reversed">{{ $t('storeManagement.remittanceStatuses.reversed') }}</option>
          </select>
        </div>

        <template #actions>
          <button
            type="button"
            class="inline-flex h-11 items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3.5 text-xs font-bold text-[var(--text)] hover:bg-[var(--card)] cursor-pointer"
            @click="loadRemittances(meta.current_page)"
          >
            <RefreshCw class="h-3.5 w-3.5" aria-hidden="true" />
            <span>{{ $t('common.refresh') }}</span>
          </button>
          <button
            type="button"
            class="inline-flex h-11 items-center gap-2 rounded-xl bg-[var(--crimson)] px-4 text-xs font-bold text-white shadow-sm hover:bg-[var(--crimson-hover)] cursor-pointer"
            @click="openCreateModal"
          >
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>{{ $t('storeManagement.newRemittance') }}</span>
          </button>
        </template>
      </FilterToolbar>

      <div class="overflow-x-auto">
        <table class="w-full text-start text-sm">
          <thead class="border-b border-[var(--border)] bg-[var(--bg)] text-xs font-bold text-[var(--muted)]">
            <tr>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.remittanceNumber') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.shippingCompany') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.receivingAccount') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.remittanceDate') }}</th>
              <th class="px-5 py-3.5 text-center">{{ $t('storeManagement.ordersCount') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.netReceived') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.totalDeductions') }}</th>
              <th class="px-5 py-3.5 text-start">{{ $t('storeManagement.grossSettled') }}</th>
              <th class="px-5 py-3.5 text-center">{{ $t('common.status') }}</th>
              <th class="px-5 py-3.5 text-end">{{ $t('common.actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[var(--border)]">
            <tr v-if="loading">
              <td colspan="10" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.loading') }}</td>
            </tr>
            <tr v-else-if="remittances.length === 0">
              <td colspan="10" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.noData') }}</td>
            </tr>
            <tr v-for="rem in remittances" v-else :key="rem.id" class="hover:bg-[var(--bg)]/60">
              <td class="px-5 py-3.5 whitespace-nowrap">
                <button
                  type="button"
                  class="font-mono text-xs font-extrabold text-[var(--text)] hover:text-[var(--crimson)] hover:underline cursor-pointer"
                  @click="openDetailDrawer(rem.id)"
                >
                  <span dir="ltr">{{ rem.remittance_number }}</span>
                </button>
              </td>
              <td class="px-5 py-3.5 font-semibold text-[var(--text)]">{{ rem.shipping_company?.name || '—' }}</td>
              <td class="px-5 py-3.5 text-[var(--muted)]">{{ rem.payment_method?.name || '—' }}</td>
              <td class="px-5 py-3.5 text-xs text-[var(--muted)] whitespace-nowrap">{{ rem.remittance_date }}</td>
              <td class="px-5 py-3.5 text-center font-semibold tabular-nums">{{ rem.items_count }}</td>
              <td class="px-5 py-3.5 font-bold text-emerald-600 tabular-nums">{{ formatMoney(rem.net_received_amount) }}</td>
              <td class="px-5 py-3.5 font-semibold text-amber-600 tabular-nums">{{ formatMoney(rem.total_deductions_amount) }}</td>
              <td class="px-5 py-3.5 font-extrabold text-[var(--text)] tabular-nums">{{ formatMoney(rem.gross_settled_amount) }}</td>
              <td class="px-5 py-3.5 text-center">
                <span
                  class="inline-flex rounded-full px-2.5 py-1 text-xs font-bold"
                  :class="rem.status === 'posted' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-red-500/10 text-red-600'"
                >
                  {{ $t(`storeManagement.remittanceStatuses.${rem.status}`) }}
                </span>
              </td>
              <td class="px-5 py-3.5 text-end">
                <button
                  type="button"
                  class="inline-flex items-center gap-1.5 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-3 py-1.5 text-xs font-bold text-[var(--text)] hover:border-[var(--crimson)] hover:text-[var(--crimson)] cursor-pointer"
                  @click="openDetailDrawer(rem.id)"
                >
                  <Eye class="h-3.5 w-3.5" aria-hidden="true" />
                  <span>{{ $t('storeManagement.viewDetails') }}</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="meta.last_page > 1" class="flex items-center justify-between border-t border-[var(--border)] px-5 py-3 text-xs text-[var(--muted)]">
        <span>{{ $t('common.page') }} {{ meta.current_page }} / {{ meta.last_page }} ({{ meta.total }})</span>
        <div class="flex items-center gap-2">
          <button
            type="button"
            :disabled="meta.current_page <= 1"
            class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold disabled:opacity-40 cursor-pointer"
            @click="loadRemittances(meta.current_page - 1)"
          >
            {{ $t('common.previous') }}
          </button>
          <button
            type="button"
            :disabled="meta.current_page >= meta.last_page"
            class="rounded-lg border border-[var(--border)] px-3 py-1.5 font-bold disabled:opacity-40 cursor-pointer"
            @click="loadRemittances(meta.current_page + 1)"
          >
            {{ $t('common.next') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Create Multi-Order Remittance Modal -->
    <AppModal
      :open="createModal.open"
      :title="$t('storeManagement.newRemittance')"
      max-width="max-w-4xl"
      @close="createModal.open = false"
    >
      <form class="space-y-4" @submit.prevent="submitRemittance">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.shippingCompany') }}</label>
            <select
              v-model="form.shipping_company_id"
              required
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
              @change="loadEligibleOrders"
            >
              <option value="">{{ $t('storeManagement.selectShippingCompany') }}</option>
              <option v-for="c in activeCompanies" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.receivingAccount') }}</label>
            <select
              v-model="form.payment_method_id"
              required
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            >
              <option value="">{{ $t('storeManagement.selectReceivingAccount') }}</option>
              <option v-for="pm in paymentMethods" :key="pm.id" :value="pm.id">{{ pm.name }}</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.remittanceDate') }}</label>
            <input
              v-model="form.remittance_date"
              type="date"
              required
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.referenceNumber') }}</label>
            <input
              v-model="form.reference_number"
              type="text"
              dir="ltr"
              class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
            />
          </div>
        </div>

        <!-- Eligible Orders Table -->
        <div class="space-y-2">
          <div class="flex items-center justify-between">
            <h3 class="text-xs font-extrabold text-[var(--text)]">{{ $t('storeManagement.eligibleOrders') }}</h3>
            <button
              v-if="eligibleOrders.length > 0"
              type="button"
              class="text-xs font-bold text-[var(--crimson)] hover:underline cursor-pointer"
              @click="fillAllRemaining"
            >
              {{ $t('storeManagement.autoFillRemaining') }}
            </button>
          </div>

          <div v-if="loadingEligible" class="py-6 text-center text-xs text-[var(--muted)]">{{ $t('common.loading') }}</div>
          <div v-else-if="eligibleOrders.length === 0" class="rounded-xl border border-[var(--border)] bg-[var(--bg)] py-6 text-center text-xs text-[var(--muted)]">
            {{ $t('storeManagement.noEligibleOrders') }}
          </div>
          <div v-else class="max-h-64 overflow-y-auto rounded-xl border border-[var(--border)]">
            <table class="w-full text-start text-xs">
              <thead class="border-b border-[var(--border)] bg-[var(--bg)] font-bold text-[var(--muted)]">
                <tr>
                  <th class="px-3 py-2 text-center">#</th>
                  <th class="px-3 py-2 text-start">{{ $t('storeManagement.orderDetailsTitle', { number: '' }) }}</th>
                  <th class="px-3 py-2 text-start">{{ $t('storeManagement.remainingBalance') }}</th>
                  <th class="px-3 py-2 text-start">{{ $t('storeManagement.receivedAmount') }}</th>
                  <th class="px-3 py-2 text-start">{{ $t('storeManagement.deductedAmount') }}</th>
                  <th class="px-3 py-2 text-center">{{ $t('storeManagement.flagReconciliation') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border)]">
                <tr v-for="row in eligibleOrders" :key="row.id">
                  <td class="px-3 py-2 text-center">
                    <input v-model="row.selected" type="checkbox" class="h-4 w-4 accent-[var(--crimson)]" @change="onOrderToggle(row)" />
                  </td>
                  <td class="px-3 py-2">
                    <div class="font-mono font-bold text-[var(--text)]" dir="ltr">{{ row.order_number }}</div>
                    <div class="text-[11px] text-[var(--muted)]">{{ row.customer_name }}</div>
                  </td>
                  <td class="px-3 py-2 font-bold tabular-nums">{{ formatMoney(row.remaining_balance) }}</td>
                  <td class="px-3 py-2">
                    <input
                      v-model.number="row.received_amount"
                      type="number"
                      step="0.01"
                      min="0"
                      :max="row.remaining_balance"
                      :disabled="!row.selected"
                      dir="ltr"
                      class="h-8 w-24 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-2 text-xs disabled:opacity-40"
                    />
                  </td>
                  <td class="px-3 py-2">
                    <input
                      v-model.number="row.deducted_amount"
                      type="number"
                      step="0.01"
                      min="0"
                      :max="row.remaining_balance"
                      :disabled="!row.selected"
                      dir="ltr"
                      class="h-8 w-24 rounded-lg border border-[var(--border)] bg-[var(--bg)] px-2 text-xs disabled:opacity-40"
                    />
                  </td>
                  <td class="px-3 py-2 text-center">
                    <input v-model="row.flag_reconciliation" type="checkbox" :disabled="!row.selected" class="h-4 w-4 accent-[var(--crimson)]" />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Approved Deductions Breakdown -->
        <div class="space-y-2 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3">
          <div class="flex items-center justify-between">
            <h3 class="text-xs font-extrabold text-[var(--text)]">{{ $t('storeManagement.deductionsSection') }}</h3>
            <button
              type="button"
              class="inline-flex items-center gap-1 rounded-lg border border-[var(--border)] bg-[var(--card)] px-2.5 py-1 text-xs font-bold text-[var(--text)] hover:border-[var(--crimson)] cursor-pointer"
              @click="addDeductionRow"
            >
              <Plus class="h-3.5 w-3.5" aria-hidden="true" />
              <span>{{ $t('storeManagement.addDeduction') }}</span>
            </button>
          </div>

          <div v-for="(ded, idx) in form.deductions" :key="idx" class="grid gap-2 sm:grid-cols-12 items-center">
            <div class="sm:col-span-3">
              <select
                v-model="ded.reason"
                class="h-9 w-full rounded-lg border border-[var(--border)] bg-[var(--card)] px-2 text-xs text-[var(--text)]"
              >
                <option value="cod_commission">{{ $t('storeManagement.deductionReasons.cod_commission') }}</option>
                <option value="shipping_fee">{{ $t('storeManagement.deductionReasons.shipping_fee') }}</option>
                <option value="return_fee">{{ $t('storeManagement.deductionReasons.return_fee') }}</option>
                <option value="other">{{ $t('storeManagement.deductionReasons.other') }}</option>
              </select>
            </div>
            <div class="sm:col-span-3">
              <input
                v-model.number="ded.amount"
                type="number"
                step="0.01"
                min="0.01"
                dir="ltr"
                :placeholder="$t('storeManagement.deductionAmount')"
                class="h-9 w-full rounded-lg border border-[var(--border)] bg-[var(--card)] px-2 text-xs text-[var(--text)]"
              />
            </div>
            <div class="sm:col-span-5">
              <input
                v-model="ded.description"
                type="text"
                :placeholder="$t('storeManagement.deductionDescription')"
                class="h-9 w-full rounded-lg border border-[var(--border)] bg-[var(--card)] px-2 text-xs text-[var(--text)]"
              />
            </div>
            <div class="sm:col-span-1 text-end">
              <button type="button" class="text-red-500 hover:text-red-700 cursor-pointer" @click="form.deductions.splice(idx, 1)">
                <Trash2 class="h-4 w-4" aria-hidden="true" />
              </button>
            </div>
          </div>
        </div>

        <!-- Totals Summary -->
        <div class="grid gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3 text-xs sm:grid-cols-3">
          <div>
            <span class="block text-[var(--muted)]">{{ $t('storeManagement.netReceived') }}</span>
            <strong class="text-sm text-emerald-600 tabular-nums">{{ formatMoney(computedTotals.received) }} {{ $t('common.currency') }}</strong>
          </div>
          <div>
            <span class="block text-[var(--muted)]">{{ $t('storeManagement.totalDeductions') }}</span>
            <strong class="text-sm text-amber-600 tabular-nums">{{ formatMoney(computedTotals.deducted) }} {{ $t('common.currency') }}</strong>
          </div>
          <div>
            <span class="block text-[var(--muted)]">{{ $t('storeManagement.grossSettled') }}</span>
            <strong class="text-sm text-[var(--crimson)] tabular-nums">{{ formatMoney(computedTotals.gross) }} {{ $t('common.currency') }}</strong>
          </div>
        </div>

        <div>
          <label class="mb-1 block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.notesOptionalLabel') }}</label>
          <input
            v-model="form.notes"
            type="text"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)] focus:border-[var(--crimson)] focus:outline-none"
          />
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button
            type="button"
            class="h-10 rounded-xl border border-[var(--border)] px-4 text-sm font-bold text-[var(--text)] cursor-pointer"
            @click="createModal.open = false"
          >
            {{ $t('common.cancel') }}
          </button>
          <button
            type="submit"
            :disabled="submitting"
            class="h-10 rounded-xl bg-[var(--crimson)] px-5 text-sm font-bold text-white hover:bg-[var(--crimson-hover)] disabled:opacity-50 cursor-pointer"
          >
            {{ submitting ? $t('common.saving') : $t('common.save') }}
          </button>
        </div>
      </form>
    </AppModal>

    <!-- Remittance Details Drawer -->
    <AppDrawer
      :open="detailDrawer.open"
      :title="detailDrawer.data ? `${$t('storeManagement.remittanceDetails')} — ${detailDrawer.data.remittance_number}` : $t('storeManagement.remittanceDetails')"
      side="end"
      width-class="max-w-2xl"
      @close="detailDrawer.open = false"
    >
      <div v-if="detailDrawer.loading" class="py-12 text-center text-sm text-[var(--muted)]">{{ $t('common.loading') }}</div>
      <div v-else-if="detailDrawer.data" class="space-y-5 text-sm">
        <div class="grid gap-3 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-4 sm:grid-cols-2">
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.shippingCompany') }}</span>
            <strong class="text-[var(--text)]">{{ detailDrawer.data.shipping_company?.name }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.receivingAccount') }}</span>
            <strong class="text-[var(--text)]">{{ detailDrawer.data.payment_method?.name }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.remittanceDate') }}</span>
            <strong class="text-[var(--text)]">{{ detailDrawer.data.remittance_date }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.referenceNumber') }}</span>
            <strong class="font-mono text-[var(--text)]" dir="ltr">{{ detailDrawer.data.reference_number || '—' }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.netReceived') }}</span>
            <strong class="text-emerald-600 tabular-nums">{{ formatMoney(detailDrawer.data.net_received_amount) }} {{ $t('common.currency') }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.totalDeductions') }}</span>
            <strong class="text-amber-600 tabular-nums">{{ formatMoney(detailDrawer.data.total_deductions_amount) }} {{ $t('common.currency') }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.grossSettled') }}</span>
            <strong class="text-[var(--crimson)] tabular-nums">{{ formatMoney(detailDrawer.data.gross_settled_amount) }} {{ $t('common.currency') }}</strong>
          </div>
          <div>
            <span class="block text-xs text-[var(--muted)]">{{ $t('storeManagement.recordedBy') }}</span>
            <strong class="text-[var(--text)]">{{ detailDrawer.data.created_by_name || '—' }}</strong>
          </div>
        </div>

        <!-- Settled Orders -->
        <div>
          <h3 class="mb-2 text-xs font-extrabold text-[var(--text)]">{{ $t('storeManagement.ordersTab') }}</h3>
          <div class="overflow-hidden rounded-xl border border-[var(--border)]">
            <table class="w-full text-start text-xs">
              <thead class="border-b border-[var(--border)] bg-[var(--bg)] font-bold text-[var(--muted)]">
                <tr>
                  <th class="px-3 py-2 text-start">{{ $t('storeManagement.orderDetailsTitle', { number: '' }) }}</th>
                  <th class="px-3 py-2 text-start">{{ $t('storeManagement.receivedAmount') }}</th>
                  <th class="px-3 py-2 text-start">{{ $t('storeManagement.deductedAmount') }}</th>
                  <th class="px-3 py-2 text-end">{{ $t('storeManagement.settledAmount') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border)]">
                <tr v-for="item in detailDrawer.data.items" :key="item.id">
                  <td class="px-3 py-2 font-mono font-bold text-[var(--text)]" dir="ltr">{{ item.order_number }}</td>
                  <td class="px-3 py-2 text-emerald-600 tabular-nums">{{ formatMoney(item.received_amount) }}</td>
                  <td class="px-3 py-2 text-amber-600 tabular-nums">{{ formatMoney(item.deducted_amount) }}</td>
                  <td class="px-3 py-2 text-end font-bold tabular-nums">{{ formatMoney(item.settled_amount) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Deductions -->
        <div v-if="detailDrawer.data.deductions?.length">
          <h3 class="mb-2 text-xs font-extrabold text-[var(--text)]">{{ $t('storeManagement.deductionsSection') }}</h3>
          <div class="space-y-1.5 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3 text-xs">
            <div v-for="ded in detailDrawer.data.deductions" :key="ded.id" class="flex items-center justify-between">
              <span>{{ $t(`storeManagement.deductionReasons.${ded.reason}`) }} <template v-if="ded.description">— {{ ded.description }}</template></span>
              <strong class="text-amber-600 tabular-nums">{{ formatMoney(ded.amount) }} {{ $t('common.currency') }}</strong>
            </div>
          </div>
        </div>

        <!-- Journal Entries -->
        <div v-if="detailDrawer.data.journal_entries?.length">
          <h3 class="mb-2 text-xs font-extrabold text-[var(--text)]">{{ $t('storeManagement.linkedJournalEntries') }}</h3>
          <div class="space-y-1.5 rounded-xl border border-[var(--border)] bg-[var(--bg)] p-3 text-xs">
            <div v-for="je in detailDrawer.data.journal_entries" :key="je.id" class="flex items-center justify-between">
              <span class="font-mono font-bold text-[var(--text)]" dir="ltr">{{ je.entry_number }}</span>
              <span class="text-[var(--muted)]">{{ je.entry_date }} · {{ je.source_sub_type }}</span>
            </div>
          </div>
        </div>

        <!-- Reverse Action -->
        <div v-if="detailDrawer.data.status === 'posted'" class="space-y-2 border-t border-[var(--border)] pt-4">
          <label class="block text-xs font-bold text-[var(--text)]">{{ $t('storeManagement.reversalReason') }}</label>
          <input
            v-model="reversalReason"
            type="text"
            :placeholder="$t('storeManagement.reversalReasonPlaceholder')"
            class="h-10 w-full rounded-xl border border-[var(--border)] bg-[var(--bg)] px-3 text-sm text-[var(--text)]"
          />
          <button
            type="button"
            :disabled="reversing"
            class="h-10 w-full rounded-xl border border-red-300 bg-red-500/10 text-xs font-bold text-red-700 hover:bg-red-500/20 disabled:opacity-50 cursor-pointer"
            @click="reverseRemittance"
          >
            {{ $t('storeManagement.reverseRemittance') }}
          </button>
        </div>
      </div>
    </AppDrawer>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Eye, Plus, RefreshCw, Trash2 } from 'lucide-vue-next';
import api from '../../services/api';
import alert from '../../services/alert';
import FilterToolbar from '../ui/FilterToolbar.vue';
import AppModal from '../ui/AppModal.vue';
import AppDrawer from '../ui/AppDrawer.vue';

const { t } = useI18n();
const emit = defineEmits(['updated']);

const remittances = ref([]);
const companies = ref([]);
const paymentMethods = ref([]);
const loading = ref(false);
const submitting = ref(false);
const reversing = ref(false);
const loadingEligible = ref(false);
const eligibleOrders = ref([]);
const reversalReason = ref('');

const filters = reactive({ search: '', shipping_company_id: '', status: '' });
const activeFiltersCount = computed(() => (filters.shipping_company_id ? 1 : 0) + (filters.status ? 1 : 0));
const meta = reactive({ current_page: 1, last_page: 1, total: 0 });

const createModal = reactive({ open: false });
const detailDrawer = reactive({ open: false, loading: false, data: null });

const form = reactive({
  shipping_company_id: '',
  payment_method_id: '',
  remittance_date: new Date().toISOString().slice(0, 10),
  reference_number: '',
  notes: '',
  deductions: [],
});

const activeCompanies = computed(() => companies.value.filter((c) => c.is_active));

const computedTotals = computed(() => {
  let received = 0;
  let deducted = 0;
  for (const row of eligibleOrders.value) {
    if (!row.selected) continue;
    received += Number(row.received_amount || 0);
    deducted += Number(row.deducted_amount || 0);
  }
  return {
    received,
    deducted,
    gross: received + deducted,
  };
});

let searchTimer = null;

function formatMoney(val) {
  return Number(val || 0).toFixed(2);
}

const debouncedLoad = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => loadRemittances(1), 300);
};

function resetFilters() {
  filters.search = '';
  filters.shipping_company_id = '';
  filters.status = '';
  loadRemittances(1);
}

async function loadRemittances(page = 1) {
  loading.value = true;
  try {
    const { data } = await api.get('/shipping-remittances', {
      params: {
        page,
        per_page: 15,
        search: filters.search || undefined,
        shipping_company_id: filters.shipping_company_id || undefined,
        status: filters.status || undefined,
      },
    });
    remittances.value = data.data || [];
    Object.assign(meta, data.meta || { current_page: 1, last_page: 1, total: 0 });
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    loading.value = false;
  }
}

async function loadLookups() {
  try {
    const [compRes, pmRes] = await Promise.all([
      api.get('/shipping-companies', { params: { per_page: 100 } }),
      api.get('/payment-methods'),
    ]);
    companies.value = compRes.data?.data || [];
    const pms = pmRes.data?.data || [];
    paymentMethods.value = pms.filter((pm) => pm.is_active && pm.account_id);
  } catch {
    companies.value = [];
    paymentMethods.value = [];
  }
}

function openCreateModal() {
  form.shipping_company_id = '';
  form.payment_method_id = paymentMethods.value[0]?.id || '';
  form.remittance_date = new Date().toISOString().slice(0, 10);
  form.reference_number = '';
  form.notes = '';
  form.deductions = [];
  eligibleOrders.value = [];
  createModal.open = true;
}

async function loadEligibleOrders() {
  if (!form.shipping_company_id) {
    eligibleOrders.value = [];
    return;
  }
  loadingEligible.value = true;
  try {
    const { data } = await api.get('/shipping-remittances/eligible-orders', {
      params: { shipping_company_id: form.shipping_company_id },
    });
    eligibleOrders.value = (data.data || []).map((o) => ({
      ...o,
      selected: false,
      received_amount: 0,
      deducted_amount: 0,
      flag_reconciliation: false,
    }));
  } catch {
    eligibleOrders.value = [];
  } finally {
    loadingEligible.value = false;
  }
}

function onOrderToggle(row) {
  if (row.selected && Number(row.received_amount) === 0 && Number(row.deducted_amount) === 0) {
    row.received_amount = Number(row.remaining_balance);
  }
  if (!row.selected) {
    row.received_amount = 0;
    row.deducted_amount = 0;
    row.flag_reconciliation = false;
  }
}

function fillAllRemaining() {
  for (const row of eligibleOrders.value) {
    row.selected = true;
    row.received_amount = Number(row.remaining_balance);
    row.deducted_amount = 0;
  }
}

function addDeductionRow() {
  form.deductions.push({
    reason: 'cod_commission',
    amount: '',
    description: '',
    is_approved: true,
  });
}

async function submitRemittance() {
  const selectedItems = eligibleOrders.value
    .filter((r) => r.selected)
    .map((r) => ({
      store_order_id: r.id,
      received_amount: Number(r.received_amount || 0),
      deducted_amount: Number(r.deducted_amount || 0),
      flag_reconciliation: Boolean(r.flag_reconciliation),
    }));

  if (selectedItems.length === 0) {
    alert.error({ title: t('common.validationError') });
    return;
  }

  submitting.value = true;
  try {
    await api.post('/shipping-remittances', {
      shipping_company_id: Number(form.shipping_company_id),
      payment_method_id: Number(form.payment_method_id),
      remittance_date: form.remittance_date,
      reference_number: form.reference_number || null,
      notes: form.notes || null,
      idempotency_key: `rem-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
      items: selectedItems,
      deductions: form.deductions.filter((d) => Number(d.amount) > 0),
    });
    alert.success({ title: t('common.successSave') });
    createModal.open = false;
    await loadRemittances(1);
    emit('updated');
  } catch (err) {
    const errors = err.response?.data?.errors;
    const msg = errors ? Object.values(errors)[0]?.[0] : err.response?.data?.message;
    alert.error({ title: t('common.errorTitle'), text: msg || '' });
  } finally {
    submitting.value = false;
  }
}

async function openDetailDrawer(id) {
  detailDrawer.open = true;
  detailDrawer.loading = true;
  detailDrawer.data = null;
  reversalReason.value = '';
  try {
    const { data } = await api.get(`/shipping-remittances/${id}`);
    detailDrawer.data = data.data;
  } catch {
    alert.error({ title: t('common.errorTitle') });
  } finally {
    detailDrawer.loading = false;
  }
}

async function reverseRemittance() {
  if (!detailDrawer.data) return;
  const confirmed = await alert.confirm({
    title: t('storeManagement.reverseRemittance'),
    text: t('storeManagement.confirmReverseRemittance'),
  });
  if (!confirmed) return;

  reversing.value = true;
  try {
    const { data } = await api.post(`/shipping-remittances/${detailDrawer.data.id}/reverse`, {
      reason: reversalReason.value || null,
    });
    detailDrawer.data = data.data;
    alert.success({ title: t('common.successSave') });
    await loadRemittances(meta.current_page);
    emit('updated');
  } catch (err) {
    alert.error({ title: t('common.errorTitle'), text: err.response?.data?.message || '' });
  } finally {
    reversing.value = false;
  }
}

onMounted(() => {
  loadRemittances(1);
  loadLookups();
});
</script>
