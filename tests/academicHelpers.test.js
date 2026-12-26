import test from 'node:test';
import assert from 'node:assert/strict';
import {
  ACADEMIC_RESOURCES,
  ATTENDANCE_STATUSES,
  CALENDAR_EVENT_TYPES,
  QUESTION_TYPE_OPTIONS,
  REPORT_TYPES,
  academicUnitDefaults,
  academicUnitFormFromItem,
  academicUnitPayload,
  answerPayloadForQuestion,
  approvalTone,
  assessmentFormFromAssessment,
  assessmentPayloadFromForm,
  assessmentStatusTone,
  attemptAnswerState,
  attendanceTone,
  calendarEventFormFromItem,
  calendarEventPayloadFromForm,
  calendarEventTone,
  calendarMonthBounds,
  changedPermissions,
  emptyAssessmentForm,
  emptyCalendarEventForm,
  emptyQuestionForm,
  formatFileSize,
  formatGpa,
  formatPercent,
  formatScore,
  groupEventsByDate,
  humanize,
  isAttemptExpired,
  isQuestionAnswered,
  localDateKey,
  questionFormFromQuestion,
  questionPayloadFromForm,
  remainingTimeLabel,
  reportTypeLabel,
  setPermissionValue,
  submissionStatusTone,
  toDateTimeInput,
  toggleOptionSelection,
  trimOrNull,
  validateAssessmentForm,
  validateQuestionForm,
} from '../src/Components/Academics/academicHelpers.js';

test('shared option catalogs expose the expected values', () => {
  assert.ok(QUESTION_TYPE_OPTIONS.some((item) => item.value === 'single_choice'));
  assert.ok(QUESTION_TYPE_OPTIONS.some((item) => item.value === 'essay'));
  assert.equal(ATTENDANCE_STATUSES.length, 4);
  assert.ok(CALENDAR_EVENT_TYPES.includes('exam'));
  assert.ok(ACADEMIC_RESOURCES.some((item) => item.key === 'programs'));
  assert.ok(REPORT_TYPES.some((item) => item.key === 'assessments'));
  assert.equal(reportTypeLabel('grades'), 'Grades');
  assert.equal(reportTypeLabel('unknown_type'), 'Unknown Type');
});

test('formatting helpers handle values, empty input and fallbacks', () => {
  assert.equal(formatFileSize(0), '');
  assert.equal(formatFileSize(512), '512 B');
  assert.equal(formatFileSize(2048), '2.0 KB');
  assert.equal(formatFileSize(5 * 1024 * 1024), '5.0 MB');

  assert.equal(formatPercent(87.654), '87.7%');
  assert.equal(formatPercent(null), '—');
  assert.equal(formatPercent(undefined, 'N/A'), 'N/A');

  assert.equal(formatGpa('3.456'), '3.46');
  assert.equal(formatGpa(null), '—');
  assert.equal(formatScore(8, 10), '8 / 10');
  assert.equal(formatScore(8, null), '8');
  assert.equal(formatScore('', 10), '—');

  assert.equal(humanize('multiple_choice'), 'Multiple Choice');
  assert.equal(humanize('in-progress'), 'In Progress');
  assert.equal(humanize(''), '');
  assert.equal(trimOrNull('  hello  '), 'hello');
  assert.equal(trimOrNull('   '), null);
  assert.equal(trimOrNull(null), null);
});

test('tone helpers map every status consistently', () => {
  assert.equal(attendanceTone('present'), 'forest');
  assert.equal(attendanceTone('late'), 'gold');
  assert.equal(attendanceTone('absent'), 'danger');
  assert.equal(attendanceTone('excused'), 'neutral');
  assert.equal(approvalTone('approved'), 'forest');
  assert.equal(approvalTone('pending'), 'gold');
  assert.equal(approvalTone('rejected'), 'danger');
  assert.equal(submissionStatusTone('graded'), 'forest');
  assert.equal(assessmentStatusTone('published'), 'forest');
  assert.equal(assessmentStatusTone('draft'), 'gold');
  assert.equal(calendarEventTone('exam'), 'danger');
  assert.equal(calendarEventTone('deadline'), 'clay');
  assert.equal(calendarEventTone('holiday'), 'gold');
  assert.equal(calendarEventTone('lecture'), 'forest');
  assert.equal(calendarEventTone('other'), 'neutral');
});

