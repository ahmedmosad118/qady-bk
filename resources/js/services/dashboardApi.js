import api from './api';

/**
 * Fetch unified executive dashboard data.
 *
 * @param {{ preset?: string, date_from?: string, date_to?: string }} params
 * @param {AbortSignal} [signal]
 */
export const fetchDashboard = async (params = {}, signal = undefined) => {
  const response = await api.get('/dashboard', { params, signal });
  return response.data;
};
