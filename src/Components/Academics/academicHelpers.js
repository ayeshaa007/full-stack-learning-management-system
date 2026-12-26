/**
 * Pure academic workspace helpers shared by the student, instructor and admin
 * portals. Kept free of React/JSX so they can be unit tested with Node's
 * built-in test runner and reused by all three portals.
 */

export const QUESTION_TYPE_OPTIONS = [
  { value: 'single_choice', label: 'Single choice' },
  { value: 'multiple_choice', label: 'Multiple choice' },
  { value: 'true_false', label: 'True / False' },
  { value: 'short_answer', label: 'Short answer' },
  { value: 'essay', label: 'Essay (manual grading)' },
];

export const CHOICE_QUESTION_TYPES = ['single_choice', 'multiple_choice', 'true_false'];
export const TEST_QUESTION_TYPES = ['single_choice', 'multiple_choice', 'true_false', 'short_answer'];

export const ASSESSMENT_TYPE_OPTIONS = [
  { value: 'quiz', label: 'Quiz' },
  { value: 'exam', label: 'Exam' },
  { value: 'practice', label: 'Practice' },
];

export const ASSESSMENT_STATUS_OPTIONS = [
  { value: 'draft', label: 'Draft' },
  { value: 'published', label: 'Published' },
];

export const ATTENDANCE_STATUSES = [
  { value: 'present', label: 'Present' },
  { value: 'absent', label: 'Absent' },
  { value: 'late', label: 'Late' },
  { value: 'excused', label: 'Excused' },
];

