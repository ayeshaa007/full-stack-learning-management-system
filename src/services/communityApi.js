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

export const communityApi = {
  // Public / authenticated course reviews
  async listCourseReviews(courseId, params = {}, token = null) {
    const response = await apiClient.get(
      `/courses/${idSegment(courseId)}/reviews${buildQuery(params)}`,
      { headers: authHeaders(token) },
    );
    return response.data || {
      items: [],
      pagination: null,
      summary: { averageRating: 0, reviewsCount: 0 },
    };
  },

  async createCourseReview(token, courseId, payload) {
    const response = await apiClient.post(
      `/student/courses/${idSegment(courseId)}/reviews`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async updateCourseReview(token, reviewId, payload) {
    const response = await apiClient.put(
      `/student/reviews/${idSegment(reviewId)}`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async deleteCourseReview(token, reviewId) {
    await apiClient.delete(`/student/reviews/${idSegment(reviewId)}`, {
      headers: authHeaders(token),
    });
  },

  // Public / authenticated course Q&A
  async listCourseQuestions(courseId, params = {}, token = null) {
    const response = await apiClient.get(
      `/courses/${idSegment(courseId)}/questions${buildQuery(params)}`,
      { headers: authHeaders(token) },
    );
    return response.data || { items: [], pagination: null };
  },

  async createCourseQuestion(token, courseId, payload) {
    const response = await apiClient.post(
      `/student/courses/${idSegment(courseId)}/questions`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async updateCourseQuestion(token, questionId, payload) {
    const response = await apiClient.put(
      `/student/questions/${idSegment(questionId)}`,
      payload,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async deleteCourseQuestion(token, questionId) {
    await apiClient.delete(`/student/questions/${idSegment(questionId)}`, {
      headers: authHeaders(token),
    });
  },

  // Instructor Q&A moderation
  async listInstructorQuestions(token, params = {}) {
    const response = await apiClient.get(
      `/instructor/questions${buildQuery(params)}`,
      { headers: authHeaders(token) },
    );
    return response.data || { items: [], pagination: null };
  },

  async createInstructorAnswer(token, questionId, content) {
    const response = await apiClient.post(
      `/instructor/questions/${idSegment(questionId)}/answers`,
      { content },
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async updateInstructorAnswer(token, answerId, content) {
    const response = await apiClient.put(
      `/instructor/answers/${idSegment(answerId)}`,
      { content },
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async deleteInstructorAnswer(token, answerId) {
    await apiClient.delete(`/instructor/answers/${idSegment(answerId)}`, {
      headers: authHeaders(token),
    });
  },

  // Student certificates
  async listStudentCertificates(token) {
    const response = await apiClient.get('/student/certificates', {
      headers: authHeaders(token),
    });
    return Array.isArray(response.data) ? response.data : [];
  },

  async getStudentCertificate(token, certificateId) {
    const response = await apiClient.get(
      `/student/certificates/${idSegment(certificateId)}`,
      { headers: authHeaders(token) },
    );
    return response.data;
  },

  async downloadStudentCertificate(token, certificateId) {
    return apiClient.requestBlob(
      `/student/certificates/${idSegment(certificateId)}/download`,
      {
        headers: {
          ...authHeaders(token),
          Accept: 'application/pdf',
        },
      },
    );
  },

  // Public certificate verification
  async verifyCertificate(verificationCode) {
    const response = await apiClient.get(
      `/certificates/verify/${idSegment(verificationCode)}`,
    );
    return response.data;
  },
};
