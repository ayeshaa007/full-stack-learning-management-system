import React, { useEffect, useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { MetricBar, SectionCard, StatCard } from '../../ui/DashboardBits';
import { IconAward, IconChart, IconGraduation, IconUsers } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcModal,
} from '../academicUi';
import {
  formatDateTimeShort,
  formatPercent,
  formatScore,
  humanize,
  trimOrNull,
} from '../academicHelpers';
import { useAcademicLoad } from '../useAcademicLoad';

const componentValue = (value) =>
  value === null || value === undefined || Number.isNaN(Number(value)) ? null : Number(value).toFixed(1);

const GradeModal = ({ token, courseId, student, onClose, onSaved }) => {
  const grade = student.grade || null;
  const suggested = student.components?.suggestedScore;
  const [score, setScore] = useState(() => {
    if (grade?.scorePercent !== null && grade?.scorePercent !== undefined) return String(grade.scorePercent);
    if (suggested !== null && suggested !== undefined) return String(suggested);
    return '';
  });
  const [remarks, setRemarks] = useState(grade?.remarks || '');
  const [finalize, setFinalize] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    if (score === '') {
      setError('Enter a score between 0 and 100.');
      return;
    }
    const numeric = Number(score);
    if (!Number.isFinite(numeric) || numeric < 0 || numeric > 100) {
      setError('Score must be between 0 and 100.');
      return;
    }
    setSaving(true);
    try {
      await academicApi.saveCourseGrade(token, courseId, student.enrollmentId, {
        score_percent: numeric,
        remarks: trimOrNull(remarks),
        finalize,
      });
      onSaved(finalize ? 'Course grade finalized successfully.' : 'Course grade draft saved successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save the course grade.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={`Grade ${student.student?.name || 'student'}`} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}
        <p className="acadItem__sub" style={{ marginTop: 0 }}>
          {student.student?.email || '—'} · Enrollment status: <strong>{humanize(student.enrollmentStatus)}</strong>
        </p>

        <div className="acadBreakdown">
          <div className="acadBreakdown__cell">
            <span>Assignments</span>
            <strong>{formatPercent(student.components?.assignmentsAverage)}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Assessments</span>
            <strong>{formatPercent(student.components?.assessmentsAverage)}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Attendance</span>
            <strong>{formatPercent(student.components?.attendancePercent)}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Suggested</span>
            <strong>{formatPercent(suggested)}</strong>
          </div>
        </div>

        <div className="acadFormGrid">
          <AcField label="Final score percent" htmlFor="gradebook-score" required hint="Enter 0–100. The letter grade and points are derived from the grade scale.">
            <input
              id="gradebook-score"
              className="ui-input"
              type="number"
              min="0"
              max="100"
              step="0.01"
              value={score}
              onChange={(event) => setScore(event.target.value)}
              required
            />
          </AcField>
          {suggested !== null && suggested !== undefined ? (
            <div className="acadFormActions" style={{ alignItems: 'flex-end' }}>
              <button
                type="button"
                className="ui-btn ui-btn--secondary ui-btn--sm"
                onClick={() => setScore(String(suggested))}
                disabled={saving}
              >
                Use suggested ({formatPercent(suggested)})
              </button>
            </div>
          ) : null}
        </div>

        <AcField label="Remarks" htmlFor="gradebook-remarks" hint="Optional note shown to the student on their transcript.">
          <textarea
            id="gradebook-remarks"
            className="ui-input"
            rows={3}
            maxLength={2000}
            value={remarks}
            onChange={(event) => setRemarks(event.target.value)}
          />
        </AcField>

        <label className="acadCheckbox">
          <input
            type="checkbox"
            checked={finalize}
            onChange={(event) => setFinalize(event.target.checked)}
            disabled={saving}
          />
          Finalize this course grade
        </label>
        <p className="acadItem__sub" style={{ marginTop: 0 }}>
          Draft grades do not count toward GPA. Finalizing locks the grade permanently and publishes it to the student&apos;s performance record.
        </p>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : finalize ? 'Finalize grade' : 'Save draft grade'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const InstructorGradebook = ({ token, courseOptions = [] }) => {
  const [course, setCourse] = useState(() => courseOptions[0]?.id || '');
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [grading, setGrading] = useState(null);

  useEffect(() => {
    if (!course && courseOptions.length > 0) setCourse(courseOptions[0].id);
  }, [course, courseOptions]);

  const { data, loading, error, reload } = useAcademicLoad(
    () => {
      if (!course) return Promise.resolve(null);
      return academicApi.getGradebook(token, course);
    },
    [token, course],
    { initial: null },
  );

  const weights = data?.weights || {};
  const summary = data?.summary || {};
  const students = Array.isArray(data?.students) ? data.students : [];

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Course gradebook" htmlFor="gradebook-course">
          <select
            id="gradebook-course"
            className="ui-input"
            value={course}
            onChange={(event) => { setCourse(event.target.value); setSuccess(''); setActionError(''); }}
          >
            {courseOptions.length === 0 ? <option value="">No courses available</option> : null}
            {courseOptions.map((item) => (
              <option key={item.id} value={item.id}>{[item.courseCode, item.title].filter(Boolean).join(' · ')}</option>
            ))}
          </select>
        </AcField>
        <div className="acadToolbar__actions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading || !course}>
            Refresh
          </button>
        </div>
      </div>

      {!course ? (
        <AcEmpty icon={<IconGraduation />} title="Select a course">
          Choose one of your courses to review component averages, suggested scores and final grades.
        </AcEmpty>
      ) : (
        <>
          {loading && !data ? <AcLoading label="Loading gradebook..." /> : null}
          {error && !data ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

          {data ? (
            <>
              <SectionCard
                title={data.course?.title || 'Course gradebook'}
                subtitle={[
                  data.course?.courseCode,
                  data.course?.creditUnits ? `${data.course.creditUnits} credit units` : null,
                ].filter(Boolean).join(' · ') || 'Course grades'}
                action={(
                  <div className="acadFormActions">
                    <AcBadge tone="neutral">Assignments {Number(weights.assignments) || 0}%</AcBadge>
                    <AcBadge tone="neutral">Assessments {Number(weights.assessments) || 0}%</AcBadge>
                    <AcBadge tone="neutral">Attendance {Number(weights.attendance) || 0}%</AcBadge>
                  </div>
                )}
              >
                <div className="dashStats">
                  <StatCard
                    label="Students"
                    value={Number(summary.students) || 0}
                    hint="Approved enrollments"
                    icon={<IconUsers />}
                  />
                  <StatCard
                    label="Finalized"
                    value={Number(summary.finalized) || 0}
                    hint="Locked and counted in GPA"
                    icon={<IconGraduation />}
                    tone="clay"
                  />
                  <StatCard
                    label="Pending"
                    value={Number(summary.pending) || 0}
                    hint="No finalized grade yet"
                    icon={<IconAward />}
                    tone="gold"
                  />
                  <StatCard
                    label="Average finalized score"
                    value={formatPercent(summary.averageFinalizedScore)}
                    hint="Across finalized grades"
                    icon={<IconChart />}
                  />
                </div>
                <p className="acadItem__sub" style={{ marginTop: 10 }}>
                  Suggested scores combine available assignment, assessment and attendance components using the weights above, renormalised across available components. Finalizing a course grade locks it.
                </p>
              </SectionCard>

              {students.length === 0 ? (
                <AcEmpty icon={<IconUsers />} title="No approved students">
                  Once students are approved in this course, their component averages and grade controls will appear here.
                </AcEmpty>
              ) : (
                <div className="acadStack">
                  {students.map((row) => {
                    const grade = row.grade || null;
                    const finalized = grade?.status === 'finalized';
                    return (
                      <article className="acadItem" key={row.enrollmentId}>
                        <div className="acadItem__head">
                          <div>
                            <h3>{row.student?.name || 'Student'}</h3>
                            <p className="acadItem__sub">
                              {row.student?.email || '—'} · Enrollment: {humanize(row.enrollmentStatus) || '—'}
                            </p>
                          </div>
                          <div className="acadFormActions">
                            {finalized ? (
                              <AcBadge tone="forest">Finalized</AcBadge>
                            ) : grade ? (
                              <AcBadge tone="gold">Draft</AcBadge>
                            ) : (
                              <AcBadge tone="neutral">Not graded</AcBadge>
                            )}
                            {grade?.letterGrade ? (
                              <span className={`acadGradePill${grade.status === 'finalized' ? '' : ' acadGradePill--pending'}`}>
                                {grade.letterGrade}
                              </span>
                            ) : null}
                          </div>
                        </div>

                        <div className="acadBreakdown">
                          <div className="acadBreakdown__cell">
                            <span>Assignments avg</span>
                            <strong>{componentValue(row.components?.assignmentsAverage) ?? '—'}</strong>
                          </div>
                          <div className="acadBreakdown__cell">
                            <span>Assessments avg</span>
                            <strong>{componentValue(row.components?.assessmentsAverage) ?? '—'}</strong>
                          </div>
                          <div className="acadBreakdown__cell">
                            <span>Attendance</span>
                            <strong>{componentValue(row.components?.attendancePercent) ?? '—'}</strong>
                          </div>
                          <div className="acadBreakdown__cell">
                            <span>Suggested score</span>
                            <strong>{formatPercent(row.components?.suggestedScore)}</strong>
                          </div>
                        </div>

                        {row.components?.suggestedScore !== null && row.components?.suggestedScore !== undefined ? (
                          <div style={{ marginTop: 10 }}>
                            <MetricBar
                              value={Number(row.components.suggestedScore)}
                              label={`Suggested score for ${row.student?.name || 'student'}`}
                            />
                          </div>
                        ) : null}

                        {grade ? (
                          <ul className="acadMeta" style={{ marginTop: 10 }}>
                            <li>Score <strong>{formatPercent(grade.scorePercent)}</strong></li>
                            <li>Grade points <strong>{grade.gradePoints !== null && grade.gradePoints !== undefined ? Number(grade.gradePoints).toFixed(2) : '—'}</strong></li>
                            <li>Credits <strong>{grade.creditUnits ?? '—'}</strong></li>
                            {grade.remarks ? <li>Remarks <strong>{grade.remarks}</strong></li> : null}
                            {grade.finalizedAt ? <li>Finalized <strong>{formatDateTimeShort(grade.finalizedAt)}</strong></li> : null}
                          </ul>
                        ) : null}

                        <div className="acadFormActions">
                          {finalized ? (
                            <span className="acadItem__sub">
                              {grade.scorePercent !== null && grade.scorePercent !== undefined
                                ? formatScore(grade.scorePercent, 100)
                                : '—'}{' '}
                              · Locked after finalization
                            </span>
                          ) : (
                            <button
                              type="button"
                              className="ui-btn ui-btn--primary ui-btn--sm"
                              onClick={() => { setSuccess(''); setActionError(''); setGrading(row); }}
                            >
                              {grade ? 'Update draft grade' : 'Grade student'}
                            </button>
                          )}
                        </div>
                      </article>
                    );
                  })}
                </div>
              )}
            </>
          ) : null}
        </>
      )}

      {grading ? (
        <GradeModal
          key={`${grading.enrollmentId}-${grading.grade?.id || 'new'}`}
          token={token}
          courseId={course}
          student={grading}
          onClose={() => setGrading(null)}
          onSaved={(message) => {
            setGrading(null);
            setSuccess(message);
            reload();
          }}
        />
      ) : null}
    </div>
  );
};

export default InstructorGradebook;
