import { addMoney, compMoney, roundMoney, subMoney, sumMoney } from './decimal.js';

/**
 * Derive allocated amount and change for each payment line from a single received (tendered) amount.
 */
export function allocatePaymentLinesFromTendered(lines, totalAmount, isCashResolver) {
  const list = Array.isArray(lines) ? lines : [];
  const invoiceTotal = roundMoney(totalAmount);

  const nonCashTotal = sumMoney(
    list
      .filter((line) => !isCashResolver(line))
      .map((line) => roundMoney(line?.tendered_amount))
  );

  let remainingForCash = Math.max(0, subMoney(invoiceTotal, nonCashTotal));

  return list.map((line) => {
    const isCash = Boolean(isCashResolver(line));
    const tendered = roundMoney(line?.tendered_amount);

    if (!isCash) {
      return {
        ...line,
        amount: tendered,
        tendered_amount: tendered,
        change_amount: 0,
      };
    }

    const allocated = compMoney(tendered, remainingForCash) > 0 ? remainingForCash : tendered;
    const change = Math.max(0, subMoney(tendered, allocated));
    remainingForCash = Math.max(0, subMoney(remainingForCash, allocated));

    return {
      ...line,
      amount: allocated,
      tendered_amount: tendered,
      change_amount: change,
    };
  });
}

/**
 * Compute cash change for a payment line using exact base-10 arithmetic.
 */
export function computeLineChange(amount, tenderedAmount, isCash) {
  if (!isCash) return 0;
  const allocated = roundMoney(amount);
  const tendered = roundMoney(tenderedAmount);
  return Math.max(0, subMoney(tendered, allocated));
}

/**
 * Validate a single payment line's allocated amount and (if cash) tendered amount.
 */
export function isLineTenderedValid(amount, tenderedAmount, isCash) {
  const allocated = roundMoney(amount);
  if (compMoney(allocated, 0) <= 0) return false;
  if (!isCash) return true;
  const tendered = roundMoney(tenderedAmount);
  return compMoney(tendered, allocated) >= 0;
}

/**
 * Sum allocated amounts across all payment lines without floating-point drift.
 */
export function computeTotalAllocated(lines) {
  if (!Array.isArray(lines) || lines.length === 0) return 0;
  return sumMoney(lines.map((line) => roundMoney(line?.amount)));
}

/**
 * Compute remaining invoice amount after subtracting total allocated payments.
 */
export function computeRemainingAmount(totalAmount, totalAllocated) {
  return subMoney(roundMoney(totalAmount), roundMoney(totalAllocated));
}

/**
 * Check whether allocated payments match the invoice total to the cent.
 */
export function isPaymentReconciled(totalAmount, totalAllocated) {
  return compMoney(roundMoney(totalAllocated), roundMoney(totalAmount)) === 0;
}

/**
 * Normalize payment lines for submission to POST /api/pos/sales.
 */
export function buildNormalizedPaymentLines(lines, isCashResolver) {
  return (lines || []).map((line) => {
    const isCash = Boolean(isCashResolver(line));
    const amount = roundMoney(line.amount);
    const tendered = isCash ? roundMoney(line.tendered_amount) : amount;
    const change = isCash ? Math.max(0, subMoney(tendered, amount)) : 0;

    return {
      payment_method_id: line.payment_method_id,
      amount,
      tendered_amount: tendered,
      change_amount: change,
      reference: !isCash && line.reference ? String(line.reference).trim() : null,
    };
  });
}
