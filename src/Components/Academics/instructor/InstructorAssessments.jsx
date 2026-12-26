import React, { useMemo, useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { SectionCard } from '../../ui/DashboardBits';
import { IconArrowRight, IconAward, IconPlus } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcModal,
  AcPager,
} from '../academicUi';
import {
  ASSESSMENT_STATUS_OPTIONS,
  ASSESSMENT_TYPE_OPTIONS,
  assessmentFormFromAssessment,
  assessmentPayloadFromForm,
  attemptStatusTone,
  emptyAssessmentForm,
  formatDateTimeShort,
  formatPercent,
  formatScore,
  humanize,
  assessmentStatusTone,
  trimOrNull,
  validateAssessmentForm,
} from '../academicHelpers';
import { useAcademicLoad } from '../useAcademicLoad';

const QUESTIONS_LOCKED_MESSAGE = 'Questions are locked because students have already started attempts.';

const AssessmentEditorModal = ({ token, mode, assessment, courseOptions, onClose, onSaved }) => {
  const editing = mode === 'edit';
  const questionsLocked = editing && Number(assessment?.attemptsCount || 0) > 0;
  const [courseId, setCourseId] = useState(assessment?.course?.id || courseOptions[0]?.id || '');
  const [form, setForm] = useState(() =>
    editing ? assessmentFormFromAssessment(assessment) : emptyAssessmentForm(),
  );
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const banksState = useAcademicLoad(
    () => {
      if (!courseId) return Promise.resolve({ items: [] });
      return academicApi.listQuestionBanks(token, { course: courseId, per_page: 50 });
    },
    [token, courseId],
    { initial: { items: [] } },
  );

  const pickerQuestions = useMemo(() => {
    const banks = Array.isArray(banksState.data?.items) ? banksState.data.items : [];
    const rows = [];
    banks.forEach((bank) => {
      (Array.isArray(bank.questions) ? bank.questions : []).forEach((question) => {
        rows.push({ ...question, bankTitle: bank.title });
      });
    });
    return rows;
  }, [banksState.data]);

  const questionIndex = useMemo(() => {
    const map = new Map();
    (Array.isArray(assessment?.questions) ? assessment.questions : []).forEach((question) => {
      map.set(question.id, { ...question, bankTitle: 'Assessment' });
    });
    pickerQuestions.forEach((question) => map.set(question.id, question));
    return map;
  }, [assessment, pickerQuestions]);

  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  const changeCourse = (value) => {
    setCourseId(value);
    setForm((current) => ({ ...current, questions: [] }));
  };

  const isSelected = (questionId) => (form.questions || []).some((row) => row.question_id === questionId);

  const toggleQuestion = (question, checked) => {
    setForm((current) => {
      const existing = current.questions || [];
      if (!checked) {
        return { ...current, questions: existing.filter((row) => row.question_id !== question.id) };
      }
      if (existing.some((row) => row.question_id === question.id)) return current;
      return {
        ...current,
        questions: [
          ...existing,
          { question_id: question.id, points: question.points != null ? String(question.points) : '' },
        ],
      };
    });
  };

  const setQuestionPoints = (questionId, value) => {
    setForm((current) => ({
      ...current,
      questions: (current.questions || []).map((row) => (
        row.question_id === questionId ? { ...row, points: value } : row
      )),
    }));
  };

  const removeQuestion = (questionId) => {
    setForm((current) => ({
      ...current,
      questions: (current.questions || []).filter((row) => row.question_id !== questionId),
    }));
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    if (!editing && !courseId) {
      setError('Select a course for this assessment.');
      return;
    }
    const validation = validateAssessmentForm(form);
    if (validation) {
      setError(validation);
      return;
    }
    setSaving(true);
    try {
      const payload = assessmentPayloadFromForm(form);
      if (questionsLocked) {
        delete payload.questions;
      }
      if (editing) {
        await academicApi.updateAssessment(token, assessment.id, payload);
      } else {
        await academicApi.createAssessment(token, courseId, payload);
      }
      onSaved(editing ? 'Assessment updated successfully.' : 'Assessment created successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save the assessment.'));
    } finally {
      setSaving(false);
    }
  };

  const selectedQuestions = Array.isArray(form.questions) ? form.questions : [];

  return (
    <AcModal open title={editing ? 'Edit assessment' : 'New assessment'} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}

        {editing ? (
          <p className="acadItem__sub">
            Course: <strong>{[assessment?.course?.courseCode, assessment?.course?.title].filter(Boolean).join(' · ') || 'Course'}</strong>
            {questionsLocked ? ' · Questions locked' : ''}
          </p>
        ) : (
          <AcField label="Course" htmlFor="assessment-editor-course" required>
            <select
              id="assessment-editor-course"
              className="ui-input"
              value={courseId}
              onChange={(event) => changeCourse(event.target.value)}
              required
            >
              {courseOptions.length === 0 ? <option value="">No courses available</option> : null}
              {courseOptions.map((course) => (
                <option key={course.id} value={course.id}>
                  {[course.courseCode, course.title].filter(Boolean).join(' · ')}
                </option>
              ))}
            </select>
          </AcField>
        )}

        <AcField label="Title" htmlFor="assessment-editor-title" required>
          <input
            id="assessment-editor-title"
            className="ui-input"
            type="text"
            maxLength={255}
            value={form.title}
            onChange={(event) => update('title', event.target.value)}
            required
          />
        </AcField>

        <AcField label="Instructions" htmlFor="assessment-editor-instructions">
          <textarea
            id="assessment-editor-instructions"
            className="ui-input"
            rows={3}
            maxLength={20000}
            value={form.instructions}
            onChange={(event) => update('instructions', event.target.value)}
            placeholder="Optional guidance shown to students before they begin..."
          />
        </AcField>

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Type" htmlFor="assessment-editor-type">
            <select id="assessment-editor-type" className="ui-input" value={form.type} onChange={(event) => update('type', event.target.value)}>
              {ASSESSMENT_TYPE_OPTIONS.map((option) => (
                <option key={option.value} value={option.value}>{option.label}</option>
              ))}
            </select>
          </AcField>
          <AcField label="Status" htmlFor="assessment-editor-status">
            <select id="assessment-editor-status" className="ui-input" value={form.status} onChange={(event) => update('status', event.target.value)}>
              {ASSESSMENT_STATUS_OPTIONS.map((option) => (
                <option key={option.value} value={option.value}>{option.label}</option>
              ))}
            </select>
          </AcField>
          <AcField label="Duration (minutes)" htmlFor="assessment-editor-duration" hint="Leave blank for an untimed assessment.">
            <input
              id="assessment-editor-duration"
              className="ui-input"
              type="number"
              min="1"
              max="600"
              step="1"
              value={form.durationMinutes}
              onChange={(event) => update('durationMinutes', event.target.value)}
            />
          </AcField>
        </div>

        <div className="acadFormGrid">
          <AcField label="Opens at" htmlFor="assessment-editor-starts" hint="Optional. Leave blank to allow attempts anytime.">
            <input
              id="assessment-editor-starts"
              className="ui-input"
              type="datetime-local"
              value={form.startsAt}
              onChange={(event) => update('startsAt', event.target.value)}
            />
          </AcField>
          <AcField label="Closes at" htmlFor="assessment-editor-ends" hint="Optional. Must be after the opening time.">
            <input
              id="assessment-editor-ends"
              className="ui-input"
              type="datetime-local"
              value={form.endsAt}
              onChange={(event) => update('endsAt', event.target.value)}
            />
          </AcField>
        </div>

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Max attempts" htmlFor="assessment-editor-attempts" required>
            <input
              id="assessment-editor-attempts"
              className="ui-input"
              type="number"
              min="1"
              max="20"
              step="1"
              value={form.maxAttempts}
              onChange={(event) => update('maxAttempts', event.target.value)}
              required
            />
          </AcField>
          <AcField label="Passing percent" htmlFor="assessment-editor-passing" required>
            <input
              id="assessment-editor-passing"
              className="ui-input"
              type="number"
              min="0"
              max="100"
              step="0.1"
              value={form.passingPercent}
              onChange={(event) => update('passingPercent', event.target.value)}
              required
            />
          </AcField>
          <div className="acadFormActions" style={{ alignItems: 'center' }}>
            <label className="acadCheckbox">
              <input
                type="checkbox"
                checked={Boolean(form.shuffleQuestions)}
                onChange={(event) => update('shuffleQuestions', event.target.checked)}
              />
              Shuffle questions
            </label>
            <label className="acadCheckbox">
              <input
                type="checkbox"
                checked={Boolean(form.showResults)}
                onChange={(event) => update('showResults', event.target.checked)}
              />
              Show results after submission
            </label>
          </div>
        </div>

        <SectionCard title="Questions" subtitle={`${selectedQuestions.length} selected`}>
          {questionsLocked ? (
            <AcAlert tone="success">{QUESTIONS_LOCKED_MESSAGE} You can still update the schedule, attempts and instructions.</AcAlert>
          ) : (
            <>
              {banksState.error ? <AcAlert onRetry={banksState.reload}>{banksState.error}</AcAlert> : null}
              {banksState.loading ? <AcLoading label="Loading question banks..." /> : null}
              {!banksState.loading && pickerQuestions.length === 0 ? (
                <p className="acadItem__sub">
                  No questions available for this course yet. Create a question bank and add questions first.
                </p>
              ) : null}
              {pickerQuestions.length > 0 ? (
                <div className="acadStack">
                  {(Array.isArray(banksState.data?.items) ? banksState.data.items : []).map((bank) => {
                    const bankQuestions = Array.isArray(bank.questions) ? bank.questions : [];
                    if (bankQuestions.length === 0) return null;
                    return (
                      <div className="acadItem" key={bank.id}>
                        <div className="acadItem__head">
                          <div>
                            <h4>{bank.title || 'Question bank'}</h4>
                            <p className="acadItem__sub">{bankQuestions.length} question{bankQuestions.length === 1 ? '' : 's'}</p>
                          </div>
                        </div>
                        <div className="acadStack">
                          {bankQuestions.map((question) => (
                            <label className="acadChoice" key={question.id}>
                              <input
                                type="checkbox"
                                checked={isSelected(question.id)}
                                onChange={(event) => toggleQuestion(question, event.target.checked)}
                              />
                              <span>
                                {question.prompt}
                                <span className="acadItem__sub"> · {humanize(question.type)} · {Number(question.points).toFixed(2)} pts</span>
                              </span>
                            </label>
                          ))}
                        </div>
                      </div>
                    );
                  })}
                </div>
              ) : null}
            </>
          )}

          {selectedQuestions.length > 0 ? (
            <div className="acadStack" style={{ marginTop: 14 }}>
              <strong>Selected questions</strong>
              {selectedQuestions.map((row, index) => {
                const question = questionIndex.get(row.question_id);
                return (
                  <div className="acadQuestion" key={row.question_id}>
                    <div className="acadQuestion__head">
                      <span>
                        {index + 1}. {question?.prompt || 'Question'}
                      </span>
                      {question ? <AcBadge tone="neutral">{humanize(question.type)}</AcBadge> : null}
                    </div>
                    <div className="acadFormActions" style={{ alignItems: 'flex-end' }}>
                      <AcField
                        label="Points for this assessment"
                        htmlFor={`assessment-question-points-${row.question_id}`}
                        hint={question?.points != null ? `Default ${Number(question.points).toFixed(2)}. Leave blank to use default.` : 'Leave blank to use the question default.'}
                      >
                        <input
                          id={`assessment-question-points-${row.question_id}`}
                          className="ui-input"
                          type="number"
                          min="0.1"
                          max="1000"
                          step="0.1"
                          value={row.points ?? ''}
                          onChange={(event) => setQuestionPoints(row.question_id, event.target.value)}
                          disabled={questionsLocked}
                          style={{ maxWidth: 160 }}
                        />
                      </AcField>
                      {!questionsLocked ? (
                        <button
                          type="button"
                          className="ui-btn ui-btn--ghost ui-btn--sm"
                          onClick={() => removeQuestion(row.question_id)}
                        >
                          Remove
                        </button>
                      ) : null}
                    </div>
                  </div>
                );
              })}
            </div>
          ) : (
            <p className="acadItem__sub" style={{ marginTop: 10 }}>No questions selected yet.</p>
          )}
        </SectionCard>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : editing ? 'Save changes' : 'Create assessment'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const AnswerGradeRow = ({ token, attemptId, answer, question, canGrade, onGraded }) => {
  const [points, setPoints] = useState(answer.awardedPoints != null ? String(answer.awardedPoints) : '');
  const [feedback, setFeedback] = useState(answer.feedback || '');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const options = Array.isArray(question?.options) ? question.options : [];
  const selectedIds = Array.isArray(answer.selectedOptionIds) ? answer.selectedOptionIds.map(Number) : [];
  const selectedLabels = options
    .filter((option) => selectedIds.includes(Number(option.id)))
    .map((option) => option.label);
  const correctIds = Array.isArray(answer.correctOptionIds) ? answer.correctOptionIds.map(Number) : [];
  const correctLabels = options
    .filter((option) => correctIds.includes(Number(option.id)))
    .map((option) => option.label);
  const maxPoints = answer.maxPoints ?? question?.points ?? null;
  const isPending = answer.awardedPoints === null || answer.awardedPoints === undefined;

  const handleSave = async (event) => {
    event.preventDefault();
    if (saving || !canGrade) return;
    setError('');
    if (points === '') {
      setError('Enter awarded points.');
      return;
    }
    const numeric = Number(points);
    if (!Number.isFinite(numeric) || numeric < 0) {
      setError('Awarded points must be zero or greater.');
      return;
    }
    if (maxPoints != null && numeric > Number(maxPoints)) {
      setError(`Awarded points cannot exceed ${Number(maxPoints).toFixed(2)}.`);
      return;
    }
    setSaving(true);
    try {
      await academicApi.gradeAttemptAnswer(token, attemptId, answer.id, {
        awarded_points: numeric,
        feedback: trimOrNull(feedback),
      });
      onGraded(isPending ? 'Answer graded successfully.' : 'Answer grade updated successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save this grade.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <article className="acadQuestion">
      <div className="acadQuestion__head">
        <span>{answer.prompt || question?.prompt || 'Question'}</span>
        <span className="acadItem__sub">
          {humanize(answer.questionType || question?.type)} · {maxPoints != null ? `${Number(maxPoints).toFixed(2)} pts` : '—'}
        </span>
      </div>

      {selectedLabels.length > 0 ? (
        <p className="acadItem__sub" style={{ marginTop: 0 }}>
          Selected: <strong>{selectedLabels.join(', ')}</strong>
        </p>
      ) : null}
      {selectedIds.length > 0 && selectedLabels.length === 0 ? (
        <p className="acadItem__sub" style={{ marginTop: 0 }}>Selected option IDs: {selectedIds.join(', ')}</p>
      ) : null}
      {answer.answerText ? (
        <p style={{ whiteSpace: 'pre-wrap', marginTop: 0 }}>{answer.answerText}</p>
      ) : null}
      {!answer.answerText && selectedIds.length === 0 ? (
        <p className="acadItem__sub" style={{ marginTop: 0 }}>No answer was recorded for this question.</p>
      ) : null}

      <div className="acadFormActions" style={{ marginTop: 8 }}>
        {answer.isCorrect !== null && answer.isCorrect !== undefined ? (
          <AcBadge tone={answer.isCorrect ? 'forest' : 'danger'}>
            {answer.isCorrect ? 'Correct' : 'Incorrect'}
          </AcBadge>
        ) : null}
        {isPending ? <AcBadge tone="gold">Awaiting grade</AcBadge> : null}
        {answer.awardedPoints !== null && answer.awardedPoints !== undefined ? (
          <span className="acadItem__sub">
            Awarded: <strong>{Number(answer.awardedPoints).toFixed(2)}</strong>
            {maxPoints != null ? ` / ${Number(maxPoints).toFixed(2)}` : ''}
          </span>
        ) : null}
      </div>

      {correctLabels.length > 0 ? (
        <p className="acadItem__sub">Correct option{correctLabels.length === 1 ? '' : 's'}: <strong>{correctLabels.join(', ')}</strong></p>
      ) : null}
      {answer.correctAnswer ? (
        <p className="acadItem__sub">Accepted answer: <strong>{answer.correctAnswer}</strong></p>
      ) : null}
      {answer.explanation ? <p className="acadItem__sub">Explanation: {answer.explanation}</p> : null}

      {canGrade ? (
        <form className="acadForm" onSubmit={handleSave} style={{ marginTop: 10 }}>
          {error ? <AcAlert>{error}</AcAlert> : null}
          <div className="acadFormGrid">
            <AcField label="Awarded points" htmlFor={`grade-answer-points-${answer.id}`} required hint={maxPoints != null ? `Between 0 and ${Number(maxPoints).toFixed(2)}.` : 'Enter the points earned.'}>
              <input
                id={`grade-answer-points-${answer.id}`}
                className="ui-input"
                type="number"
                min="0"
                max={maxPoints != null ? String(maxPoints) : '1000'}
                step="0.01"
                value={points}
                onChange={(event) => setPoints(event.target.value)}
                required
              />
            </AcField>
            <AcField label="Feedback" htmlFor={`grade-answer-feedback-${answer.id}`}>
              <input
                id={`grade-answer-feedback-${answer.id}`}
                className="ui-input"
                type="text"
                maxLength={5000}
                value={feedback}
                onChange={(event) => setFeedback(event.target.value)}
                placeholder="Optional feedback for the student"
              />
            </AcField>
          </div>
          <div className="acadFormActions">
            <button type="submit" className="ui-btn ui-btn--primary ui-btn--sm" disabled={saving}>
              {saving ? 'Saving...' : isPending ? 'Save grade' : 'Update grade'}
            </button>
          </div>
        </form>
      ) : (
        answer.feedback ? <p className="acadItem__sub">Feedback: {answer.feedback}</p> : null
      )}
    </article>
  );
};

const AttemptReview = ({ token, attemptId, onBack }) => {
  const [success, setSuccess] = useState('');
  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.getInstructorAttempt(token, attemptId),
    [token, attemptId],
    { initial: null },
  );

  if (loading && !data) return <AcLoading label="Loading attempt answers..." />;
  if (error && !data) {
    return (
      <div className="acadStack">
        <div className="acadFormActions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>Back to attempts</button>
        </div>
        <AcAlert onRetry={reload}>{error}</AcAlert>
      </div>
    );
  }
  if (!data) return null;

  const attempt = data.attempt || {};
  const questions = Array.isArray(data.questions) ? data.questions : [];
  const questionById = new Map(questions.map((question) => [question.id, question]));
  const answers = Array.isArray(attempt.answers) ? attempt.answers : [];
  const canGrade = attempt.status !== 'in_progress';

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>
          Back to attempts
        </button>
      </div>

      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      <SectionCard
        title={`Attempt ${attempt.attemptNumber ?? ''} · ${attempt.student?.name || 'Student'}`}
        subtitle={attempt.assessmentTitle || 'Assessment attempt'}
        action={<AcBadge tone={attemptStatusTone(attempt.status)}>{humanize(attempt.status)}</AcBadge>}
      >
        <div className="acadBreakdown">
          <div className="acadBreakdown__cell">
            <span>Score</span>
            <strong>{attempt.score !== null && attempt.score !== undefined ? formatScore(attempt.score, attempt.maxScore) : '—'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Percentage</span>
            <strong>{attempt.percentage !== null && attempt.percentage !== undefined ? formatPercent(attempt.percentage) : '—'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Result</span>
            <strong>{attempt.passed === null || attempt.passed === undefined ? '—' : attempt.passed ? 'Passed' : 'Not passed'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Submitted</span>
            <strong>{formatDateTimeShort(attempt.submittedAt) || '—'}</strong>
          </div>
        </div>
        {attempt.student?.email ? <p className="acadItem__sub" style={{ marginTop: 8 }}>{attempt.student.email}</p> : null}
        {!canGrade ? (
          <AcAlert tone="success">This attempt is still in progress. Answers can be graded only after the student submits it.</AcAlert>
        ) : null}
      </SectionCard>

      <SectionCard title="Answers" subtitle="Auto-graded objective questions can be overridden; written answers are graded here.">
        {answers.length === 0 ? (
          <p className="acadItem__sub">No answers were recorded for this attempt.</p>
        ) : (
          <div className="acadStack">
            {answers.map((answer) => (
              <AnswerGradeRow
                key={`${answer.id}-${answer.awardedPoints ?? 'pending'}-${answer.gradedAt || ''}`}
                token={token}
                attemptId={attempt.id}
                answer={answer}
                question={questionById.get(answer.questionId)}
                canGrade={canGrade}
                onGraded={(message) => {
                  setSuccess(message);
                  reload();
                }}
              />
            ))}
          </div>
        )}
      </SectionCard>
    </div>
  );
};

const AssessmentAttemptsView = ({ token, assessment, onBack }) => {
  const [status, setStatus] = useState('all');
  const [page, setPage] = useState(1);
  const [selectedAttemptId, setSelectedAttemptId] = useState(null);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listAssessmentAttempts(token, assessment.id, { status, page, per_page: 10 }),
    [token, assessment.id, status, page],
    { initial: { assessment: null, items: [], pagination: null } },
  );

  if (selectedAttemptId) {
    return (
      <AttemptReview
        token={token}
        attemptId={selectedAttemptId}
        onBack={() => { setSelectedAttemptId(null); reload(); }}
      />
    );
  }

  const items = Array.isArray(data?.items) ? data.items : [];
  const info = data?.assessment || assessment;

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>
          Back to assessments
        </button>
      </div>

      <SectionCard
        title={`Attempts · ${info?.title || assessment.title || 'Assessment'}`}
        subtitle={[info?.course?.courseCode, info?.course?.title].filter(Boolean).join(' · ') || 'Student attempts and grading'}
        action={(
          <div className="acadFormActions">
            <AcBadge tone="neutral">{info?.questionsCount ?? 0} questions</AcBadge>
            <AcBadge tone="neutral">{info?.totalPoints ?? 0} pts</AcBadge>
          </div>
        )}
      >
        <div className="acadToolbar">
          <AcField label="Attempt status" htmlFor="attempts-status-filter">
            <select id="attempts-status-filter" className="ui-input" value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
              <option value="all">All attempts</option>
              <option value="in_progress">In progress</option>
              <option value="submitted">Awaiting grading</option>
              <option value="graded">Graded</option>
            </select>
          </AcField>
          <div className="acadToolbar__actions">
            <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>
              Refresh
            </button>
          </div>
        </div>
      </SectionCard>

      {loading && items.length === 0 ? <AcLoading label="Loading attempts..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconAward />} title="No attempts found">
          Student attempts will appear here once they start the assessment.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((attempt) => (
            <article className="acadItem" key={attempt.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{attempt.student?.name || 'Student'}</h3>
                  <p className="acadItem__sub">
                    {attempt.student?.email || '—'} · Attempt #{attempt.attemptNumber}
                  </p>
                </div>
                <div className="acadFormActions">
                  <AcBadge tone={attemptStatusTone(attempt.status)}>{humanize(attempt.status)}</AcBadge>
                  {attempt.passed !== null && attempt.passed !== undefined ? (
                    <AcBadge tone={attempt.passed ? 'forest' : 'danger'}>{attempt.passed ? 'Passed' : 'Not passed'}</AcBadge>
                  ) : null}
                </div>
              </div>
              <ul className="acadMeta">
                <li>Score <strong>{attempt.score !== null && attempt.score !== undefined ? formatScore(attempt.score, attempt.maxScore) : '—'}</strong></li>
                <li>Percentage <strong>{attempt.percentage !== null && attempt.percentage !== undefined ? formatPercent(attempt.percentage) : '—'}</strong></li>
                <li>Submitted <strong>{formatDateTimeShort(attempt.submittedAt) || '—'}</strong></li>
                {attempt.gradedAt ? <li>Graded <strong>{formatDateTimeShort(attempt.gradedAt)}</strong></li> : null}
              </ul>
              <div className="acadFormActions">
                <button
                  type="button"
                  className="ui-btn ui-btn--primary ui-btn--sm"
                  onClick={() => setSelectedAttemptId(attempt.id)}
                >
                  Review answers <IconArrowRight />
                </button>
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />
    </div>
  );
};

const InstructorAssessments = ({ token, courseOptions = [] }) => {
  const [course, setCourse] = useState('');
  const [status, setStatus] = useState('');
  const [type, setType] = useState('');
  const [page, setPage] = useState(1);
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [editor, setEditor] = useState(null);
  const [attemptsFor, setAttemptsFor] = useState(null);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listInstructorAssessments(token, { course, status, type, search, page, per_page: 10 }),
    [token, course, status, type, search, page],
    { initial: { items: [], pagination: null } },
  );

  const applySearch = (event) => {
    event.preventDefault();
    setPage(1);
    setSearch(searchInput.trim());
  };

  const openEditor = async (mode, assessment) => {
    setSuccess('');
    setActionError('');
    if (mode === 'create') {
      setEditor({ mode: 'create' });
      return;
    }
    if (busyId) return;
    setBusyId(assessment.id);
    try {
      const detail = await academicApi.getInstructorAssessment(token, assessment.id);
      setEditor({ mode: 'edit', assessment: detail });
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to load the assessment for editing.'));
    } finally {
      setBusyId(null);
    }
  };

  const handleDelete = async (assessment) => {
    if (busyId) return;
    if (!window.confirm(`Delete assessment "${assessment.title}"? This cannot be undone.`)) return;
    setBusyId(assessment.id);
    setSuccess('');
    setActionError('');
    try {
      await academicApi.deleteAssessment(token, assessment.id);
      setSuccess('Assessment deleted successfully.');
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete the assessment.'));
    } finally {
      setBusyId(null);
    }
  };

  if (attemptsFor) {
    return (
      <AssessmentAttemptsView
        token={token}
        assessment={attemptsFor}
        onBack={() => { setAttemptsFor(null); reload(); }}
      />
    );
  }

  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Course" htmlFor="instructor-assessment-course">
          <select id="instructor-assessment-course" className="ui-input" value={course} onChange={(event) => { setCourse(event.target.value); setPage(1); }}>
            <option value="">All courses</option>
            {courseOptions.map((item) => (
              <option key={item.id} value={item.id}>{[item.courseCode, item.title].filter(Boolean).join(' · ')}</option>
            ))}
          </select>
        </AcField>
        <AcField label="Type" htmlFor="instructor-assessment-type">
          <select id="instructor-assessment-type" className="ui-input" value={type} onChange={(event) => { setType(event.target.value); setPage(1); }}>
            <option value="">All types</option>
            {ASSESSMENT_TYPE_OPTIONS.map((option) => (
              <option key={option.value} value={option.value}>{option.label}</option>
            ))}
          </select>
        </AcField>
        <AcField label="Status" htmlFor="instructor-assessment-status">
          <select id="instructor-assessment-status" className="ui-input" value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
            <option value="">All statuses</option>
            {ASSESSMENT_STATUS_OPTIONS.map((option) => (
              <option key={option.value} value={option.value}>{option.label}</option>
            ))}
          </select>
        </AcField>
        <form onSubmit={applySearch} style={{ display: 'flex', flex: 1, gap: 8, alignItems: 'flex-end', flexWrap: 'wrap' }}>
          <AcField label="Search titles" htmlFor="instructor-assessment-search" className="acadField--wide">
            <input
              id="instructor-assessment-search"
              className="ui-input"
              type="search"
              maxLength={100}
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Search assessments..."
            />
          </AcField>
          <button type="submit" className="ui-btn ui-btn--secondary ui-btn--sm">Apply</button>
          {search ? (
            <button type="button" className="ui-btn ui-btn--ghost ui-btn--sm" onClick={() => { setSearchInput(''); setSearch(''); setPage(1); }}>
              Clear
            </button>
          ) : null}
        </form>
        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--primary ui-btn--sm"
            onClick={() => openEditor('create')}
            disabled={courseOptions.length === 0}
          >
            <IconPlus /> New assessment
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>
            Refresh
          </button>
        </div>
      </div>
      {courseOptions.length === 0 ? <p className="acadItem__sub">Create or publish a course before adding assessments.</p> : null}

      {loading && items.length === 0 ? <AcLoading label="Loading assessments..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconAward />} title="No assessments found">
          Build quizzes, exams and practice assessments from your question banks.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((item) => (
            <article className="acadItem" key={item.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{item.title || 'Assessment'}</h3>
                  <p className="acadItem__sub">
                    {[item.course?.courseCode, item.course?.title].filter(Boolean).join(' · ') || 'Course'}
                  </p>
                </div>
                <div className="acadFormActions">
                  <AcBadge tone="neutral">{humanize(item.type)}</AcBadge>
                  <AcBadge tone={assessmentStatusTone(item.status)}>{humanize(item.status)}</AcBadge>
                  {item.shuffleQuestions ? <AcBadge tone="gold">Shuffled</AcBadge> : null}
                </div>
              </div>
              <ul className="acadMeta">
                <li>Questions <strong>{item.questionsCount ?? 0}</strong></li>
                <li>Total points <strong>{item.totalPoints ?? 0}</strong></li>
                <li>Duration <strong>{item.durationMinutes ? `${item.durationMinutes} min` : 'Untimed'}</strong></li>
                <li>Attempts <strong>{item.attemptsCount ?? 0}</strong></li>
                <li>Max attempts per student <strong>{item.maxAttempts ?? 1}</strong></li>
                <li>Passing <strong>{formatPercent(item.passingPercent)}</strong></li>
              </ul>
              <p className="acadItem__sub">
                {item.startsAt ? `Opens ${formatDateTimeShort(item.startsAt)}` : 'Open availability'}
                {item.endsAt ? ` · Closes ${formatDateTimeShort(item.endsAt)}` : ' · No closing date'}
                {item.showResults ? ' · Results visible to students' : ' · Results hidden from students'}
              </p>
              {item.instructions ? (
                <p className="acadItem__sub" style={{ whiteSpace: 'pre-wrap' }}>{item.instructions}</p>
              ) : null}
              <div className="acadFormActions">
                <button
                  type="button"
                  className="ui-btn ui-btn--primary ui-btn--sm"
                  onClick={() => { setSuccess(''); setActionError(''); setAttemptsFor(item); }}
                >
                  Attempts <IconArrowRight />
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  onClick={() => openEditor('edit', item)}
                  disabled={busyId === item.id}
                >
                  {busyId === item.id ? 'Loading...' : 'Edit'}
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--ghost ui-btn--sm"
                  onClick={() => handleDelete(item)}
                  disabled={busyId === item.id}
                >
                  Delete
                </button>
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {editor ? (
        <AssessmentEditorModal
          key={`${editor.mode}-${editor.assessment?.id || 'new'}`}
          token={token}
          mode={editor.mode}
          assessment={editor.assessment}
          courseOptions={courseOptions}
          onClose={() => setEditor(null)}
          onSaved={(message) => {
            setEditor(null);
            setSuccess(message);
            reload();
          }}
        />
      ) : null}
    </div>
  );
};

export default InstructorAssessments;
