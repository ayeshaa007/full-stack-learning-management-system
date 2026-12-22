import { apiClient } from './apiClient';

const authHeaders = (token) => (token ? { Authorization: `Bearer ${token}` } : {});

const buildQuery = (params = {}) => {
  const search = new URLSearchParams();

  Object.entries(params).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') return;
    search.set(key, String(value));
  });

  const query = search.toString();
  return query ? `?${query}` : '';
};

const idSegment = (value) => encodeURIComponent(String(value));

export const notificationApi = {
  async list(token, params = {}) {
    const response = await apiClient.get(`/notifications${buildQuery(params)}`, {
      headers: authHeaders(token),
    });
    return response.data || { items: [], pagination: null, unreadCount: 0 };
  },

  async getUnreadCount(token) {
    const response = await apiClient.get('/notifications/unread-count', {
      headers: authHeaders(token),
    });
    return response.data || { unreadCount: 0 };
  },

  async markRead(token, notificationId) {
    const response = await apiClient.post(
      `/notifications/${idSegment(notificationId)}/read`,
      undefined,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async markAllRead(token) {
    const response = await apiClient.post('/notifications/read-all', undefined, {
      headers: authHeaders(token),
    });
    return response.data || { updatedCount: 0, unreadCount: 0 };
  },

  async deleteNotification(token, notificationId) {
    await apiClient.delete(`/notifications/${idSegment(notificationId)}`, {
      headers: authHeaders(token),
    });
  },
};

export const NOTIFICATIONS_CHANGED_EVENT = 'lms:notifications-changed';

export const notifyNotificationsChanged = () => {
  if (typeof window === 'undefined') return;
  window.dispatchEvent(new Event(NOTIFICATIONS_CHANGED_EVENT));
};

export const isSafeNotificationUrl = (url) =>
  typeof url === 'string' && url.startsWith('/') && !url.startsWith('//');
