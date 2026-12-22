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

export const learningApi = {
  async enrollCourse(token, courseId) {
    const response = await apiClient.post(
      `/courses/${idSegment(courseId)}/enroll`,
      undefined,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async getDashboard(token) {
    const response = await apiClient.get('/student/dashboard', {
      headers: authHeaders(token),
    });
    return response.data || { stats: null, enrollments: [] };
  },

  async listEnrollments(token, params = {}) {
    const response = await apiClient.get(`/student/enrollments${buildQuery(params)}`, {
      headers: authHeaders(token),
    });
    return response.data || { items: [], pagination: null };
  },

  async getEnrollment(token, enrollmentId) {
    const response = await apiClient.get(
      `/student/enrollments/${idSegment(enrollmentId)}`,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async getCourseContent(token, courseId) {
    const response = await apiClient.get(
      `/student/courses/${idSegment(courseId)}/content`,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async getCourseProgress(token, courseId) {
    const response = await apiClient.get(
      `/student/courses/${idSegment(courseId)}/progress`,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async completeLesson(token, lessonId) {
    const response = await apiClient.post(
      `/student/lessons/${idSegment(lessonId)}/complete`,
      undefined,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async uncompleteLesson(token, lessonId) {
    const response = await apiClient.delete(
      `/student/lessons/${idSegment(lessonId)}/complete`,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async listLessonNotes(token, lessonId) {
    const response = await apiClient.get(
      `/student/lessons/${idSegment(lessonId)}/notes`,
      { headers: authHeaders(token) },
    );
    return Array.isArray(response.data) ? response.data : [];
  },

  async createLessonNote(token, lessonId, content) {
    const response = await apiClient.post(
      `/student/lessons/${idSegment(lessonId)}/notes`,
      { content },
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async updateLessonNote(token, noteId, content) {
    const response = await apiClient.put(
      `/student/notes/${idSegment(noteId)}`,
      { content },
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async deleteLessonNote(token, noteId) {
    await apiClient.delete(`/student/notes/${idSegment(noteId)}`, {
      headers: authHeaders(token),
    });
  },

  async listDiscussions(token, courseId, params = {}) {
    const response = await apiClient.get(
      `/student/courses/${idSegment(courseId)}/discussions${buildQuery(params)}`,
      { headers: authHeaders(token) },
    );
    return Array.isArray(response.data) ? response.data : [];
  },

  async createDiscussionComment(token, courseId, { content, lessonId }) {
    const payload = { content };
    if (lessonId) payload.lesson_id = lessonId;

    const response = await apiClient.post(
      `/student/courses/${idSegment(courseId)}/discussions`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async updateDiscussionComment(token, commentId, content) {
    const response = await apiClient.put(
      `/student/discussions/${idSegment(commentId)}`,
      { content },
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async deleteDiscussionComment(token, commentId) {
    await apiClient.delete(`/student/discussions/${idSegment(commentId)}`, {
      headers: authHeaders(token),
    });
  },
};
