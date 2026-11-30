import { defineStore } from 'pinia';
import { ref } from 'vue';
import { fetchDashboard } from '../services/dashboardApi';
import { extractApiError } from '../utils/apiError';

export const useDashboardStore = defineStore('dashboard', () => {
  const preset = ref('this_month');
  const dateFrom = ref('');
  const dateTo = ref('');
  const data = ref(null);
  const loading = ref(false);
  const error = ref('');

  let activeController = null;

  const loadDashboard = async (overrides = {}) => {
    if (overrides.preset !== undefined) {
      preset.value = overrides.preset;
    }
    if (overrides.dateFrom !== undefined) {
      dateFrom.value = overrides.dateFrom;
    }
    if (overrides.dateTo !== undefined) {
      dateTo.value = overrides.dateTo;
    }

    if (preset.value === 'custom' && (!dateFrom.value || !dateTo.value)) {
      return;
    }

    if (activeController) {
      activeController.abort();
    }
    activeController = new AbortController();

    loading.value = true;
    error.value = '';

    try {
      const params = { preset: preset.value };
      if (preset.value === 'custom') {
        params.date_from = dateFrom.value;
        params.date_to = dateTo.value;
      }

      const response = await fetchDashboard(params, activeController.signal);
      if (response?.success) {
        data.value = response.data;
      }
    } catch (err) {
      if (err?.name === 'CanceledError' || err?.code === 'ERR_CANCELED') {
        return;
      }
      error.value = extractApiError(err);
    } finally {
      loading.value = false;
    }
  };

  return {
    preset,
    dateFrom,
    dateTo,
    data,
    loading,
    error,
    loadDashboard,
  };
});