test('question form validation enforces type-specific rules', () => {
  assert.equal(validateQuestionForm(null), 'Choose a supported question type.');

  const validSingle = {
    ...emptyQuestionForm('single_choice'),
    prompt: 'Capital of France?',
    points: '2',
    options: [
      { label: 'Paris', isCorrect: true },
      { label: 'Lyon', isCorrect: false },
    ],
  };
  assert.equal(validateQuestionForm(validSingle), null);

  assert.equal(
    validateQuestionForm({ ...validSingle, prompt: '   ' }),
    'Question prompt is required.',
  );
  assert.equal(
    validateQuestionForm({ ...validSingle, points: '0' }),
    'Points must be between 0.1 and 1000.',
  );
  assert.equal(
    validateQuestionForm({ ...validSingle, points: '1001' }),
    'Points must be between 0.1 and 1000.',
  );
  assert.equal(
    validateQuestionForm({ ...validSingle, options: [{ label: 'Paris', isCorrect: true }] }),
    'Choice questions need at least two options.',
  );
  assert.equal(
    validateQuestionForm({
      ...validSingle,
      options: [
        { label: 'Paris', isCorrect: false },
        { label: '', isCorrect: false },
      ],
    }),
    'Each option needs a label.',
  );
  assert.equal(
    validateQuestionForm({
      ...validSingle,
      options: [
        { label: 'Paris', isCorrect: false },
        { label: 'Lyon', isCorrect: false },
      ],
    }),
    'Mark at least one option as correct.',
  );
  assert.equal(
    validateQuestionForm({
      ...validSingle,
      options: [
        { label: 'Paris', isCorrect: true },
        { label: 'Lyon', isCorrect: true },
      ],
    }),
    'This question type requires exactly one correct option.',
  );

  const multiple = {
    ...validSingle,
    type: 'multiple_choice',
    options: [
      { label: 'Paris', isCorrect: true },
      { label: 'Lyon', isCorrect: true },
    ],
  };
  assert.equal(validateQuestionForm(multiple), null);

  const trueFalse = {
    ...validSingle,
    type: 'true_false',
    options: [
      { label: 'True', isCorrect: true },
      { label: 'False', isCorrect: false },
    ],
  };
  assert.equal(validateQuestionForm(trueFalse), null);

  const shortAnswer = {
    ...emptyQuestionForm('short_answer'),
    prompt: 'What is 2 + 2?',
    correctAnswer: '4',
  };
  assert.equal(validateQuestionForm(shortAnswer), null);
  assert.equal(
    validateQuestionForm({ ...shortAnswer, correctAnswer: '  ' }),
    'Short answer questions require an accepted correct answer.',
  );

  const essay = { ...emptyQuestionForm('essay'), prompt: 'Discuss the causes.' };
  assert.equal(validateQuestionForm(essay), null);
});

test('question payload and form mapping use API field names', () => {
  const payload = questionPayloadFromForm({
    type: 'multiple_choice',
    prompt: '  Select fruits  ',
    points: '3.5',
    explanation: '  ',
    correctAnswer: '',
    caseSensitive: true,
    position: '2',
    options: [
      { label: ' Apple ', isCorrect: true },
      { label: 'Carrot', isCorrect: false },
    ],
  });
  assert.deepEqual(payload, {
    type: 'multiple_choice',
    prompt: 'Select fruits',
    points: 3.5,
    explanation: null,
    correct_answer: null,
    case_sensitive: true,
    position: 2,
    options: [
      { label: 'Apple', is_correct: true },
      { label: 'Carrot', is_correct: false },
    ],
  });

  const textPayload = questionPayloadFromForm({
    type: 'short_answer',
    prompt: '2 + 2',
    points: '1',
    correctAnswer: '4',
    position: '',
  });
  assert.equal(textPayload.correct_answer, '4');
  assert.equal(textPayload.options, undefined);
  assert.equal(textPayload.position, 0);

  const restored = questionFormFromQuestion({
    type: 'multiple_choice',
    prompt: 'Pick one',
    points: 4,
    explanation: 'Because',
    correctAnswer: null,
    caseSensitive: true,
    position: 1,
    options: [{ label: 'A', isCorrect: true }, { label: 'B', isCorrect: false }],
  });
  assert.equal(restored.points, '4');
  assert.equal(restored.position, '1');
  assert.equal(restored.options.length, 2);
  assert.equal(restored.options[0].isCorrect, true);
});

