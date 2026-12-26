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

const segment = (value) => encodeURIComponent(String(value));
const authOptions = (token) => ({ headers: authHeaders(token) });
const listFrom = (response) => response.data || { items: [], pagination: null };

const get = (path, token) => apiClient.get(path, authOptions(token));
const post = (path, body, token) => apiClient.post(path, body, authOptions(token));
const put = (path, body, token) => apiClient.put(path, body, authOptions(token));
const patch = (path, body, token) => apiClient.patch(path, body, authOptions(token));
const remove = (path, token) => apiClient.delete(path, authOptions(token));

const downloadBlob = async (path, token, fallbackName = 'download') => {
  const blob = await apiClient.requestBlob(path, {
    headers: { ...authHeaders(token), Accept: '*/*' },
  });

  if (typeof document === 'undefined' || typeof URL === 'undefined') {
    return { blob, filename: fallbackName };
  }

  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = fallbackName;
  link.rel = 'noopener';
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  return { blob, filename: fallbackName };
};

export const academicApi = {
  buildQuery,
  downloadBlob,

  async getStructure(options = {}) {
    const response = await apiClient.get('/academic/structure', options);
    return response.data || {
      institution: null,
      summary: {
        publishedCourses: 0,
        totalCourses: 0,
        instructors: 0,
        students: 0,
        enrollments: 0,
        faculties: 0,
        departments: 0,
        programs: 0,
        averageRating: 0,
      },
      currentSession: null,
      faculties: [],
      sessions: [],
    };
  },

  /* ---------------------------------------------------------------------
   * Student academic endpoints
   * ------------------------------------------------------------------- */
  async getStudentWorkspace(token) {
    const response = await get('/student/academics/workspace', token);
    return response.data || { terms: [], summary: {}, student: null };
  },

  async getStudentTimetable(token) {
    const response = await get('/student/academics/timetable', token);
    return response.data || { days: [], upcomingClasses: [], hasSchedule: false };
  },

  async getStudentCalendar(token, params = {}) {
    const response = await get(`/student/academics/calendar${buildQuery(params)}`, token);
    return response.data || { range: null, events: [], upcomingClasses: [] };
  },

  async getStudentAttendance(token) {
    const response = await get('/student/academics/attendance', token);
    return response.data || { overall: {}, courses: [], warnings: [], rule: null };
  },

  async getStudentPerformance(token) {
    const response = await get('/student/academics/performance', token);
    return response.data || { summary: {}, terms: [], courses: [], gradeScale: [], trend: [] };
  },

  async getStudentAnnouncements(token) {
    const response = await get('/student/academics/announcements', token);
    return response.data || { items: [] };
  },

  async listStudentAssignments(token, params = {}) {
    const response = await get(`/student/assignments${buildQuery(params)}`, token);
    return listFrom(response);
  },

  async getStudentAssignment(token, assignmentId) {
    const response = await get(`/student/assignments/${segment(assignmentId)}`, token);
    return response.data;
  },

  async submitAssignment(token, assignmentId, payload) {
    const response = await post(`/student/assignments/${segment(assignmentId)}/submit`, payload, token);
    return response.data;
  },

  async listStudentAssessments(token, params = {}) {
    const response = await get(`/student/assessments${buildQuery(params)}`, token);
    return listFrom(response);
  },

  async getStudentAssessment(token, assessmentId) {
    const response = await get(`/student/assessments/${segment(assessmentId)}`, token);
    return response.data;
  },

  async startAssessmentAttempt(token, assessmentId) {
    const response = await post(`/student/assessments/${segment(assessmentId)}/attempts`, {}, token);
    return response.data;
  },

  async getAttempt(token, attemptId) {
    const response = await get(`/student/attempts/${segment(attemptId)}`, token);
    return response.data;
  },

  async saveAttemptAnswer(token, attemptId, payload) {
    const response = await post(`/student/attempts/${segment(attemptId)}/answers`, payload, token);
    return response.data;
  },

  async submitAttempt(token, attemptId) {
    const response = await post(`/student/attempts/${segment(attemptId)}/submit`, {}, token);
    return response.data;
  },

  async listStudentResources(token, params = {}) {
    const response = await get(`/student/resources${buildQuery(params)}`, token);
    return listFrom(response);
  },

  /* ---------------------------------------------------------------------
   * Instructor academic endpoints
   * ------------------------------------------------------------------- */
  async getInstructorAnalytics(token) {
    const response = await get('/instructor/analytics', token);
    return response.data || { stats: {}, courses: [], students: [], academics: {} };
  },

  async listInstructorAssignments(token, params = {}) {
    const response = await get(`/instructor/assignments${buildQuery(params)}`, token);
    return listFrom(response);
  },

  async getInstructorAssignment(token, assignmentId) {
    const response = await get(`/instructor/assignments/${segment(assignmentId)}`, token);
    return response.data;
  },

  async createAssignment(token, courseId, payload) {
    const response = await post(`/instructor/courses/${segment(courseId)}/assignments`, payload, token);
    return response.data;
  },

  async updateAssignment(token, assignmentId, payload) {
    if (typeof FormData !== 'undefined' && payload instanceof FormData) {
      if (!payload.has('_method')) payload.append('_method', 'PUT');
      const response = await post(`/instructor/assignments/${segment(assignmentId)}`, payload, token);
      return response.data;
    }
    const response = await put(`/instructor/assignments/${segment(assignmentId)}`, payload, token);
    return response.data;
  },

  async deleteAssignment(token, assignmentId) {
    await remove(`/instructor/assignments/${segment(assignmentId)}`, token);
  },

  async listAssignmentSubmissions(token, assignmentId, params = {}) {
    const response = await get(
      `/instructor/assignments/${segment(assignmentId)}/submissions${buildQuery(params)}`,
      token,
    );
    return response.data || { assignment: null, items: [], pagination: null };
  },

  async gradeSubmission(token, submissionId, payload) {
    const response = await post(`/instructor/submissions/${segment(submissionId)}/grade`, payload, token);
    return response.data;
  },

  async listQuestionBanks(token, params = {}) {
    const response = await get(`/instructor/question-banks${buildQuery(params)}`, token);
    return listFrom(response);
  },

  async getQuestionBank(token, bankId) {
    const response = await get(`/instructor/question-banks/${segment(bankId)}`, token);
    return response.data;
  },

  async createQuestionBank(token, courseId, payload) {
    const response = await post(`/instructor/courses/${segment(courseId)}/question-banks`, payload, token);
    return response.data;
  },

  async updateQuestionBank(token, bankId, payload) {
    const response = await put(`/instructor/question-banks/${segment(bankId)}`, payload, token);
    return response.data;
  },

  async deleteQuestionBank(token, bankId) {
    await remove(`/instructor/question-banks/${segment(bankId)}`, token);
  },

  async createQuestion(token, bankId, payload) {
    const response = await post(`/instructor/question-banks/${segment(bankId)}/questions`, payload, token);
    return response.data;
  },

  async updateQuestion(token, questionId, payload) {
    const response = await put(`/instructor/questions/${segment(questionId)}`, payload, token);
    return response.data;
  },

  async deleteQuestion(token, questionId) {
    await remove(`/instructor/questions/${segment(questionId)}`, token);
  },

  async listInstructorAssessments(token, params = {}) {
    const response = await get(`/instructor/assessments${buildQuery(params)}`, token);
    return listFrom(response);
  },

  async getInstructorAssessment(token, assessmentId) {
    const response = await get(`/instructor/assessments/${segment(assessmentId)}`, token);
    return response.data;
  },

  async createAssessment(token, courseId, payload) {
    const response = await post(`/instructor/courses/${segment(courseId)}/assessments`, payload, token);
    return response.data;
  },

  async updateAssessment(token, assessmentId, payload) {
    const response = await put(`/instructor/assessments/${segment(assessmentId)}`, payload, token);
    return response.data;
  },

  async deleteAssessment(token, assessmentId) {
    await remove(`/instructor/assessments/${segment(assessmentId)}`, token);
  },

  async listAssessmentAttempts(token, assessmentId, params = {}) {
    const response = await get(
      `/instructor/assessments/${segment(assessmentId)}/attempts${buildQuery(params)}`,
      token,
    );
    return response.data || { assessment: null, items: [], pagination: null };
  },

  async getInstructorAttempt(token, attemptId) {
    const response = await get(`/instructor/attempts/${segment(attemptId)}`, token);
    return response.data;
  },

  async gradeAttemptAnswer(token, attemptId, answerId, payload) {
    const response = await post(
      `/instructor/attempts/${segment(attemptId)}/answers/${segment(answerId)}/grade`,
      payload,
      token,
    );
    return response.data;
  },

  async listAttendanceSessions(token, params = {}) {
    const response = await get(`/instructor/attendance-sessions${buildQuery(params)}`, token);
    return listFrom(response);
  },

  async getCourseAttendance(token, courseId) {
    const response = await get(`/instructor/courses/${segment(courseId)}/attendance`, token);
    return response.data;
  },

  async createAttendanceSession(token, courseId, payload) {
    const response = await post(`/instructor/courses/${segment(courseId)}/attendance-sessions`, payload, token);
    return response.data;
  },

  async getAttendanceSession(token, sessionId) {
    const response = await get(`/instructor/attendance-sessions/${segment(sessionId)}`, token);
    return response.data;
  },

  async updateAttendanceSession(token, sessionId, payload) {
    const response = await put(`/instructor/attendance-sessions/${segment(sessionId)}`, payload, token);
    return response.data;
  },

  async deleteAttendanceSession(token, sessionId) {
    await remove(`/instructor/attendance-sessions/${segment(sessionId)}`, token);
  },

  async markAttendance(token, sessionId, records) {
    const response = await post(`/instructor/attendance-sessions/${segment(sessionId)}/mark`, { records }, token);
    return response.data;
  },

  async getGradebook(token, courseId) {
    const response = await get(`/instructor/courses/${segment(courseId)}/gradebook`, token);
    return response.data;
  },

  async saveCourseGrade(token, courseId, enrollmentId, payload) {
    const response = await post(
      `/instructor/courses/${segment(courseId)}/gradebook/${segment(enrollmentId)}`,
      payload,
      token,
    );
    return response.data;
  },

  async listCourseResources(token, courseId) {
    const response = await get(`/instructor/courses/${segment(courseId)}/resources`, token);
    return response.data || { items: [] };
  },

  async uploadCourseResource(token, courseId, payload) {
    const response = await post(`/instructor/courses/${segment(courseId)}/resources`, payload, token);
    return response.data;
  },

  async deleteCourseResource(token, resourceId) {
    await remove(`/instructor/resources/${segment(resourceId)}`, token);
  },

  async listCourseSchedules(token, courseId) {
    const response = await get(`/instructor/courses/${segment(courseId)}/schedules`, token);
    return response.data || { items: [] };
  },

  async createSchedule(token, courseId, payload) {
    const response = await post(`/instructor/courses/${segment(courseId)}/schedules`, payload, token);
    return response.data;
  },

  async updateSchedule(token, scheduleId, payload) {
    const response = await put(`/instructor/schedules/${segment(scheduleId)}`, payload, token);
    return response.data;
  },

  async deleteSchedule(token, scheduleId) {
    await remove(`/instructor/schedules/${segment(scheduleId)}`, token);
  },

  async listInstructorAnnouncements(token, params = {}) {
    const response = await get(`/instructor/announcements${buildQuery(params)}`, token);
    return listFrom(response);
  },

  async createAnnouncement(token, courseId, payload) {
    const response = await post(`/instructor/courses/${segment(courseId)}/announcements`, payload, token);
    return response.data;
  },

  async updateAnnouncement(token, announcementId, payload) {
    const response = await put(`/instructor/announcements/${segment(announcementId)}`, payload, token);
    return response.data;
  },

  async deleteAnnouncement(token, announcementId) {
    await remove(`/instructor/announcements/${segment(announcementId)}`, token);
  },

  async getPrerequisites(token, lessonId) {
    const response = await get(`/instructor/lessons/${segment(lessonId)}/prerequisites`, token);
    return response.data || { lessonId, prerequisites: [] };
  },

  async syncPrerequisites(token, lessonId, prerequisiteIds) {
    const response = await put(
      `/instructor/lessons/${segment(lessonId)}/prerequisites`,
      { prerequisite_ids: prerequisiteIds },
      token,
    );
    return response.data;
  },

  /* ---------------------------------------------------------------------
   * Admin academic endpoints
   * ------------------------------------------------------------------- */
  async listAcademicUnits(token, resource, params = {}) {
    const response = await get(`/admin/academic/${segment(resource)}${buildQuery(params)}`, token);
    return response.data || { resource, items: [], institution: null };
  },

  async getAcademicUnit(token, resource, unitId) {
    const response = await get(`/admin/academic/${segment(resource)}/${segment(unitId)}`, token);
    return response.data;
  },

  async createAcademicUnit(token, resource, payload) {
    const response = await post(`/admin/academic/${segment(resource)}`, payload, token);
    return response.data;
  },

  async updateAcademicUnit(token, resource, unitId, payload) {
    const response = await put(`/admin/academic/${segment(resource)}/${segment(unitId)}`, payload, token);
    return response.data;
  },

  async deleteAcademicUnit(token, resource, unitId) {
    await remove(`/admin/academic/${segment(resource)}/${segment(unitId)}`, token);
  },

  async allocateCourse(token, courseId, payload) {
    const response = await patch(`/admin/courses/${segment(courseId)}/allocate`, payload, token);
    return response.data;
  },

  async assignUserAcademic(token, userId, payload) {
    const response = await patch(`/admin/users/${segment(userId)}/academic`, payload, token);
    return response.data;
  },

  async listEnrollments(token, params = {}) {
    const response = await get(`/admin/enrollments${buildQuery(params)}`, token);
    return response.data || { items: [], pagination: null, counts: { pending: 0, approved: 0, rejected: 0 } };
  },

  async getEnrollment(token, enrollmentId) {
    const response = await get(`/admin/enrollments/${segment(enrollmentId)}`, token);
    return response.data;
  },

  async decideEnrollment(token, enrollmentId, payload) {
    const response = await post(`/admin/enrollments/${segment(enrollmentId)}/decision`, payload, token);
    return response.data;
  },

  async listCalendarEvents(token, params = {}) {
    const response = await get(`/admin/calendar-events${buildQuery(params)}`, token);
    return listFrom(response);
  },

  async createCalendarEvent(token, payload) {
    const response = await post('/admin/calendar-events', payload, token);
    return response.data;
  },

  async updateCalendarEvent(token, eventId, payload) {
    const response = await put(`/admin/calendar-events/${segment(eventId)}`, payload, token);
    return response.data;
  },

  async deleteCalendarEvent(token, eventId) {
    await remove(`/admin/calendar-events/${segment(eventId)}`, token);
  },

  async getPermissions(token) {
    const response = await get('/admin/permissions', token);
    return response.data || { roles: {} };
  },

  async updatePermissions(token, permissions) {
    const response = await put('/admin/permissions', { permissions }, token);
    return response.data || { roles: {} };
  },

  async getAnalyticsOverview(token) {
    const response = await get('/admin/analytics/overview', token);
    return response.data || {};
  },

  async getReport(token, type) {
    const response = await get(`/admin/reports/${segment(type)}`, token);
    return response.data || { headers: [], rows: [], filename: `${type}.csv` };
  },

  async exportReport(token, type) {
    const blob = await apiClient.requestBlob(`/admin/reports/${segment(type)}/export`, {
      headers: { ...authHeaders(token), Accept: 'text/csv' },
    });
    if (typeof document === 'undefined' || typeof URL === 'undefined') return blob;
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `academic-${type}.csv`;
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    return blob;
  },

  async listActivityLogs(token, params = {}) {
    const response = await get(`/admin/activity-logs${buildQuery(params)}`, token);
    return listFrom(response);
  },

  /* Signed private file downloads through authorised API routes. */
  async downloadStudentAssignmentAttachment(token, assignmentId, fileName = 'assignment-attachment') {
    return downloadBlob(`/student/assignments/${segment(assignmentId)}/attachment`, token, fileName);
  },

  async downloadStudentSubmissionFile(token, submissionId, fileName = 'submission-file') {
    return downloadBlob(`/student/submissions/${segment(submissionId)}/file`, token, fileName);
  },

  async downloadStudentResource(token, resourceId, fileName = 'course-resource') {
    return downloadBlob(`/student/resources/${segment(resourceId)}/download`, token, fileName);
  },

  async downloadInstructorAssignmentAttachment(token, assignmentId, fileName = 'assignment-attachment') {
    return downloadBlob(`/instructor/assignments/${segment(assignmentId)}/attachment`, token, fileName);
  },

  async downloadInstructorSubmissionFile(token, submissionId, fileName = 'submission-file') {
    return downloadBlob(`/instructor/submissions/${segment(submissionId)}/file`, token, fileName);
  },

  async downloadInstructorResource(token, resourceId, fileName = 'course-resource') {
    return downloadBlob(`/instructor/resources/${segment(resourceId)}/download`, token, fileName);
  },
};

export default academicApi;
