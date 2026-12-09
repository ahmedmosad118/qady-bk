import { describe, it, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

global.window = global.window || {
  APP_BASE_URL: 'http://localhost',
  addEventListener() {},
  removeEventListener() {},
  location: { pathname: '/' },
};
const createMockStorage = () => {
  const store = {};
  return {
    getItem: (k) => (Object.prototype.hasOwnProperty.call(store, k) ? store[k] : null),
    setItem: (k, v) => { store[k] = String(v); },
    removeItem: (k) => { delete store[k]; },
    clear: () => { Object.keys(store).forEach((k) => delete store[k]); },
  };
};
global.localStorage = global.localStorage || createMockStorage();
global.sessionStorage = global.sessionStorage || createMockStorage();

const { createPinia, setActivePinia } = await import('pinia');
const { usePosStore } = await import('../../resources/js/stores/pos.js');
const { useAuthStore } = await import('../../resources/js/stores/auth.js');
const {
  roundMoney,
  addMoney,
  subMoney,
  mulRoundMoney,
  percentageOfMoney,
  sumMoney,
  compMoney,
} = await import('../../resources/js/utils/decimal.js');
const {
  computeLineChange,
  isLineTenderedValid,
  computeTotalAllocated,
  computeRemainingAmount,
  isPaymentReconciled,
  buildNormalizedPaymentLines,
  allocatePaymentLinesFromTendered,
} = await import('../../resources/js/utils/posPayment.js');

describe('POS Frontend Monetary Precision & Payment Calculations', () => {
  let posStore;
  let authStore;

  beforeEach(() => {
    setActivePinia(createPinia());
    posStore = usePosStore();
    authStore = useAuthStore();
    authStore.permissions = ['pos.sell', 'pos.override_price', 'pos.apply_item_discount', 'pos.apply_invoice_discount'];
    posStore.activeShift = { id: 1, shift_number: 'SH-001', opened_by: 1 };
  });

  describe('Decimal utility edge cases', () => {
    it('handles IEEE-754 traps and half-away-from-zero boundaries', () => {
      assert.equal(addMoney(0.1, 0.2), 0.3);
      assert.equal(subMoney(100.10, 100.05), 0.05);
      assert.equal(sumMoney([0.1, 0.2, 0.7]), 1);
      assert.equal(sumMoney([33.33, 33.33, 33.34]), 100);
      assert.equal(roundMoney(1.005), 1.01);
      assert.equal(mulRoundMoney(10.05, 0.5), 5.03);
      assert.equal(percentageOfMoney(10.05, 50), 5.03);
      assert.equal(compMoney('0.30', 0.1 + 0.2), 0);
    });

    it('handles zero, null, empty, and invalid numeric inputs safely', () => {
      for (const bad of [0, null, undefined, '', '   ', 'abc', NaN, Infinity, -Infinity]) {
        assert.equal(roundMoney(bad), 0);
        assert.equal(Number.isNaN(roundMoney(bad)), false);
      }
      assert.equal(sumMoney([null, '', 'abc', 10.25]), 10.25);
    });
  });

  describe('POS Store cart totals & discounts', () => {
    it('computes decimal-safe cart subtotal, item discounts, invoice discounts, and grand total', () => {
      posStore.addToCart({ id: 1, name: 'A', selling_price: 0.1, stock_quantity: 10 }, 1);
      posStore.addToCart({ id: 2, name: 'B', selling_price: 0.2, stock_quantity: 10 }, 1);
      assert.equal(posStore.cartSubtotal, 0.3);

      posStore.addToCart({ id: 3, name: 'C', selling_price: 10.05, stock_quantity: 10 }, 3);
      assert.equal(posStore.cartSubtotal, 30.45);

      // Item percentage discount: 15% of 30.15 = 4.5225 -> 4.52
      posStore.updateCartItemDiscount(3, 'percentage', 15);
      assert.equal(posStore.cartItemsDiscountTotal, 4.52);
      assert.equal(posStore.cartSumOfLineTotals, 25.93);

      // Invoice fixed discount exceeding line sum clamps safely
      posStore.setInvoiceDiscount('fixed', 100);
      assert.equal(posStore.cartInvoiceDiscountAmount, 25.93);
      assert.equal(posStore.cartGrandTotal, 0);

      // Invoice percentage discount: 50% of 25.93 = 12.965 -> 12.97
      posStore.setInvoiceDiscount('percentage', 50);
      assert.equal(posStore.cartInvoiceDiscountAmount, 12.97);
      assert.equal(posStore.cartGrandTotal, 12.96);
    });

    it('ignores invalid numeric input without producing NaN in cart totals', () => {
      posStore.addToCart({ id: 1, name: 'A', selling_price: 25.5, stock_quantity: 10 }, 2);
      posStore.updateCartItemPrice(1, 'invalid');
      assert.equal(posStore.cart.items[1].unit_price, 0);
      assert.equal(posStore.cartGrandTotal, 0);

      posStore.updateCartItemPrice(1, 25.5);
      posStore.updateCartItemDiscount(1, 'fixed', 'abc');
      assert.equal(posStore.cartItemsDiscountTotal, 0);
      assert.equal(posStore.cartGrandTotal, 51);

      posStore.setInvoiceDiscount('fixed', null);
      assert.equal(posStore.cartInvoiceDiscountAmount, 0);
      assert.equal(posStore.cartGrandTotal, 51);
    });
  });

  describe('Split payment, tendered, change, and reconciliation', () => {
    it('reconciles split payments without floating-point drift', () => {
      const lines = [
        { payment_method_id: 1, amount: 33.33, tendered_amount: 40 },
        { payment_method_id: 2, amount: 33.33, reference: 'VISA-1' },
        { payment_method_id: 3, amount: 33.34, reference: 'BANK-1' },
      ];

      const totalAllocated = computeTotalAllocated(lines);
      assert.equal(totalAllocated, 100);
      assert.equal(computeRemainingAmount(100, totalAllocated), 0);
      assert.equal(isPaymentReconciled(100, totalAllocated), true);
    });

    it('computes exact remaining amount and change on decimal boundaries', () => {
      const allocated = computeTotalAllocated([
        { payment_method_id: 1, amount: 0.1 },
        { payment_method_id: 2, amount: 0.2 },
      ]);
      assert.equal(allocated, 0.3);
      assert.equal(computeRemainingAmount(1.0, allocated), 0.7);
      assert.equal(isPaymentReconciled(1.0, allocated), false);

      assert.equal(computeLineChange(100.05, 100.10, true), 0.05);
      assert.equal(computeLineChange(100.05, 120, true), 19.95);
      assert.equal(computeLineChange(100.05, 120, false), 0);
    });

    it('validates cash tendered >= allocated and rejects zero/invalid/empty amounts', () => {
      assert.equal(isLineTenderedValid(100.05, 100.05, true), true);
      assert.equal(isLineTenderedValid(100.05, 100.04, true), false);
      assert.equal(isLineTenderedValid(0, 10, true), false);
      assert.equal(isLineTenderedValid('', 10, true), false);
      assert.equal(isLineTenderedValid('abc', 10, true), false);
      assert.equal(isLineTenderedValid(50, '', false), true);
    });

    it('normalizes payment payloads keeping tendered_amount separate from allocated amount', () => {
      const payload = buildNormalizedPaymentLines(
        [
          { payment_method_id: 1, amount: 100.05, tendered_amount: 120.10, reference: 'ignored' },
          { payment_method_id: 2, amount: 50.25, tendered_amount: 999, reference: '  VISA-99  ' },
        ],
        (line) => line.payment_method_id === 1
      );

      assert.deepEqual(payload, [
        {
          payment_method_id: 1,
          amount: 100.05,
          tendered_amount: 120.1,
          change_amount: 20.05,
          reference: null,
        },
        {
          payment_method_id: 2,
          amount: 50.25,
          tendered_amount: 50.25,
          change_amount: 0,
          reference: 'VISA-99',
        },
      ]);
    });

    it('derives allocated amount and change from single tendered_amount input across cash and non-cash lines', () => {
      const allocated = allocatePaymentLinesFromTendered(
        [
          { uid: 1, payment_method_id: 1, tendered_amount: 500 },
          { uid: 2, payment_method_id: 2, tendered_amount: 300, reference: 'REF-1' },
        ],
        600,
        (line) => line.payment_method_id === 1
      );

      assert.equal(allocated[0].amount, 300);
      assert.equal(allocated[0].tendered_amount, 500);
      assert.equal(allocated[0].change_amount, 200);
      assert.equal(allocated[1].amount, 300);
      assert.equal(allocated[1].tendered_amount, 300);
      assert.equal(allocated[1].change_amount, 0);
      assert.equal(computeTotalAllocated(allocated), 600);
    });
  });
});