test('assessment validation and payload mapping cover publish and scheduling rules', () => {
  const base = emptyAssessmentForm();
  assert.equal(validateAssessmentForm({ ...base, title: ' ' }), 'Assessment title is required.');
  assert.equal(validateAssessmentForm({ ...base, title: 'Quiz 1' }), null);

  assert.equal(
    validateAssessmentForm({
      ...base,
      title: 'Quiz 1',
      startsAt: '2026-05-10T10:00',
      endsAt: '2026-05-10T09:00',
    }),
    'The end time must be after the start time.',
  );

  assert.equal(
    validateAssessmentForm({ ...base, title: 'Quiz 1', maxAttempts: '0' }),
    'Max attempts must be between 1 and 20.',
  );
  assert.equal(
    validateAssessmentForm({ ...base, title: 'Quiz 1', maxAttempts: '21' }),
    'Max attempts must be between 1 and 20.',
  );
  assert.equal(
    validateAssessmentForm({ ...base, title: 'Quiz 1', maxAttempts: '1.5' }),
    'Max attempts must be between 1 and 20.',
  );
  assert.equal(
    validateAssessmentForm({ ...base, title: 'Quiz 1', passingPercent: '101' }),
    'Passing percentage must be between 0 and 100.',
  );
  assert.equal(
    validateAssessmentForm({ ...base, title: 'Quiz 1', passingPercent: '-1' }),
    'Passing percentage must be between 0 and 100.',
  );
  assert.equal(
    validateAssessmentForm({ ...base, title: 'Quiz 1', durationMinutes: '0' }),
    'Duration must be between 1 and 600 minutes.',
  );
  assert.equal(
    validateAssessmentForm({ ...base, title: 'Quiz 1', durationMinutes: '601' }),
    'Duration must be between 1 and 600 minutes.',
  );
  assert.equal(
    validateAssessmentForm({ ...base, title: 'Quiz 1', status: 'published', questions: [] }),
    'Add at least one question before publishing this assessment.',
  );
  assert.equal(
    validateAssessmentForm({
      ...base,
      title: 'Quiz 1',
      status: 'published',
      questions: [{ question_id: 'q1', points: '' }],
    }),
    null,
  );

  const payload = assessmentPayloadFromForm({
    ...base,
    title: '  Midterm  ',
    instructions: '  ',
    type: 'exam',
    durationMinutes: '90',
    startsAt: '2026-05-10T10:00',
    endsAt: '2026-05-10T12:00',
    maxAttempts: '2',
    passingPercent: '60',
    shuffleQuestions: true,
    showResults: true,
    status: 'published',
    questions: [
      { question_id: 'q1', points: '5' },
      { question_id: 'q2', points: '' },
      { question_id: '', points: '3' },
    ],
  });
  assert.equal(payload.title, 'Midterm');
  assert.equal(payload.instructions, null);
  assert.equal(payload.type, 'exam');
  assert.equal(payload.duration_minutes, 90);
  assert.equal(payload.max_attempts, 2);
  assert.equal(payload.passing_percent, 60);
  assert.equal(payload.shuffle_questions, true);
  assert.equal(payload.show_results, true);
  assert.equal(payload.status, 'published');
  assert.deepEqual(payload.questions, [
    { question_id: 'q1', points: 5 },
    { question_id: 'q2' },
  ]);
  assert.equal(new Date(payload.starts_at).getTime(), new Date('2026-05-10T10:00').getTime());
  assert.equal(new Date(payload.ends_at).getTime(), new Date('2026-05-10T12:00').getTime());

  const draftPayload = assessmentPayloadFromForm({ ...base, title: 'Draft', durationMinutes: '' });
  assert.equal(draftPayload.duration_minutes, null);
  assert.equal(draftPayload.starts_at, null);
  assert.equal(draftPayload.ends_at, null);
  assert.deepEqual(draftPayload.questions, []);

  const form = assessmentFormFromAssessment({
    title: 'Final',
    instructions: 'Read carefully',
    type: 'exam',
    durationMinutes: 120,
    startsAt: '2026-06-01T09:00:00.000Z',
    endsAt: '2026-06-01T11:00:00.000Z',
    maxAttempts: 3,
    passingPercent: 70,
    shuffleQuestions: true,
    showResults: false,
    status: 'published',
    questions: [{ id: 'q1', assignedPoints: 10 }],
  });
  assert.equal(form.title, 'Final');
  assert.equal(form.durationMinutes, '120');
  assert.equal(form.startsAt, toDateTimeInput('2026-06-01T09:00:00.000Z'));
  assert.equal(form.maxAttempts, '3');
  assert.equal(form.status, 'published');
  assert.deepEqual(form.questions, [{ question_id: 'q1', points: '10' }]);
});