export const DAY_LABELS = ['', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

export const CALENDAR_EVENT_TYPES = ['event', 'holiday', 'exam', 'deadline', 'registration', 'lecture', 'other'];
export const CALENDAR_AUDIENCES = [
  { value: 'all', label: 'Everyone' },
  { value: 'students', label: 'Students' },
  { value: 'instructors', label: 'Instructors' },
];

export const DEGREE_TYPES = ['Bachelor', 'Master', 'Doctorate', 'Diploma', 'Certificate'];

export const ACADEMIC_RESOURCES = [
  { key: 'faculties', label: 'Faculties' },
  { key: 'departments', label: 'Departments' },
  { key: 'programs', label: 'Programs' },
  { key: 'sessions', label: 'Academic sessions' },
  { key: 'semesters', label: 'Semesters' },
];

export const REPORT_TYPES = [
  { key: 'enrollments', label: 'Enrollments' },
  { key: 'grades', label: 'Grades' },
  { key: 'attendance', label: 'Attendance' },
  { key: 'assessments', label: 'Assessments' },
];

export const formatDate = (value, options = {}) => {
  if (!value) return '';
  const date = new Date(String(value).length === 10 ? `${value}T00:00:00` : value);
  if (Number.isNaN(date.getTime())) return String(value);
  return date.toLocaleDateString(undefined, {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    ...options,
  });
};

export const formatDateTimeShort = (value) => {
  if (!value) return '';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return String(value);
  return date.toLocaleString(undefined, {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};

export const formatFileSize = (bytes) => {
  const value = Number(bytes) || 0;
  if (value <= 0) return '';
  if (value < 1024) return `${value} B`;
  if (value < 1024 * 1024) return `${(value / 1024).toFixed(1)} KB`;
  return `${(value / (1024 * 1024)).toFixed(1)} MB`;
};

export const formatPercent = (value, fallback = '—') => {
  if (value === null || value === undefined || Number.isNaN(Number(value))) return fallback;
  return `${Number(value).toFixed(1)}%`;
};

export const humanize = (value) => {
  const text = String(value ?? '').trim();
  if (!text) return '';
  return text
    .replace(/[_-]+/g, ' ')
    .replace(/\b\w/g, (letter) => letter.toUpperCase());
};

export const trimOrNull = (value) => {
  const text = String(value ?? '').trim();
  return text === '' ? null : text;
};

export const formatGpa = (value) => {
  if (value === null || value === undefined || value === '' || Number.isNaN(Number(value))) return '—';
  return Number(value).toFixed(2);
};

export const formatScore = (score, maxScore) => {
  if (score === null || score === undefined || score === '' || Number.isNaN(Number(score))) return '—';
  if (maxScore === null || maxScore === undefined || Number.isNaN(Number(maxScore))) return String(score);
  return `${Number(score)} / ${Number(maxScore)}`;
};

export const attendanceTone = (status) => {
  if (status === 'present') return 'forest';
  if (status === 'late') return 'gold';
  if (status === 'absent') return 'danger';
  return 'neutral';
};

export const approvalTone = (status) => {
  if (status === 'approved') return 'forest';
  if (status === 'pending') return 'gold';
  if (status === 'rejected') return 'danger';
  return 'neutral';
};

export const attemptStatusTone = (status) => {
  if (status === 'graded') return 'forest';
  if (status === 'submitted') return 'gold';
  if (status === 'in_progress') return 'clay';
  return 'neutral';
};

export const submissionStatusTone = (status) => {
  if (status === 'graded') return 'forest';
  if (status === 'submitted') return 'gold';
  return 'neutral';
};

export const assessmentStatusTone = (status) => {
  if (status === 'published') return 'forest';
  if (status === 'draft') return 'gold';
  return 'neutral';
};

export const calendarEventTone = (type) => {
  if (type === 'exam') return 'danger';
  if (type === 'deadline') return 'clay';
  if (type === 'holiday') return 'gold';
  if (type === 'lecture' || type === 'event') return 'forest';
  return 'neutral';
};

export const toDateTimeInput = (value) => {
  if (!value) return '';
  const date = value instanceof Date ? value : new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  const pad = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

export const fromDateTimeInput = (value) => {
  if (!value) return null;
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return null;
  return date.toISOString();
};

export const localDateKey = (value) => {
  if (!value) return '';
  const date = value instanceof Date ? value : new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  const pad = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
};

export const calendarMonthBounds = (anchor = new Date()) => {
  const date = anchor instanceof Date ? anchor : new Date(anchor);
  const safe = Number.isNaN(date.getTime()) ? new Date() : date;
  const start = new Date(safe.getFullYear(), safe.getMonth(), 1);
  const end = new Date(safe.getFullYear(), safe.getMonth() + 1, 0);
  return {
    from: localDateKey(start),
    to: localDateKey(end),
  };
};

/**
 * Group calendar/timeline events by their local start day, ascending.
 */
export const groupEventsByDate = (events = []) => {
  const map = new Map();
  (Array.isArray(events) ? events : []).forEach((event) => {
    const key = localDateKey(event?.startsAt) || 'unknown';
    if (!map.has(key)) {
      map.set(key, { key, date: event?.startsAt || null, events: [] });
    }
    map.get(key).events.push(event);
  });
  return Array.from(map.values())
    .map((group) => ({
      ...group,
      events: group.events
        .slice()
        .sort((a, b) => new Date(a?.startsAt || 0).getTime() - new Date(b?.startsAt || 0).getTime()),
    }))
    .sort((a, b) => {
      if (a.key === 'unknown') return 1;
      if (b.key === 'unknown') return -1;
      return a.key.localeCompare(b.key);
    });
};

/* --------------------------------------------------------------------------
 * Question banks
 * ------------------------------------------------------------------------ */

export const emptyQuestionForm = (type = 'single_choice') => {
  const isChoice = CHOICE_QUESTION_TYPES.includes(type);
  return {
    type,
    prompt: '',
    points: '1',
    explanation: '',
    correctAnswer: '',
    caseSensitive: false,
    position: '0',
    options: isChoice
      ? [
          { label: '', isCorrect: true },
          { label: '', isCorrect: false },
        ]
      : [],
  };
};

export const questionFormFromQuestion = (question) => ({
  type: question?.type || 'single_choice',
  prompt: question?.prompt || '',
  points: String(question?.points ?? '1'),
  explanation: question?.explanation || '',
  correctAnswer: question?.correctAnswer || '',
  caseSensitive: Boolean(question?.caseSensitive),
  position: String(question?.position ?? '0'),
  options: Array.isArray(question?.options)
    ? question.options.map((option) => ({
        label: option?.label || '',
        isCorrect: Boolean(option?.isCorrect),
      }))
    : [],
});

export const validateQuestionForm = (form) => {
  const type = form?.type;
  if (!QUESTION_TYPE_OPTIONS.some((item) => item.value === type)) return 'Choose a supported question type.';
  if (!String(form?.prompt || '').trim()) return 'Question prompt is required.';
  const points = Number(form?.points);
  if (!Number.isFinite(points) || points <= 0 || points > 1000) return 'Points must be between 0.1 and 1000.';

  if (type === 'short_answer') {
    if (!String(form?.correctAnswer || '').trim()) return 'Short answer questions require an accepted correct answer.';
    return null;
  }

  if (CHOICE_QUESTION_TYPES.includes(type)) {
    const options = Array.isArray(form?.options) ? form.options : [];
    if (options.length < 2) return 'Choice questions need at least two options.';
    if (options.some((option) => !String(option?.label || '').trim())) return 'Each option needs a label.';
    const correctCount = options.filter((option) => Boolean(option?.isCorrect)).length;
    if (correctCount === 0) return 'Mark at least one option as correct.';
    if (type !== 'multiple_choice' && correctCount !== 1) {
      return 'This question type requires exactly one correct option.';
    }
  }
  return null;
};

export const questionPayloadFromForm = (form) => {
  const type = form?.type || 'single_choice';
  const payload = {
    type,
    prompt: String(form?.prompt || '').trim(),
    points: Number(form?.points),
    explanation: trimOrNull(form?.explanation),
    correct_answer: trimOrNull(form?.correctAnswer),
    case_sensitive: Boolean(form?.caseSensitive),
    position: Number(form?.position || 0),
  };

  if (CHOICE_QUESTION_TYPES.includes(type)) {
    payload.options = (Array.isArray(form?.options) ? form.options : []).map((option) => ({
      label: String(option?.label || '').trim(),
      is_correct: Boolean(option?.isCorrect),
    }));
  }

  return payload;
};

/* --------------------------------------------------------------------------
 * Assessments
 * ------------------------------------------------------------------------ */

export const emptyAssessmentForm = () => ({
  title: '',
  instructions: '',
  type: 'quiz',
  durationMinutes: '',
  startsAt: '',
  endsAt: '',
  maxAttempts: '1',
  passingPercent: '50',
  shuffleQuestions: false,
  showResults: false,
  status: 'draft',
  questions: [],
});

export const assessmentFormFromAssessment = (assessment) => ({
  title: assessment?.title || '',
  instructions: assessment?.instructions || '',
  type: assessment?.type || 'quiz',
  durationMinutes: assessment?.durationMinutes != null ? String(assessment.durationMinutes) : '',
  startsAt: toDateTimeInput(assessment?.startsAt),
  endsAt: toDateTimeInput(assessment?.endsAt),
  maxAttempts: String(assessment?.maxAttempts ?? '1'),
  passingPercent: String(assessment?.passingPercent ?? '50'),
  shuffleQuestions: Boolean(assessment?.shuffleQuestions),
  showResults: Boolean(assessment?.showResults),
  status: assessment?.status || 'draft',
  questions: Array.isArray(assessment?.questions)
    ? assessment.questions.map((question) => ({
        question_id: question.id,
        points: question.assignedPoints != null ? String(question.assignedPoints) : '',
      }))
    : [],
});

export const validateAssessmentForm = (form) => {
  if (!String(form?.title || '').trim()) return 'Assessment title is required.';
  if (form?.startsAt && form?.endsAt) {
    const starts = new Date(form.startsAt).getTime();
    const ends = new Date(form.endsAt).getTime();
    if (Number.isFinite(starts) && Number.isFinite(ends) && ends <= starts) {
      return 'The end time must be after the start time.';
    }
  }
  const maxAttempts = Number(form?.maxAttempts);
  if (!Number.isInteger(maxAttempts) || maxAttempts < 1 || maxAttempts > 20) {
    return 'Max attempts must be between 1 and 20.';
  }
  const passing = Number(form?.passingPercent);
  if (!Number.isFinite(passing) || passing < 0 || passing > 100) {
    return 'Passing percentage must be between 0 and 100.';
  }
  if (form?.durationMinutes !== '' && form?.durationMinutes != null) {
    const duration = Number(form.durationMinutes);
    if (!Number.isInteger(duration) || duration < 1 || duration > 600) {
      return 'Duration must be between 1 and 600 minutes.';
    }
  }
  if (form?.status === 'published' && (!Array.isArray(form?.questions) || form.questions.length === 0)) {
    return 'Add at least one question before publishing this assessment.';
  }
  return null;
};

export const assessmentPayloadFromForm = (form) => {
  const payload = {
    title: String(form?.title || '').trim(),
    instructions: trimOrNull(form?.instructions),
    type: form?.type || 'quiz',
    duration_minutes:
      form?.durationMinutes === '' || form?.durationMinutes === null || form?.durationMinutes === undefined
        ? null
        : Number(form.durationMinutes),
    starts_at: fromDateTimeInput(form?.startsAt),
    ends_at: fromDateTimeInput(form?.endsAt),
    max_attempts: Number(form?.maxAttempts || 1),
    passing_percent: Number(form?.passingPercent ?? 50),
    shuffle_questions: Boolean(form?.shuffleQuestions),
    show_results: Boolean(form?.showResults),
    status: form?.status || 'draft',
  };

  if (Array.isArray(form?.questions)) {
    payload.questions = form.questions
      .filter((row) => row && row.question_id)
      .map((row) => {
        const item = { question_id: row.question_id };
        if (row.points !== '' && row.points !== null && row.points !== undefined) {
          item.points = Number(row.points);
        }
        return item;
      });
  }

  return payload;
};

/* --------------------------------------------------------------------------
 * Student assessment attempts
 * ------------------------------------------------------------------------ */

export const attemptAnswerState = (questions = [], savedAnswers = []) => {
  const savedByQuestion = new Map(
    (Array.isArray(savedAnswers) ? savedAnswers : []).map((answer) => [answer?.questionId, answer]),
  );
  const state = {};
  (Array.isArray(questions) ? questions : []).forEach((question) => {
    const saved = savedByQuestion.get(question.id);
    state[question.id] = {
      selectedOptionIds: Array.isArray(saved?.selectedOptionIds)
        ? saved.selectedOptionIds.map((id) => Number(id))
        : [],
      answerText: saved?.answerText ?? '',
    };
  });
  return state;
};

export const toggleOptionSelection = (question, answer, optionId) => {
  const id = Number(optionId);
  const current = Array.isArray(answer?.selectedOptionIds) ? answer.selectedOptionIds.map(Number) : [];
  if (question?.type === 'multiple_choice') {
    return {
      ...answer,
      selectedOptionIds: current.includes(id) ? current.filter((item) => item !== id) : [...current, id],
    };
  }
  return { ...answer, selectedOptionIds: [id] };
};

export const answerPayloadForQuestion = (question, answer) => {
  const type = question?.type;
  if (CHOICE_QUESTION_TYPES.includes(type)) {
    const selected = Array.isArray(answer?.selectedOptionIds) ? answer.selectedOptionIds.map(Number) : [];
    return {
      question_id: question.id,
      selected_option_ids: type === 'multiple_choice' ? selected : selected.slice(0, 1),
      answer_text: null,
    };
  }
  return {
    question_id: question?.id,
    selected_option_ids: [],
    answer_text: answer?.answerText ?? '',
  };
};

export const isAttemptExpired = (attempt, now = Date.now()) => {
  if (!attempt || attempt.status !== 'in_progress' || !attempt.expiresAt) return false;
  const expires = new Date(attempt.expiresAt).getTime();
  return Number.isFinite(expires) && expires <= Number(now);
};

export const remainingTimeLabel = (expiresAt, now = Date.now()) => {
  if (!expiresAt) return '';
  const expires = new Date(expiresAt).getTime();
  if (!Number.isFinite(expires)) return '';
  const diff = Math.max(0, expires - Number(now));
  const totalSeconds = Math.floor(diff / 1000);
  const hours = Math.floor(totalSeconds / 3600);
  const minutes = Math.floor((totalSeconds % 3600) / 60);
  const seconds = totalSeconds % 60;
  const pad = (n) => String(n).padStart(2, '0');
  return hours > 0 ? `${hours}:${pad(minutes)}:${pad(seconds)}` : `${pad(minutes)}:${pad(seconds)}`;
};

export const isQuestionAnswered = (question, answer) => {
  if (!question) return false;
  if (CHOICE_QUESTION_TYPES.includes(question.type)) {
    return Array.isArray(answer?.selectedOptionIds) && answer.selectedOptionIds.length > 0;
  }
  return String(answer?.answerText || '').trim() !== '';
};

/* --------------------------------------------------------------------------
 * Permissions matrix
 * ------------------------------------------------------------------------ */

export const setPermissionValue = (matrix, role, permission, allowed) => {
  if (!matrix || !matrix.roles || !Array.isArray(matrix.roles[role])) return matrix;
  return {
    ...matrix,
    roles: {
      ...matrix.roles,
      [role]: matrix.roles[role].map((row) => (
        row.permission === permission && row.editable ? { ...row, allowed: Boolean(allowed) } : row
      )),
    },
  };
};

export const changedPermissions = (original, current) => {
  const rows = [];
  const roles = Object.keys(current?.roles || {});
  roles.forEach((role) => {
    const originalRows = new Map(
      (original?.roles?.[role] || []).map((row) => [row.permission, Boolean(row.allowed)]),
    );
    (current.roles[role] || []).forEach((row) => {
      if (!row.editable) return;
      if (originalRows.get(row.permission) !== Boolean(row.allowed)) {
        rows.push({ role, permission: row.permission, allowed: Boolean(row.allowed) });
      }
    });
  });
  return rows;
};

/* --------------------------------------------------------------------------
 * Admin helpers
 * ------------------------------------------------------------------------ */

export const reportTypeLabel = (type) => REPORT_TYPES.find((item) => item.key === type)?.label || humanize(type);

export const academicUnitDefaults = (resource) => {
  if (resource === 'faculties') return { name: '', code: '', description: '' };
  if (resource === 'departments') return { faculty_id: '', name: '', code: '', description: '' };
  if (resource === 'programs') return { department_id: '', name: '', code: '', degree_type: 'Bachelor', duration_years: '', description: '' };
  if (resource === 'sessions') return { name: '', starts_on: '', ends_on: '', status: 'active', is_current: false };
  if (resource === 'semesters') return { academic_session_id: '', name: '', sequence: '1', starts_on: '', ends_on: '', is_current: false };
  return {};
};

export const academicUnitPayload = (resource, form) => {
  if (resource === 'faculties') {
    return { name: String(form.name || '').trim(), code: String(form.code || '').trim(), description: trimOrNull(form.description) };
  }
  if (resource === 'departments') {
    return {
      faculty_id: form.faculty_id,
      name: String(form.name || '').trim(),
      code: String(form.code || '').trim(),
      description: trimOrNull(form.description),
    };
  }
  if (resource === 'programs') {
    return {
      department_id: form.department_id,
      name: String(form.name || '').trim(),
      code: String(form.code || '').trim(),
      degree_type: form.degree_type || 'Bachelor',
      duration_years:
        form.duration_years === '' || form.duration_years === null || form.duration_years === undefined
          ? null
          : Number(form.duration_years),
      description: trimOrNull(form.description),
    };
  }
  if (resource === 'sessions') {
    return {
      name: String(form.name || '').trim(),
      starts_on: form.starts_on,
      ends_on: form.ends_on,
      status: form.status || 'active',
      is_current: Boolean(form.is_current),
    };
  }
  if (resource === 'semesters') {
    return {
      academic_session_id: form.academic_session_id,
      name: String(form.name || '').trim(),
      sequence: Number(form.sequence || 1),
      starts_on: form.starts_on,
      ends_on: form.ends_on,
      is_current: Boolean(form.is_current),
    };
  }
  return {};
};

export const academicUnitFormFromItem = (resource, item) => {
  if (resource === 'faculties') {
    return { name: item?.name || '', code: item?.code || '', description: item?.description || '' };
  }
  if (resource === 'departments') {
    return {
      faculty_id: item?.facultyId || '',
      name: item?.name || '',
      code: item?.code || '',
      description: item?.description || '',
    };
  }
  if (resource === 'programs') {
    return {
      department_id: item?.departmentId || '',
      name: item?.name || '',
      code: item?.code || '',
      degree_type: item?.degreeType || 'Bachelor',
      duration_years: item?.durationYears != null ? String(item.durationYears) : '',
      description: item?.description || '',
    };
  }
  if (resource === 'sessions') {
    return {
      name: item?.name || '',
      starts_on: item?.startsOn || '',
      ends_on: item?.endsOn || '',
      status: item?.status || 'active',
      is_current: Boolean(item?.isCurrent),
    };
  }
  if (resource === 'semesters') {
    return {
      academic_session_id: item?.academicSessionId || item?.academicSession?.id || '',
      name: item?.name || '',
      sequence: String(item?.sequence ?? '1'),
      starts_on: item?.startsOn || '',
      ends_on: item?.endsOn || '',
      is_current: Boolean(item?.isCurrent),
    };
  }
  return {};
};

export const calendarEventFormFromItem = (event) => ({
  title: event?.title || '',
  description: event?.description || '',
  type: event?.type || 'event',
  startsAt: toDateTimeInput(event?.startsAt),
  endsAt: toDateTimeInput(event?.endsAt),
  allDay: Boolean(event?.allDay),
  location: event?.location || '',
  audience: event?.audience || 'all',
  isPublished: event?.isPublished !== false,
  courseId: event?.courseId || '',
  semesterId: event?.semesterId || '',
  academicSessionId: event?.academicSessionId || '',
});

export const emptyCalendarEventForm = () => ({
  title: '',
  description: '',
  type: 'event',
  startsAt: '',
  endsAt: '',
  allDay: false,
  location: '',
  audience: 'all',
  isPublished: true,
  courseId: '',
  semesterId: '',
  academicSessionId: '',
});

export const calendarEventPayloadFromForm = (form) => ({
  title: String(form?.title || '').trim(),
  description: trimOrNull(form?.description),
  type: form?.type || 'event',
  starts_at: fromDateTimeInput(form?.startsAt),
  ends_at: form?.endsAt ? fromDateTimeInput(form.endsAt) : null,
  all_day: Boolean(form?.allDay),
  location: trimOrNull(form?.location),
  audience: form?.audience || 'all',
  is_published: Boolean(form?.isPublished),
  course_id: trimOrNull(form?.courseId),
  semester_id: trimOrNull(form?.semesterId),
  academic_session_id: trimOrNull(form?.academicSessionId),
});
