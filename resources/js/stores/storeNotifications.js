import { ref } from 'vue';
import { defineStore } from 'pinia';
import api from '../services/api';
import { useAuthStore } from './auth';

export const useStoreNotificationsStore = defineStore('storeNotifications', () => {
  const pendingCount = ref(0);
  const pendingOrders = ref([]);
  const loading = ref(false);
  const hasLoaded = ref(false);

  let pollTimer = null;
  let visibilityHandler = null;

  const canViewOrders = () => {
    const authStore = useAuthStore();
    return authStore.isAuthenticated && authStore.hasPermission(['governorates.view', 'coupons.view']);
  };

  const fetchPendingOrders = async () => {
    if (!canViewOrders()) {
      pendingCount.value = 0;
      pendingOrders.value = [];
      return;
    }

    loading.value = true;
    try {
      const res = await api.get('/store/orders/pending-summary');
      const data = res?.data?.data || {};
      pendingCount.value = Number(data.pending_count ?? 0);
      pendingOrders.value = Array.isArray(data.orders) ? data.orders : [];
      hasLoaded.value = true;
    } catch {
      // Fail silently on background polling so header stays non-intrusive
    } finally {
      loading.value = false;
    }
  };

  const startPolling = (intervalMs = 30000) => {
    if (!canViewOrders()) return;

    fetchPendingOrders();

    if (pollTimer) {
      clearInterval(pollTimer);
    }
    pollTimer = setInterval(() => {
      if (document.visibilityState === 'visible') {
        fetchPendingOrders();
      }
    }, intervalMs);

    if (!visibilityHandler) {
      visibilityHandler = () => {
        if (document.visibilityState === 'visible') {
          fetchPendingOrders();
        }
      };
      document.addEventListener('visibilitychange', visibilityHandler);
    }
  };

  const stopPolling = () => {
    if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
    if (visibilityHandler) {
      document.removeEventListener('visibilitychange', visibilityHandler);
      visibilityHandler = null;
    }
  };

  return {
    pendingCount,
    pendingOrders,
    loading,
    hasLoaded,
    fetchPendingOrders,
    startPolling,
    stopPolling,
  };
});