test('attempt answer helpers handle choice, text and expiry state', () => {
  const state = attemptAnswerState(
    [
      { id: 'q1', type: 'single_choice' },
      { id: 'q2', type: 'short_answer' },
    ],
    [{ questionId: 'q1', selectedOptionIds: ['11', '12'], answerText: '' }],
  );
  assert.deepEqual(state.q1.selectedOptionIds, [11, 12]);
  assert.equal(state.q2.answerText, '');

  const single = toggleOptionSelection({ type: 'single_choice' }, { selectedOptionIds: [11] }, '12');
  assert.deepEqual(single.selectedOptionIds, [12]);

  const multiQuestion = { type: 'multiple_choice' };
  let multi = toggleOptionSelection(multiQuestion, { selectedOptionIds: [] }, 1);
  multi = toggleOptionSelection(multiQuestion, multi, 2);
  assert.deepEqual(multi.selectedOptionIds, [1, 2]);
  multi = toggleOptionSelection(multiQuestion, multi, 1);
  assert.deepEqual(multi.selectedOptionIds, [2]);

  assert.deepEqual(
    answerPayloadForQuestion({ id: 'q1', type: 'single_choice' }, { selectedOptionIds: [5, 6] }),
    { question_id: 'q1', selected_option_ids: [5], answer_text: null },
  );
  assert.deepEqual(
    answerPayloadForQuestion({ id: 'q2', type: 'multiple_choice' }, { selectedOptionIds: [5, 6] }),
    { question_id: 'q2', selected_option_ids: [5, 6], answer_text: null },
  );
  assert.deepEqual(
    answerPayloadForQuestion({ id: 'q3', type: 'essay' }, { answerText: 'My essay' }),
    { question_id: 'q3', selected_option_ids: [], answer_text: 'My essay' },
  );

  const now = Date.parse('2026-05-10T10:00:00.000Z');
  assert.equal(isAttemptExpired({ status: 'in_progress', expiresAt: '2026-05-10T10:05:00.000Z' }, now), false);
  assert.equal(isAttemptExpired({ status: 'in_progress', expiresAt: '2026-05-10T10:00:00.000Z' }, now), true);
  assert.equal(isAttemptExpired({ status: 'submitted', expiresAt: '2026-05-10T09:00:00.000Z' }, now), false);
  assert.equal(isAttemptExpired({ status: 'in_progress', expiresAt: null }, now), false);

  assert.equal(remainingTimeLabel('2026-05-10T10:00:00.000Z', now), '00:00');
  assert.equal(remainingTimeLabel('2026-05-10T10:01:05.000Z', now), '01:05');
  assert.equal(remainingTimeLabel('2026-05-10T11:02:03.000Z', now), '1:02:03');
  assert.equal(remainingTimeLabel('2026-05-10T09:00:00.000Z', now), '00:00');
  assert.equal(remainingTimeLabel(null, now), '');

  assert.equal(isQuestionAnswered({ type: 'single_choice' }, { selectedOptionIds: [1] }), true);
  assert.equal(isQuestionAnswered({ type: 'single_choice' }, { selectedOptionIds: [] }), false);
  assert.equal(isQuestionAnswered({ type: 'essay' }, { answerText: '  ' }), false);
  assert.equal(isQuestionAnswered({ type: 'essay' }, { answerText: 'Answer' }), true);
  assert.equal(isQuestionAnswered(null, { answerText: 'Answer' }), false);
});

