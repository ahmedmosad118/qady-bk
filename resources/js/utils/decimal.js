/**
 * Exact base-10 money arithmetic (half-away-from-zero) matching backend App\Support\Decimal.
 * Avoids IEEE-754 binary floating-point rounding drift (e.g. 1.005 * 100 === 100.49999999999999).
 */

function parseDecimalParts(value) {
  if (value === null || value === undefined || value === '') {
    return { sign: 1n, digits: '0', scale: 0 };
  }

  let str = typeof value === 'number' ? (Number.isFinite(value) ? value.toString() : '0') : String(value).trim();
  if (!str) {
    return { sign: 1n, digits: '0', scale: 0 };
  }

  let sign = 1n;
  if (str.startsWith('-')) {
    sign = -1n;
    str = str.slice(1);
  } else if (str.startsWith('+')) {
    str = str.slice(1);
  }

  // Handle scientific notation from JS numbers if any (e.g. 1e-7)
  if (/^\d+(\.\d+)?[eE][+-]?\d+$/.test(str)) {
    const num = Number(str);
    str = Number.isFinite(num) ? num.toFixed(12) : '0';
  }

  if (!/^\d*(\.\d*)?$/.test(str) || str === '.') {
    return { sign: 1n, digits: '0', scale: 0 };
  }

  const [intPart = '0', fracPart = ''] = str.split('.');
  const digits = (intPart || '0') + fracPart;
  return { sign, digits: digits.replace(/^0+/, '') || '0', scale: fracPart.length };
}

function roundScaledBigInt(intVal, currentScale, targetScale) {
  if (currentScale <= targetScale) {
    return intVal * (10n ** BigInt(targetScale - currentScale));
  }

  const diff = BigInt(currentScale - targetScale);
  const divisor = 10n ** diff;
  const half = divisor / 2n;
  const abs = intVal < 0n ? -intVal : intVal;
  const quotient = abs / divisor;
  const remainder = abs % divisor;
  const roundedAbs = remainder >= half ? quotient + 1n : quotient;

  return intVal < 0n ? -roundedAbs : roundedAbs;
}

export function roundMoney(value, scale = 2) {
  const { sign, digits, scale: srcScale } = parseDecimalParts(value);
  const raw = sign * BigInt(digits);
  const rounded = roundScaledBigInt(raw, srcScale, scale);
  return Number(rounded) / (10 ** scale);
}

export function addMoney(a, b, scale = 2) {
  const pa = parseDecimalParts(a);
  const pb = parseDecimalParts(b);
  const maxScale = Math.max(pa.scale, pb.scale, scale);
  const ia = pa.sign * BigInt(pa.digits) * (10n ** BigInt(maxScale - pa.scale));
  const ib = pb.sign * BigInt(pb.digits) * (10n ** BigInt(maxScale - pb.scale));
  const rounded = roundScaledBigInt(ia + ib, maxScale, scale);
  return Number(rounded) / (10 ** scale);
}

export function subMoney(a, b, scale = 2) {
  const pa = parseDecimalParts(a);
  const pb = parseDecimalParts(b);
  const maxScale = Math.max(pa.scale, pb.scale, scale);
  const ia = pa.sign * BigInt(pa.digits) * (10n ** BigInt(maxScale - pa.scale));
  const ib = pb.sign * BigInt(pb.digits) * (10n ** BigInt(maxScale - pb.scale));
  const rounded = roundScaledBigInt(ia - ib, maxScale, scale);
  return Number(rounded) / (10 ** scale);
}

export function mulRoundMoney(a, b, scale = 2) {
  const pa = parseDecimalParts(a);
  const pb = parseDecimalParts(b);
  const product = (pa.sign * BigInt(pa.digits)) * (pb.sign * BigInt(pb.digits));
  const rounded = roundScaledBigInt(product, pa.scale + pb.scale, scale);
  return Number(rounded) / (10 ** scale);
}

export function percentageOfMoney(amount, percentage, scale = 2) {
  const pa = parseDecimalParts(amount);
  const pp = parseDecimalParts(percentage);
  const product = (pa.sign * BigInt(pa.digits)) * (pp.sign * BigInt(pp.digits));
  // Divide by 100 by increasing source scale by 2
  const rounded = roundScaledBigInt(product, pa.scale + pp.scale + 2, scale);
  return Number(rounded) / (10 ** scale);
}
