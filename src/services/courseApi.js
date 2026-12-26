import { apiClient } from './apiClient';

const authHeaders = (token) => (token ? { Authorization: `Bearer ${token}` } : {});

const buildQuery = (params = {}) => {
  const search = new URLSearchParams();

  Object.entries(params).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') return;

    if (Array.isArray(value)) {
      value.forEach((item) => {
        if (item !== undefined && item !== null && item !== '') {
          search.append(`${key}[]`, String(item));
        }
      });
      return;
    }

    search.set(key, String(value));
  });

  const query = search.toString();
  return query ? `?${query}` : '';
};

const listFrom = (response) => response.data || { items: [], pagination: null };

export const courseApi = {
  async getCategories(options = {}) {
    const response = await apiClient.get('/categories', options);
    return response.data || [];
  },

  async getCourses(params = {}, options = {}) {
    const response = await apiClient.get(`/courses${buildQuery(params)}`, options);
    return listFrom(response);
  },

  async getCourse(courseId, options = {}) {
    const response = await apiClient.get(`/courses/${encodeURIComponent(courseId)}`, options);
    return response.data;
  },

  async getSearchSuggestions(params = {}, options = {}) {
    const response = await apiClient.get(`/search/suggestions${buildQuery(params)}`, options);
    return response.data || { query: '', suggestions: [] };
  },

  async getRelatedCourses(courseId, params = {}, options = {}) {
    const response = await apiClient.get(
      `/courses/${encodeURIComponent(courseId)}/related${buildQuery(params)}`,
      options,
    );
    return response.data || { courseId, items: [], total: 0 };
  },

  async getStudentRecommendations(token, params = {}, options = {}) {
    const response = await apiClient.get(`/student/recommendations${buildQuery(params)}`, {
      ...options,
      headers: { ...(options.headers || {}), ...authHeaders(token) },
    });
    return response.data || {
      personalized: false,
      strategy: '',
      signals: null,
      items: [],
      total: 0,
    };
  },

  async listInstructorCourses(token, params = {}) {
    const response = await apiClient.get(`/instructor/courses${buildQuery(params)}`, {
      headers: authHeaders(token),
    });
    return listFrom(response);
  },

  async getInstructorAnalytics(token) {
    const response = await apiClient.get('/instructor/analytics', {
      headers: authHeaders(token),
    });
    return response.data || { stats: null, courses: [], students: [], recentStudents: [] };
  },

  async getInstructorCourse(token, courseId) {
    const response = await apiClient.get(
      `/instructor/courses/${encodeURIComponent(courseId)}`,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async createInstructorCourse(token, payload) {
    const response = await apiClient.post('/instructor/courses', payload, {
      headers: authHeaders(token),
    });
    return response.data;
  },

  async updateInstructorCourse(token, courseId, payload) {
    const response = await apiClient.put(
      `/instructor/courses/${encodeURIComponent(courseId)}`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async deleteInstructorCourse(token, courseId) {
    await apiClient.delete(`/instructor/courses/${encodeURIComponent(courseId)}`, {
      headers: authHeaders(token),
    });
  },

  async createModule(token, courseId, payload) {
    const response = await apiClient.post(
      `/instructor/courses/${encodeURIComponent(courseId)}/modules`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async updateModule(token, courseId, moduleId, payload) {
    const response = await apiClient.put(
      `/instructor/courses/${encodeURIComponent(courseId)}/modules/${encodeURIComponent(moduleId)}`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async deleteModule(token, courseId, moduleId) {
    await apiClient.delete(
      `/instructor/courses/${encodeURIComponent(courseId)}/modules/${encodeURIComponent(moduleId)}`,
      { headers: authHeaders(token) },
    );
  },

  async reorderModules(token, courseId, ids) {
    const response = await apiClient.post(
      `/instructor/courses/${encodeURIComponent(courseId)}/modules/reorder`,
      { ids },
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async createLesson(token, courseId, moduleId, payload) {
    const response = await apiClient.post(
      `/instructor/courses/${encodeURIComponent(courseId)}/modules/${encodeURIComponent(moduleId)}/lessons`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async updateLesson(token, courseId, moduleId, lessonId, payload) {
    const response = await apiClient.put(
      `/instructor/courses/${encodeURIComponent(courseId)}/modules/${encodeURIComponent(moduleId)}/lessons/${encodeURIComponent(lessonId)}`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async deleteLesson(token, courseId, moduleId, lessonId) {
    await apiClient.delete(
      `/instructor/courses/${encodeURIComponent(courseId)}/modules/${encodeURIComponent(moduleId)}/lessons/${encodeURIComponent(lessonId)}`,
      { headers: authHeaders(token) },
    );
  },

  async reorderLessons(token, courseId, moduleId, ids) {
    const response = await apiClient.post(
      `/instructor/courses/${encodeURIComponent(courseId)}/modules/${encodeURIComponent(moduleId)}/lessons/reorder`,
      { ids },
      { headers: authHeaders(token) },
    );
    return response.data;
  },
};
