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
const listFrom = (response) => response.data || { items: [], pagination: null };

export const adminApi = {
  async getDashboard(token) {
    const response = await apiClient.get('/admin/dashboard', {
      headers: authHeaders(token),
    });
    return response.data;
  },

  async listUsers(token, params = {}) {
    const response = await apiClient.get(`/admin/users${buildQuery(params)}`, {
      headers: authHeaders(token),
    });
    return listFrom(response);
  },

  async getUser(token, userId) {
    const response = await apiClient.get(`/admin/users/${idSegment(userId)}`, {
      headers: authHeaders(token),
    });
    return response.data;
  },

  async updateUserStatus(token, userId, status) {
    const response = await apiClient.patch(
      `/admin/users/${idSegment(userId)}/status`,
      { status },
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async listCourses(token, params = {}) {
    const response = await apiClient.get(`/admin/courses${buildQuery(params)}`, {
      headers: authHeaders(token),
    });
    return listFrom(response);
  },

  async getCourse(token, courseId) {
    const response = await apiClient.get(`/admin/courses/${idSegment(courseId)}`, {
      headers: authHeaders(token),
    });
    return response.data;
  },

  async updateCourseStatus(token, courseId, status) {
    const response = await apiClient.patch(
      `/admin/courses/${idSegment(courseId)}/status`,
      { status },
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async moderateCourse(token, courseId, payload) {
    const response = await apiClient.patch(
      `/admin/courses/${idSegment(courseId)}`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async listCategories(token, params = {}) {
    const response = await apiClient.get(`/admin/categories${buildQuery(params)}`, {
      headers: authHeaders(token),
    });
    return listFrom(response);
  },

  async getCategory(token, categoryId) {
    const response = await apiClient.get(`/admin/categories/${idSegment(categoryId)}`, {
      headers: authHeaders(token),
    });
    return response.data;
  },

  async createCategory(token, payload) {
    const response = await apiClient.post('/admin/categories', payload, {
      headers: authHeaders(token),
    });
    return response.data;
  },

  async updateCategory(token, categoryId, payload) {
    const response = await apiClient.put(
      `/admin/categories/${idSegment(categoryId)}`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async deleteCategory(token, categoryId) {
    await apiClient.delete(`/admin/categories/${idSegment(categoryId)}`, {
      headers: authHeaders(token),
    });
  },

  async listOrders(token, params = {}) {
    const response = await apiClient.get(`/admin/orders${buildQuery(params)}`, {
      headers: authHeaders(token),
    });
    return listFrom(response);
  },

  async getOrder(token, orderId) {
    const response = await apiClient.get(`/admin/orders/${idSegment(orderId)}`, {
      headers: authHeaders(token),
    });
    return response.data;
  },
};
