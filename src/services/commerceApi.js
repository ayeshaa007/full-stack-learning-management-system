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

export const commerceApi = {
  async validateCoupon(token, { courseId, couponCode }) {
    const response = await apiClient.post(
      '/student/coupons/validate',
      { course_id: courseId, coupon_code: couponCode },
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async checkout(token, { courseId, couponCode, idempotencyKey }) {
    const payload = { course_id: courseId };
    if (couponCode) payload.coupon_code = couponCode;
    if (idempotencyKey) payload.idempotency_key = idempotencyKey;

    const response = await apiClient.post('/checkout', payload, {
      headers: authHeaders(token),
    });
    return response.data;
  },

  async listOrders(token, params = {}) {
    const response = await apiClient.get(`/student/orders${buildQuery(params)}`, {
      headers: authHeaders(token),
    });
    return response.data || { items: [], pagination: null };
  },

  async getOrder(token, orderId) {
    const response = await apiClient.get(`/student/orders/${idSegment(orderId)}`, {
      headers: authHeaders(token),
    });
    return response.data;
  },

  async cancelOrder(token, orderId) {
    const response = await apiClient.post(
      `/student/orders/${idSegment(orderId)}/cancel`,
      undefined,
      { headers: authHeaders(token) },
    );
    return response.data;
  },
};