test('permission helpers only mutate editable rows and diff real changes', () => {
  const original = {
    roles: {
      instructor: [
        { permission: 'manage_courses', allowed: true, editable: true },
        { permission: 'view_reports', allowed: false, editable: true },
      ],
      admin: [
        { permission: 'manage_roles', allowed: true, editable: false },
      ],
    },
  };

  const updated = setPermissionValue(original, 'instructor', 'view_reports', true);
  assert.equal(updated.roles.instructor[1].allowed, true);
  assert.equal(original.roles.instructor[1].allowed, false);

  const protectedUpdate = setPermissionValue(updated, 'admin', 'manage_roles', false);
  assert.equal(protectedUpdate.roles.admin[0].allowed, true);

  assert.deepEqual(changedPermissions(original, updated), [
    { role: 'instructor', permission: 'view_reports', allowed: true },
  ]);

  const tampered = {
    roles: {
      ...updated.roles,
      admin: [{ permission: 'manage_roles', allowed: false, editable: false }],
    },
  };
  assert.deepEqual(changedPermissions(original, tampered), [
    { role: 'instructor', permission: 'view_reports', allowed: true },
  ]);

  assert.equal(setPermissionValue(original, 'student', 'x', true), original);
  assert.deepEqual(changedPermissions(original, original), []);
});

test('academic unit helpers map defaults, payloads and existing records per resource', () => {
  assert.deepEqual(academicUnitDefaults('faculties'), { name: '', code: '', description: '' });
  assert.equal(academicUnitDefaults('programs').degree_type, 'Bachelor');
  assert.equal(academicUnitDefaults('sessions').status, 'active');
  assert.equal(academicUnitDefaults('semesters').sequence, '1');
  assert.deepEqual(academicUnitDefaults('unknown'), {});

  assert.deepEqual(
    academicUnitPayload('faculties', { name: ' Science ', code: ' SCI ', description: '  ' }),
    { name: 'Science', code: 'SCI', description: null },
  );
  assert.deepEqual(
    academicUnitPayload('programs', {
      department_id: 'd1',
      name: 'Computer Science',
      code: 'CS',
      degree_type: 'Bachelor',
      duration_years: '4',
      description: 'Degree',
    }),
    {
      department_id: 'd1',
      name: 'Computer Science',
      code: 'CS',
      degree_type: 'Bachelor',
      duration_years: 4,
      description: 'Degree',
    },
  );
  assert.equal(
    academicUnitPayload('programs', {
      department_id: 'd1',
      name: 'CS',
      code: 'CS',
      degree_type: 'Master',
      duration_years: '',
    }).duration_years,
    null,
  );
  assert.deepEqual(
    academicUnitPayload('sessions', {
      name: '2026/2027',
      starts_on: '2026-09-01',
      ends_on: '2027-06-30',
      status: 'upcoming',
      is_current: 1,
    }),
    {
      name: '2026/2027',
      starts_on: '2026-09-01',
      ends_on: '2027-06-30',
      status: 'upcoming',
      is_current: true,
    },
  );
  assert.deepEqual(
    academicUnitPayload('semesters', {
      academic_session_id: 's1',
      name: 'Harmattan',
      sequence: '1',
      starts_on: '2026-09-01',
      ends_on: '2027-01-15',
      is_current: true,
    }),
    {
      academic_session_id: 's1',
      name: 'Harmattan',
      sequence: 1,
      starts_on: '2026-09-01',
      ends_on: '2027-01-15',
      is_current: true,
    },
  );

  const forms = {
    faculties: academicUnitFormFromItem('faculties', { name: 'Science', code: 'SCI', description: 'Desc' }),
    departments: academicUnitFormFromItem('departments', { facultyId: 'f1', name: 'Physics', code: 'PHY' }),
    programs: academicUnitFormFromItem('programs', {
      departmentId: 'd1',
      name: 'Computer Science',
      code: 'CS',
      degreeType: 'Bachelor',
      durationYears: 4,
    }),
    sessions: academicUnitFormFromItem('sessions', {
      name: '2026/2027',
      startsOn: '2026-09-01',
      endsOn: '2027-06-30',
      status: 'active',
      isCurrent: true,
    }),
    semesters: academicUnitFormFromItem('semesters', {
      academicSessionId: 's1',
      name: 'Harmattan',
      sequence: 1,
      startsOn: '2026-09-01',
      endsOn: '2027-01-15',
      isCurrent: false,
    }),
  };

  assert.equal(forms.faculties.name, 'Science');
  assert.equal(forms.departments.faculty_id, 'f1');
  assert.equal(forms.programs.department_id, 'd1');
  assert.equal(forms.programs.duration_years, '4');
  assert.equal(forms.sessions.starts_on, '2026-09-01');
  assert.equal(forms.sessions.is_current, true);
  assert.equal(forms.semesters.academic_session_id, 's1');
  assert.equal(forms.semesters.sequence, '1');

  const semesterFallback = academicUnitFormFromItem('semesters', {
    academicSession: { id: 's2' },
    name: 'Rain',
  });
  assert.equal(semesterFallback.academic_session_id, 's2');
  assert.equal(semesterFallback.sequence, '1');
});

