import api from './api';
import i18n from '../i18n';

const ENDPOINTS = {
  'sales-summary': '/reports/sales-summary',
  shifts: '/reports/shifts',
  'inventory-valuation': '/reports/inventory-valuation',
  'trial-balance': '/reports/trial-balance',
  'account-statement': '/reports/account-statement',
  aging: '/reports/aging',
};

/**
 * Fetch a report payload by key with server-side filters & pagination.
 *
 * @param {string} reportKey
 * @param {Record<string, any>} params
 * @param {AbortSignal} [signal]
 */
export const fetchReport = async (reportKey, params = {}, signal = undefined) => {
  const endpoint = ENDPOINTS[reportKey];
  if (!endpoint) {
    throw new Error(`Unsupported report key: ${reportKey}`);
  }

  const response = await api.get(endpoint, { params, signal });
  return response.data;
};

/**
 * Export a report to Excel (.xlsx) and trigger browser download.
 *
 * @param {string} reportKey
 * @param {Record<string, any>} params
 */
export const exportReportExcel = async (reportKey, params = {}) => {
  const locale = i18n.global.locale.value || 'ar';
  const response = await api.get(`/reports/export/${reportKey}`, {
    params: { ...params, locale },
    responseType: 'blob',
  });

  const disposition = response.headers?.['content-disposition'];
  let filename = `qady_report_${reportKey}.xlsx`;
  const match = disposition?.match(/filename="?([^";]+)"?/i);
  if (match?.[1]) {
    filename = match[1].trim();
  }

  const blob = response.data instanceof Blob ? response.data : new Blob([response.data]);
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
};