test('calendar event helpers round-trip and build clean API payloads', () => {
  const empty = emptyCalendarEventForm();
  assert.equal(empty.type, 'event');
  assert.equal(empty.audience, 'all');
  assert.equal(empty.isPublished, true);
  assert.equal(empty.startsAt, '');

  const isoStart = '2026-07-01T09:30:00.000Z';
  const isoEnd = '2026-07-01T11:00:00.000Z';
  const form = calendarEventFormFromItem({
    title: 'Exam',
    description: 'Bring ID',
    type: 'exam',
    startsAt: isoStart,
    endsAt: isoEnd,
    allDay: false,
    location: 'Hall A',
    audience: 'students',
    isPublished: false,
    courseId: 'c1',
    semesterId: 's1',
    academicSessionId: 'as1',
  });
  assert.equal(form.title, 'Exam');
  assert.equal(form.startsAt, toDateTimeInput(isoStart));
  assert.equal(form.isPublished, false);
  assert.equal(form.courseId, 'c1');

  const payload = calendarEventPayloadFromForm({
    ...form,
    title: '  Exam  ',
    location: '   ',
    courseId: '',
    endsAt: '',
  });
  assert.equal(payload.title, 'Exam');
  assert.equal(payload.description, 'Bring ID');
  assert.equal(payload.type, 'exam');
  assert.equal(payload.location, null);
  assert.equal(payload.ends_at, null);
  assert.equal(payload.course_id, null);
  assert.equal(payload.is_published, false);
  assert.equal(new Date(payload.starts_at).getTime(), new Date(isoStart).getTime());
  assert.equal(calendarEventFormFromItem({ isPublished: true }).isPublished, true);
  assert.equal(calendarEventFormFromItem({ isPublished: undefined }).isPublished, true);
});

test('calendar date utilities build month bounds, date keys and grouped event lists', () => {
  const bounds = calendarMonthBounds(new Date(2026, 1, 15));
  assert.equal(bounds.from, '2026-02-01');
  assert.equal(bounds.to, '2026-02-28');

  assert.equal(localDateKey(new Date(2026, 11, 31, 23, 30)), '2026-12-31');
  assert.equal(localDateKey(null), '');

  const events = [
    { id: 'b', startsAt: new Date(2026, 4, 2, 12, 0).toISOString(), title: 'Later day' },
    { id: 'a', startsAt: new Date(2026, 4, 1, 15, 0).toISOString(), title: 'Afternoon' },
    { id: 'c', startsAt: new Date(2026, 4, 1, 9, 0).toISOString(), title: 'Morning' },
    { id: 'd', startsAt: null, title: 'Unknown' },
  ];
  const grouped = groupEventsByDate(events);
  assert.equal(grouped.length, 3);
  assert.equal(grouped[0].key, '2026-05-01');
  assert.deepEqual(grouped[0].events.map((item) => item.id), ['c', 'a']);
  assert.equal(grouped[1].key, '2026-05-02');
  assert.equal(grouped[2].key, 'unknown');
  assert.deepEqual(groupEventsByDate([]), []);
});
