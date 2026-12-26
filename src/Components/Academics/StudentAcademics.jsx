import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { academicApi } from '../../services/academicApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { MetricBar, SectionCard, StatCard } from '../ui/DashboardBits';
import {
  IconArrowRight,
  IconAward,
  IconBook,
  IconCalendar,
  IconChart,
  IconCheck,
  IconClock,
  IconGraduation,
  IconLayers,
  IconMessage,
} from '../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcPager,
  SubTabs,
} from './academicUi';
import {
  answerPayloadForQuestion,
  attemptAnswerState,
  attemptStatusTone,
  attendanceTone,
  calendarMonthBounds,
  formatDate,
  formatDateTimeShort,
  formatFileSize,
  formatGpa,
  formatPercent,
  formatScore,
  groupEventsByDate,
  humanize,
  isAttemptExpired,
  isQuestionAnswered,
  remainingTimeLabel,
  submissionStatusTone,
  toggleOptionSelection,
} from './academicHelpers';
import { useAcademicLoad } from './useAcademicLoad';
import './academics.css';

const DEFAULT_ANSWER = { selectedOptionIds: [], answerText: '' };

const formatDayMonth = (value) => {
  if (!value) return { day: '—', month: '' };
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return { day: '—', month: '' };
  return {
    day: String(date.getDate()),
    month: date.toLocaleDateString(undefined, { month: 'short' }),
  };
};

const BarList = ({ items = [], emptyLabel = 'No trend data yet.' }) => {
  const clean = (Array.isArray(items) ? items : []).filter(
    (item) => item && item.value !== null && item.value !== undefined && Number.isFinite(Number(item.value)),
  );
  if (clean.length === 0) return <p className="acadItem__sub">{emptyLabel}</p>;
  return (
    <div className="acadBarRows">
      {clean.map((item, index) => (
        <div className="acadBarRow" key={`${item.label || 'item'}-${index}`}>
          <strong>{item.label || '—'}</strong>
          <MetricBar value={Math.max(0, Math.min(100, Number(item.value)))} tone={index % 2 === 0 ? 'forest' : 'clay'} label={String(item.label || 'Value')} />
          <span>{Number(item.value).toFixed(1)}</span>
        </div>
      ))}
    </div>
  );
};

/* --------------------------------------------------------------------------
 * Overview
 * ------------------------------------------------------------------------ */

const OverviewPanel = ({ token }) => {
  const { data, loading, error, reload } = useAcademicLoad(
    async () => {
      const [workspace, performance, attendance, announcements] = await Promise.all([
        academicApi.getStudentWorkspace(token),
        academicApi.getStudentPerformance(token),
        academicApi.getStudentAttendance(token),
        academicApi.getStudentAnnouncements(token),
      ]);
      return { workspace, performance, attendance, announcements };
    },
    [token],
  );

  if (loading && !data) return <AcLoading label="Loading your academic workspace..." />;
  if (error && !data) return <AcAlert onRetry={reload}>{error}</AcAlert>;
  if (!data) return null;

  const workspace = data.workspace || {};
  const performance = data.performance || {};
  const attendance = data.attendance || {};
  const summary = workspace.summary || {};
  const perfSummary = performance.summary || {};
  const attOverall = attendance.overall || {};
  const terms = Array.isArray(workspace.terms) ? workspace.terms : [];
  const announcements = Array.isArray(data.announcements?.items) ? data.announcements.items : [];

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <AcBadge tone="forest">{workspace.currentSession?.name || 'Academic session not set'}</AcBadge>
        <AcBadge tone="neutral">{workspace.currentSemester?.name || 'Semester not set'}</AcBadge>
        {workspace.student?.academicIdentifier ? (
          <AcBadge tone="gold">ID {workspace.student.academicIdentifier}</AcBadge>
        ) : null}
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>
          Refresh
        </button>
      </div>

      <div className="dashStats">
        <StatCard
          label="Enrolled courses"
          value={Number(summary.courses) || 0}
          hint={`${Number(summary.terms) || 0} terms · ${Number(summary.completedCourses) || 0} completed`}
          icon={<IconBook />}
        />
        <StatCard
          label="Credit units"
          value={Number(summary.totalCredits) || 0}
          hint={`Average progress ${Number(summary.averageProgressPercent) || 0}%`}
          icon={<IconLayers />}
          tone="clay"
        />
        <StatCard
          label="Cumulative GPA"
          value={formatGpa(perfSummary.cumulativeGpa)}
          hint={`${Number(perfSummary.gradedCredits) || 0} graded credits`}
          icon={<IconGraduation />}
          tone="gold"
        />
        <StatCard
          label="Attendance"
          value={formatPercent(attOverall.percentage)}
          hint={attOverall.warning ? 'Below attendance threshold' : 'Across enrolled courses'}
          icon={<IconCalendar />}
        />
      </div>

      <div className="acadTwoCol">
        <SectionCard title="Semester workspace" subtitle="Your courses grouped by term with live lesson progress.">
          {terms.length === 0 ? (
            <AcEmpty icon={<IconBook />} title="No enrolled courses yet">
              Once you are enrolled in a course, it will appear in your academic workspace by term.
            </AcEmpty>
          ) : (
            <div className="acadStack">
              {terms.map((term) => (
                <div className="acadItem" key={term.key}>
                  <div className="acadItem__head">
                    <div>
                      <h4>{term.label || 'Term'}</h4>
                      <p className="acadItem__sub">
                        {term.startsOn ? formatDate(term.startsOn) : 'Start date pending'}
                        {' – '}
                        {term.endsOn ? formatDate(term.endsOn) : 'End date pending'}
                      </p>
                    </div>
                    <div className="acadFormActions">
                      {term.isCurrent ? <AcBadge tone="forest">Current</AcBadge> : null}
                      <AcBadge tone="neutral">{term.creditUnits || 0} credits</AcBadge>
                    </div>
                  </div>
                  {(term.courses || []).length === 0 ? (
                    <p className="acadItem__sub">No courses assigned to this term.</p>
                  ) : (
                    <div className="acadTableWrap">
                      <table className="acadTable">
                        <thead>
                          <tr>
                            <th>Course</th>
                            <th>Credits</th>
                            <th>Instructor</th>
                            <th>Progress</th>
                          </tr>
                        </thead>
                        <tbody>
                          {(term.courses || []).map((row) => (
                            <tr key={row.enrollmentId || row.course?.id}>
                              <td>
                                <strong>{row.course?.courseCode ? `${row.course.courseCode} · ` : ''}{row.course?.title || 'Course'}</strong>
                                <div className="acadItem__sub">
                                  {[row.course?.faculty, row.course?.department, row.course?.program].filter(Boolean).join(' · ') || 'General curriculum'}
                                </div>
                              </td>
                              <td>{Number(row.course?.creditUnits) || 0}</td>
                              <td>{row.course?.instructor?.name || '—'}</td>
                              <td>
                                <MetricBar value={Number(row.progressPercent) || 0} label={`${row.course?.title || 'Course'} progress`} />
                                <small className="acadItem__sub">
                                  {row.progressPercent ?? 0}% · {row.completedLessons ?? 0}/{row.totalLessons ?? 0} lessons
                                </small>
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                  {(() => {
                    const active = (term.courses || [])[0];
                    return active?.course?.id ? (
                      <div className="acadFormActions">
                        <Link
                          className="ui-btn ui-btn--primary ui-btn--sm"
                          to={`/courseplayer?course=${encodeURIComponent(active.course.id)}`}
                        >
                          Continue learning <IconArrowRight />
                        </Link>
                      </div>
                    ) : null;
                  })()}
                </div>
              ))}
            </div>
          )}
        </SectionCard>

        <div className="acadStack">
          <SectionCard title="Performance snapshot" subtitle="Finalized grades drive your GPA and earned credit.">
            <div className="acadBreakdown">
              <div className="acadBreakdown__cell">
                <span>Cumulative GPA</span>
                <strong>{formatGpa(perfSummary.cumulativeGpa)}</strong>
              </div>
              <div className="acadBreakdown__cell">
                <span>Average score</span>
                <strong>{formatPercent(perfSummary.averageScore)}</strong>
              </div>
              <div className="acadBreakdown__cell">
                <span>Finalized</span>
                <strong>{Number(perfSummary.finalizedCourses) || 0}</strong>
              </div>
              <div className="acadBreakdown__cell">
                <span>Pending</span>
                <strong>{Number(perfSummary.pendingCourses) || 0}</strong>
              </div>
            </div>
            <div style={{ marginTop: 12 }}>
              <BarList
                items={(performance.trend || []).map((point) => ({ label: point.label, value: point.value }))}
                emptyLabel="Grade trend appears once instructors finalize course grades."
              />
            </div>
          </SectionCard>

          <SectionCard title="Attendance snapshot" subtitle={attendance.rule?.description || 'Live attendance across enrolled courses.'}>
            {attOverall.warning ? (
              <AcAlert tone="error">
                Attendance is below the {attOverall.warningThreshold ?? attendance.rule?.warningThreshold ?? 75}% threshold. Review your course attendance.
              </AcAlert>
            ) : null}
            <div className="acadBreakdown">
              <div className="acadBreakdown__cell">
                <span>Attendance</span>
                <strong>{formatPercent(attOverall.percentage)}</strong>
              </div>
              <div className="acadBreakdown__cell">
                <span>Present</span>
                <strong>{Number(attOverall.present) || 0}</strong>
              </div>
              <div className="acadBreakdown__cell">
                <span>Late</span>
                <strong>{Number(attOverall.late) || 0}</strong>
              </div>
              <div className="acadBreakdown__cell">
                <span>Absent</span>
                <strong>{Number(attOverall.absent) || 0}</strong>
              </div>
            </div>
          </SectionCard>

          <SectionCard title="Announcements" subtitle="Pinned and recent notices from your courses and institution.">
            {announcements.length === 0 ? (
              <AcEmpty icon={<IconMessage />} title="No announcements">
                Course and institution announcements will appear here.
              </AcEmpty>
            ) : (
              <div className="acadStack">
                {announcements.slice(0, 8).map((item) => (
                  <article className="acadItem" key={item.id}>
                    <div className="acadItem__head">
                      <h4>{item.title}</h4>
                      {item.isPinned ? <AcBadge tone="gold">Pinned</AcBadge> : null}
                    </div>
                    <p className="acadItem__sub" style={{ whiteSpace: 'pre-wrap' }}>{item.body}</p>
                    <ul className="acadMeta">
                      {item.course?.title ? <li><strong>{item.course.title}</strong></li> : <li><strong>Institution</strong></li>}
                      {item.author?.name ? <li>By {item.author.name}</li> : null}
                      {item.publishedAt ? <li>{formatDateTimeShort(item.publishedAt)}</li> : null}
                    </ul>
                  </article>
                ))}
              </div>
            )}
          </SectionCard>
        </div>
      </div>
    </div>
  );
};

/* --------------------------------------------------------------------------
 * Timetable
 * ------------------------------------------------------------------------ */

const TimetablePanel = ({ token }) => {
  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.getStudentTimetable(token),
    [token],
    { initial: null },
  );

  if (loading && !data) return <AcLoading label="Loading your weekly timetable..." />;
  if (error && !data) return <AcAlert onRetry={reload}>{error}</AcAlert>;
  if (!data) return null;

  const days = Array.isArray(data.days) ? data.days : [];
  const upcoming = Array.isArray(data.upcomingClasses) ? data.upcomingClasses : [];

  return (
    <div className="acadSection">
      <div className="acadToolbar">
        <div style={{ flex: 1 }}>
          <strong>Weekly class timetable</strong>
          <p className="acadItem__sub">
            {data.hasSchedule
              ? `${upcoming.length} upcoming class${upcoming.length === 1 ? '' : 'es'} across ${data.scheduledCourses || 0} scheduled course${data.scheduledCourses === 1 ? '' : 's'}.`
              : 'No class meetings have been scheduled for your enrolled courses yet.'}
          </p>
        </div>
        <div className="acadToolbar__actions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>
            Refresh
          </button>
        </div>
      </div>

      {!data.hasSchedule ? (
        <AcEmpty icon={<IconCalendar />} title="No scheduled classes">
          Your timetable will fill in as instructors publish class meeting times.
        </AcEmpty>
      ) : (
        <div className="acadTimetable">
          {days.map((day) => (
            <div className="acadDay" key={day.dayOfWeek}>
              <span className="acadDay__label">{day.label}</span>
              {(day.classes || []).length === 0 ? (
                <span className="acadItem__sub">No classes</span>
              ) : (
                day.classes.map((item) => (
                  <div className="acadClassBlock" key={item.id}>
                    <strong>{item.courseCode || item.courseTitle || 'Class'}</strong>
                    <span>{item.startsAt} – {item.endsAt}</span>
                    <small>{item.courseTitle}</small>
                    {item.room || item.building ? (
                      <small>{[item.building, item.room].filter(Boolean).join(' · ')}</small>
                    ) : null}
                    <small>{humanize(item.mode) || 'On campus'}{item.instructor ? ` · ${item.instructor}` : ''}</small>
                  </div>
                ))
              )}
            </div>
          ))}
        </div>
      )}

      <SectionCard title="Upcoming classes" subtitle="Next occurrences within the coming week.">
        {upcoming.length === 0 ? (
          <AcEmpty icon={<IconClock />} title="No upcoming classes">
            You have no scheduled class meetings in the next seven days.
          </AcEmpty>
        ) : (
          <ul className="acadEventList">
            {upcoming.map((item, index) => {
              const dateBadge = formatDayMonth(item.startsAtDateTime || item.date);
              return (
                <li className="acadEventRow" key={`${item.id}-${item.date}-${index}`}>
                  <span className="acadEventRow__date">
                    {dateBadge.day}
                    <small>{dateBadge.month}</small>
                  </span>
                  <div className="acadEventRow__body">
                    <h4>{item.courseCode ? `${item.courseCode} · ` : ''}{item.courseTitle || 'Class'}</h4>
                    <p>
                      {item.startsAt} – {item.endsAt}
                      {item.room || item.building ? ` · ${[item.building, item.room].filter(Boolean).join(' ')}` : ''}
                      {item.instructor ? ` · ${item.instructor}` : ''}
                    </p>
                  </div>
                </li>
              );
            })}
          </ul>
        )}
      </SectionCard>
    </div>
  );
};

/* --------------------------------------------------------------------------
 * Calendar
 * ------------------------------------------------------------------------ */

const CalendarPanel = ({ token }) => {
  const [anchor, setAnchor] = useState(() => {
    const now = new Date();
    return new Date(now.getFullYear(), now.getMonth(), 1);
  });
  const bounds = useMemo(() => calendarMonthBounds(anchor), [anchor]);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.getStudentCalendar(token, { from: bounds.from, to: bounds.to }),
    [token, bounds.from, bounds.to],
    { initial: null },
  );

  const monthLabel = anchor.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
  const moveMonth = (offset) => setAnchor((current) => new Date(current.getFullYear(), current.getMonth() + offset, 1));

  const events = Array.isArray(data?.events) ? data.events : [];
  const grouped = groupEventsByDate(events);
  const upcomingClasses = Array.isArray(data?.upcomingClasses) ? data.upcomingClasses : [];

  return (
    <div className="acadSection">
      <div className="acadToolbar">
        <div style={{ flex: 1 }}>
          <strong>{monthLabel}</strong>
          <p className="acadItem__sub">
            {data?.range ? `${formatDate(data.range.from)} – ${formatDate(data.range.to)}` : 'Loading calendar range...'}
            {' · '}
            {events.length} event{events.length === 1 ? '' : 's'} (classes, deadlines, exams and institution events)
          </p>
        </div>
        <div className="acadToolbar__actions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => moveMonth(-1)}>
            Previous month
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => setAnchor(new Date(new Date().getFullYear(), new Date().getMonth(), 1))}>
            This month
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => moveMonth(1)}>
            Next month
          </button>
        </div>
      </div>

      {loading && !data ? <AcLoading label="Loading academic calendar..." /> : null}
      {error && !data ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {data ? (
        <div className="acadTwoCol">
          <SectionCard title="Month events" subtitle={`${events.length} scheduled item${events.length === 1 ? '' : 's'} in the selected month.`}>
            {grouped.length === 0 ? (
              <AcEmpty icon={<IconCalendar />} title="No events this month">
                Use the month controls to browse other periods of the academic calendar.
              </AcEmpty>
            ) : (
              <div className="acadStack">
                {grouped.map((group) => {
                  const badge = formatDayMonth(group.events[0]?.startsAt);
                  return (
                    <div className="acadStack" key={group.key}>
                      {group.events.map((event) => (
                        <div className="acadEventRow" key={event.id}>
                          <span className="acadEventRow__date">
                            {badge.day}
                            <small>{badge.month}</small>
                          </span>
                          <div className="acadEventRow__body">
                            <h4>{event.title}</h4>
                            <p>
                              {event.allDay ? 'All day' : formatDateTimeShort(event.startsAt)}
                              {event.location ? ` · ${event.location}` : ''}
                              {event.courseTitle ? ` · ${event.courseTitle}` : ''}
                            </p>
                            {event.description ? <p style={{ whiteSpace: 'pre-wrap' }}>{event.description}</p> : null}
                            <div className="acadFormActions" style={{ marginTop: 6 }}>
                              <AcBadge tone={event.type === 'exam' ? 'danger' : event.type === 'deadline' ? 'clay' : 'neutral'}>
                                {humanize(event.type) || 'Event'}
                              </AcBadge>
                              <AcBadge tone="neutral">{humanize(event.source) || 'Calendar'}</AcBadge>
                            </div>
                          </div>
                        </div>
                      ))}
                    </div>
                  );
                })}
              </div>
            )}
          </SectionCard>

          <SectionCard title="Upcoming classes" subtitle="Your next scheduled class meetings this week.">
            {upcomingClasses.length === 0 ? (
              <p className="acadItem__sub">No upcoming class meetings in the next seven days.</p>
            ) : (
              <ul className="acadEventList">
                {upcomingClasses.map((item, index) => (
                  <li className="acadEventRow" key={`${item.id}-${item.date}-${index}`}>
                    <span className="acadEventRow__date">
                      {formatDayMonth(item.startsAtDateTime || item.date).day}
                      <small>{formatDayMonth(item.startsAtDateTime || item.date).month}</small>
                    </span>
                    <div className="acadEventRow__body">
                      <h4>{item.courseCode ? `${item.courseCode} · ` : ''}{item.courseTitle || 'Class'}</h4>
                      <p>
                        {item.startsAt} – {item.endsAt}
                        {item.room ? ` · ${item.room}` : ''}
                      </p>
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </SectionCard>
        </div>
      ) : null}
    </div>
  );
};

/* --------------------------------------------------------------------------
 * Assignments
 * ------------------------------------------------------------------------ */

const AssignmentDetail = ({ token, detail, loading, error, onRetry, onBack, onSubmitted, downloadError, setDownloadError }) => {
  const [content, setContent] = useState('');
  const [file, setFile] = useState(null);
  const [submitting, setSubmitting] = useState(false);
  const [actionError, setActionError] = useState('');
  const [success, setSuccess] = useState('');
  const fileInputRef = useRef(null);

  useEffect(() => {
    setContent('');
    setFile(null);
    if (fileInputRef.current) fileInputRef.current.value = '';
    setActionError('');
    setSuccess('');
  }, [detail?.id]);

  const download = async (kind, item) => {
    setDownloadError('');
    try {
      if (kind === 'attachment') {
        await academicApi.downloadStudentAssignmentAttachment(token, detail.id, item.name || 'assignment-attachment');
      } else {
        await academicApi.downloadStudentSubmissionFile(token, detail.submission.id, item.name || 'submission-file');
      }
    } catch (err) {
      setDownloadError(getApiErrorMessage(err, 'Unable to download the file.'));
    }
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (!token || submitting || !detail) return;
    setActionError('');
    setSuccess('');
    const trimmed = content.trim();
    if (!trimmed && !file) {
      setActionError('Add a written response or attach a file before submitting.');
      return;
    }
    setSubmitting(true);
    try {
      let payload;
      if (file) {
        payload = new FormData();
        if (trimmed) payload.append('content', trimmed);
        payload.append('file', file);
      } else {
        payload = { content: trimmed };
      }
      await academicApi.submitAssignment(token, detail.id, payload);
      setContent('');
      setFile(null);
      if (fileInputRef.current) fileInputRef.current.value = '';
      setSuccess(detail.submission ? 'Submission updated successfully.' : 'Assignment submitted successfully.');
      await onSubmitted();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to submit the assignment.'));
    } finally {
      setSubmitting(false);
    }
  };

  if (loading) return <AcLoading label="Loading assignment details..." />;
  if (error) {
    return (
      <div className="acadStack">
        <div className="acadFormActions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>Back to assignments</button>
        </div>
        <AcAlert onRetry={onRetry}>{error}</AcAlert>
      </div>
    );
  }
  if (!detail) return null;

  const submission = detail.submission || null;
  const graded = submission?.status === 'graded';

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>Back to assignments</button>
      </div>
      <SectionCard
        title={detail.title || 'Assignment'}
        subtitle={[detail.course?.courseCode, detail.course?.title].filter(Boolean).join(' · ') || 'Course assignment'}
      >
        <div className="acadBreakdown">
          <div className="acadBreakdown__cell">
            <span>Due</span>
            <strong>{formatDateTimeShort(detail.dueAt) || '—'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Max score</span>
            <strong>{detail.maxScore ?? '—'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Late work</span>
            <strong>{detail.allowLate ? `Allowed (-${detail.latePenaltyPercent ?? 0}%)` : 'Not accepted'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Status</span>
            <strong>{submission ? humanize(submission.status) : 'Not submitted'}</strong>
          </div>
        </div>

        {detail.instructions ? (
          <div style={{ marginTop: 14 }}>
            <h4 className="acadItem__sub" style={{ fontWeight: 700 }}>Instructions</h4>
            <p style={{ whiteSpace: 'pre-wrap', marginTop: 4 }}>{detail.instructions}</p>
          </div>
        ) : null}

        {detail.attachment ? (
          <div className="acadFormActions" style={{ marginTop: 12 }}>
            <span className="acadItem__sub">
              Attachment: {detail.attachment.name || 'Assignment file'}
              {detail.attachment.size ? ` (${formatFileSize(detail.attachment.size)})` : ''}
            </span>
            <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => download('attachment', detail.attachment)}>
              Download attachment
            </button>
          </div>
        ) : null}

        {downloadError ? <div style={{ marginTop: 10 }}><AcAlert>{downloadError}</AcAlert></div> : null}
      </SectionCard>

      {submission ? (
        <SectionCard title="Your submission" subtitle={`Submitted ${formatDateTimeShort(submission.submittedAt)}${submission.isLate ? ' (late)' : ''}`}>
          <div className="acadFormActions">
            <AcBadge tone={submissionStatusTone(submission.status)}>{humanize(submission.status) || 'Submitted'}</AcBadge>
            {submission.isLate ? <AcBadge tone="clay">Late</AcBadge> : null}
          </div>
          {submission.content ? (
            <p style={{ whiteSpace: 'pre-wrap', marginTop: 10 }}>{submission.content}</p>
          ) : null}
          {submission.file ? (
            <div className="acadFormActions" style={{ marginTop: 10 }}>
              <span className="acadItem__sub">
                {submission.file.name || 'Submission file'}
                {submission.file.size ? ` (${formatFileSize(submission.file.size)})` : ''}
              </span>
              <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => download('submission', submission.file)}>
                Download submission file
              </button>
            </div>
          ) : null}
          {graded ? (
            <div className="acadBreakdown" style={{ marginTop: 14 }}>
              <div className="acadBreakdown__cell">
                <span>Score</span>
                <strong>{formatScore(submission.score, submission.maxScore)}</strong>
              </div>
              <div className="acadBreakdown__cell">
                <span>Percentage</span>
                <strong>{formatPercent(submission.percentage)}</strong>
              </div>
              <div className="acadBreakdown__cell">
                <span>Graded</span>
                <strong>{formatDateTimeShort(submission.gradedAt) || '—'}</strong>
              </div>
            </div>
          ) : null}
          {submission.feedback ? (
            <div style={{ marginTop: 12 }}>
              <h4 className="acadItem__sub" style={{ fontWeight: 700 }}>Instructor feedback</h4>
              <p style={{ whiteSpace: 'pre-wrap', marginTop: 4 }}>{submission.feedback}</p>
            </div>
          ) : null}
        </SectionCard>
      ) : null}

      {!graded ? (
        <SectionCard
          title={submission ? 'Resubmit assignment' : 'Submit assignment'}
          subtitle="You can update your submission until it is graded. Submit written text, a file, or both."
        >
          {success ? <AcAlert tone="success">{success}</AcAlert> : null}
          {actionError ? <AcAlert>{actionError}</AcAlert> : null}
          <form className="acadForm" onSubmit={handleSubmit} style={{ marginTop: 10 }}>
            <AcField label="Written response" htmlFor="student-assignment-content" hint="Up to 50,000 characters.">
              <textarea
                id="student-assignment-content"
                className="ui-input"
                rows={5}
                value={content}
                maxLength={50000}
                onChange={(event) => setContent(event.target.value)}
                placeholder="Type your answer or notes for the instructor..."
              />
            </AcField>
            <AcField label="Attach a file" htmlFor="student-assignment-file" hint="Optional. PDF, document, slides, spreadsheet, archive, image or text up to 10 MB.">
              <input
                id="student-assignment-file"
                ref={fileInputRef}
                className="ui-input"
                type="file"
                onChange={(event) => setFile(event.target.files?.[0] || null)}
              />
            </AcField>
            {file ? <p className="acadItem__sub">Selected file: {file.name} ({formatFileSize(file.size)})</p> : null}
            <div className="acadFormActions">
              <button type="submit" className="ui-btn ui-btn--primary ui-btn--sm" disabled={submitting}>
                {submitting ? 'Submitting...' : submission ? 'Resubmit assignment' : 'Submit assignment'}
              </button>
            </div>
          </form>
        </SectionCard>
      ) : (
        <AcAlert tone="success">This assignment has been graded and is locked.</AcAlert>
      )}
    </div>
  );
};

const AssignmentsPanel = ({ token, courses }) => {
  const [course, setCourse] = useState('');
  const [status, setStatus] = useState('all');
  const [page, setPage] = useState(1);
  const [selectedId, setSelectedId] = useState(null);
  const [detail, setDetail] = useState(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detailError, setDetailError] = useState('');
  const [downloadError, setDownloadError] = useState('');

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listStudentAssignments(token, { course, status, page, per_page: 10 }),
    [token, course, status, page],
    { initial: { items: [], pagination: null } },
  );

  const loadDetail = useCallback(async (id) => {
    if (!id) return;
    setDetailLoading(true);
    setDetailError('');
    try {
      setDetail(await academicApi.getStudentAssignment(token, id));
    } catch (err) {
      setDetailError(getApiErrorMessage(err, 'Unable to load the assignment.'));
    } finally {
      setDetailLoading(false);
    }
  }, [token]);

  const openDetail = (id) => {
    setDownloadError('');
    setSelectedId(id);
    setDetail(null);
    loadDetail(id);
  };

  const closeDetail = () => {
    setSelectedId(null);
    setDetail(null);
    setDetailError('');
    setDownloadError('');
    reload();
  };

  const refreshAfterSubmit = async () => {
    await loadDetail(selectedId);
    reload();
  };

  if (selectedId) {
    return (
      <AssignmentDetail
        token={token}
        detail={detail}
        loading={detailLoading}
        error={detailError}
        onRetry={() => loadDetail(selectedId)}
        onBack={closeDetail}
        onSubmitted={refreshAfterSubmit}
        downloadError={downloadError}
        setDownloadError={setDownloadError}
      />
    );
  }

  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      <div className="acadToolbar">
        <AcField label="Course" htmlFor="student-assignment-course">
          <select id="student-assignment-course" className="ui-input" value={course} onChange={(event) => { setCourse(event.target.value); setPage(1); }}>
            <option value="">All courses</option>
            {(courses || []).map((item) => (
              <option key={item.id} value={item.id}>{[item.courseCode, item.title].filter(Boolean).join(' · ')}</option>
            ))}
          </select>
        </AcField>
        <AcField label="Status" htmlFor="student-assignment-status">
          <select id="student-assignment-status" className="ui-input" value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
            <option value="all">All statuses</option>
            <option value="pending">Not submitted</option>
            <option value="submitted">Submitted</option>
            <option value="graded">Graded</option>
          </select>
        </AcField>
        <div className="acadToolbar__actions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>Refresh</button>
        </div>
      </div>

      {loading && items.length === 0 ? <AcLoading label="Loading assignments..." /> : null}
      {error && items.length === 0 ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}
      {error && items.length > 0 ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading || items.length > 0 ? (
        items.length === 0 && !error ? (
          <AcEmpty icon={<IconBook />} title="No assignments found">
            Assignments published by your instructors for enrolled courses will appear here.
          </AcEmpty>
        ) : (
          <div className="acadGridCards">
            {items.map((item) => {
              const submission = item.submission || null;
              return (
                <button
                  type="button"
                  key={item.id}
                  className="acadItem acadItem--interactive"
                  onClick={() => openDetail(item.id)}
                >
                  <div className="acadItem__head">
                    <h3>{item.title || 'Assignment'}</h3>
                    <AcBadge tone={submission ? submissionStatusTone(submission.status) : 'gold'}>
                      {submission ? humanize(submission.status) : 'Pending'}
                    </AcBadge>
                  </div>
                  <p className="acadItem__sub">
                    {[item.course?.courseCode, item.course?.title].filter(Boolean).join(' · ') || 'Course'}
                  </p>
                  <ul className="acadMeta">
                    <li>Due <strong>{formatDateTimeShort(item.dueAt) || '—'}</strong></li>
                    <li>Max <strong>{item.maxScore ?? '—'}</strong></li>
                    {item.allowLate ? <li><strong>Late allowed</strong></li> : null}
                  </ul>
                  {submission?.status === 'graded' ? (
                    <p className="acadItem__sub">
                      Score: <strong>{formatScore(submission.score, submission.maxScore)}</strong> ({formatPercent(submission.percentage)})
                    </p>
                  ) : null}
                  <span className="ui-btn ui-btn--secondary ui-btn--sm" style={{ alignSelf: 'flex-start', pointerEvents: 'none' }}>
                    {submission ? (submission.status === 'graded' ? 'View grade' : 'View submission') : 'Open assignment'} <IconArrowRight />
                  </span>
                </button>
              );
            })}
          </div>
        )
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />
    </div>
  );
};

/* --------------------------------------------------------------------------
 * Assessments
 * ------------------------------------------------------------------------ */

const AttemptRunner = ({ token, runner, onFinished, onExit }) => {
  const { attempt, questions = [] } = runner;
  const [answers, setAnswers] = useState(() => attemptAnswerState(questions, runner.savedAnswers || []));
  const [now, setNow] = useState(() => Date.now());
  const [savingId, setSavingId] = useState(null);
  const [savedId, setSavedId] = useState(null);
  const [error, setError] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const autoRef = useRef(false);
  const answersRef = useRef(answers);
  answersRef.current = answers;

  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(timer);
  }, []);

  const expired = isAttemptExpired(attempt, now);

  const saveAnswer = useCallback(async (question, answer) => {
    if (!token || isAttemptExpired(attempt, Date.now())) return;
    setSavingId(question.id);
    setError('');
    try {
      await academicApi.saveAttemptAnswer(token, attempt.id, answerPayloadForQuestion(question, answer));
      setSavedId(question.id);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save your answer.'));
    } finally {
      setSavingId(null);
    }
  }, [token, attempt]);

  const chooseOption = (question, optionId) => {
    const current = answersRef.current[question.id] || DEFAULT_ANSWER;
    const next = toggleOptionSelection(question, current, optionId);
    setAnswers((previous) => ({ ...previous, [question.id]: next }));
    setSavedId(null);
    saveAnswer(question, next);
  };

  const changeText = (question, value) => {
    setAnswers((previous) => ({
      ...previous,
      [question.id]: { ...(previous[question.id] || DEFAULT_ANSWER), answerText: value },
    }));
    setSavedId(null);
  };

  const blurText = (question) => {
    const answer = answersRef.current[question.id] || DEFAULT_ANSWER;
    if (String(answer.answerText || '').trim() !== '') saveAnswer(question, answer);
  };

  const autoSubmit = useCallback(async () => {
    if (!token || submitting || autoRef.current) return;
    autoRef.current = true;
    setSubmitting(true);
    setError('');
    try {
      const result = await academicApi.submitAttempt(token, attempt.id);
      onFinished(result);
    } catch (err) {
      setError(getApiErrorMessage(err, 'The attempt could not be submitted automatically. Please submit it again.'));
      setSubmitting(false);
    }
  }, [token, submitting, attempt.id, onFinished]);

  useEffect(() => {
    if (expired) autoSubmit();
  }, [expired, autoSubmit]);

  const handleSubmit = async () => {
    if (!token || submitting) return;
    if (!window.confirm('Submit this attempt now? You cannot change answers after submitting.')) return;
    setSubmitting(true);
    setError('');
    try {
      for (const question of questions) {
        const answer = answersRef.current[question.id] || DEFAULT_ANSWER;
        if (isQuestionAnswered(question, answer)) {
          await academicApi.saveAttemptAnswer(token, attempt.id, answerPayloadForQuestion(question, answer));
        }
      }
      const result = await academicApi.submitAttempt(token, attempt.id);
      autoRef.current = true;
      onFinished(result);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to submit the attempt.'));
      setSubmitting(false);
    }
  };

  return (
    <div className="acadSection">
      <div className="acadToolbar">
        <div style={{ flex: 1 }}>
          <strong>{attempt.assessmentTitle || 'Assessment'}</strong>
          <p className="acadItem__sub">Attempt {attempt.attemptNumber} · {questions.length} question{questions.length === 1 ? '' : 's'}</p>
        </div>
        <div className="acadToolbar__actions">
          {attempt.expiresAt ? (
            <span className="acadAttemptTimer">
              <IconClock /> {expired ? 'Time expired' : remainingTimeLabel(attempt.expiresAt, now)}
            </span>
          ) : null}
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onExit}>Save & exit</button>
        </div>
      </div>

      {expired ? <AcAlert>Time has expired. Your attempt is being submitted.</AcAlert> : null}
      {error ? <AcAlert>{error}</AcAlert> : null}

      {questions.map((question, index) => {
        const answer = answers[question.id] || DEFAULT_ANSWER;
        const choice = ['single_choice', 'multiple_choice', 'true_false'].includes(question.type);
        const savedLabel = savingId === question.id
          ? 'Saving...'
          : savedId === question.id
            ? 'Saved'
            : isQuestionAnswered(question, answer)
              ? 'Not saved yet'
              : 'Not answered';
        return (
          <div className="acadQuestion" key={question.id}>
            <div className="acadQuestion__head">
              <span>Question {index + 1}</span>
              <span className="acadItem__sub">{question.points ?? 0} pts · {humanize(question.type)}</span>
            </div>
            <p style={{ margin: 0, whiteSpace: 'pre-wrap' }}>{question.prompt}</p>
            {choice ? (
              <div className="acadStack">
                {(question.options || []).map((option) => {
                  const checked = (answer.selectedOptionIds || []).map(Number).includes(Number(option.id));
                  return (
                    <label className="acadChoice" key={option.id}>
                      <input
                        type={question.type === 'multiple_choice' ? 'checkbox' : 'radio'}
                        name={`attempt-question-${question.id}`}
                        checked={checked}
                        disabled={expired || submitting}
                        onChange={() => chooseOption(question, option.id)}
                      />
                      <span>{option.label}</span>
                    </label>
                  );
                })}
              </div>
            ) : (
              <textarea
                className="ui-input"
                rows={question.type === 'essay' ? 6 : 2}
                value={answer.answerText || ''}
                disabled={expired || submitting}
                onChange={(event) => changeText(question, event.target.value)}
                onBlur={() => blurText(question)}
                placeholder={question.type === 'essay' ? 'Write your response...' : 'Type your answer...'}
              />
            )}
            <div className="acadFormActions">
              <span className="acadItem__sub">{savedLabel}</span>
              {!choice && !expired ? (
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  disabled={savingId === question.id || submitting}
                  onClick={() => saveAnswer(question, answer)}
                >
                  Save answer
                </button>
              ) : null}
            </div>
          </div>
        );
      })}

      <div className="acadFormActions">
        <button type="button" className="ui-btn ui-btn--primary" onClick={handleSubmit} disabled={submitting}>
          {submitting ? 'Submitting...' : 'Submit attempt'}
        </button>
        <button type="button" className="ui-btn ui-btn--secondary" onClick={onExit} disabled={submitting}>
          Save & exit
        </button>
      </div>
    </div>
  );
};

const AttemptResultCard = ({ attempt, onDismiss }) => {
  if (!attempt) return null;
  const revealed = attempt.score !== null && attempt.score !== undefined;
  const answers = Array.isArray(attempt.answers) ? attempt.answers : [];
  return (
    <SectionCard
      title={`Attempt ${attempt.attemptNumber ?? ''} result`}
      subtitle={attempt.assessmentTitle || ''}
      action={onDismiss ? (
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onDismiss}>Dismiss</button>
      ) : null}
    >
      <div className="acadFormActions" style={{ marginBottom: 10 }}>
        <AcBadge tone={attemptStatusTone(attempt.status)}>{humanize(attempt.status)}</AcBadge>
        {attempt.passed !== null && attempt.passed !== undefined ? (
          <AcBadge tone={attempt.passed ? 'forest' : 'danger'}>{attempt.passed ? 'Passed' : 'Not passed'}</AcBadge>
        ) : null}
        {attempt.submittedAt ? <span className="acadItem__sub">Submitted {formatDateTimeShort(attempt.submittedAt)}</span> : null}
      </div>
      {revealed ? (
        <div className="acadBreakdown">
          <div className="acadBreakdown__cell">
            <span>Score</span>
            <strong>{formatScore(attempt.score, attempt.maxScore)}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Percentage</span>
            <strong>{formatPercent(attempt.percentage)}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Status</span>
            <strong>{humanize(attempt.status)}</strong>
          </div>
        </div>
      ) : (
        <p className="acadItem__sub">
          {attempt.status === 'submitted'
            ? 'Submitted — written answers are awaiting instructor grading.'
            : attempt.showResults === false
              ? 'This assessment does not reveal scores after submission.'
              : 'Result not available yet.'}
        </p>
      )}
      {answers.length > 0 ? (
        <div className="acadStack" style={{ marginTop: 14 }}>
          {answers.map((answer) => (
            <div className="acadQuestion" key={answer.id || answer.questionId}>
              <div className="acadQuestion__head">
                <span>{answer.prompt || 'Question'}</span>
                {answer.awardedPoints !== null && answer.awardedPoints !== undefined ? (
                  <span className="acadItem__sub">{answer.awardedPoints} pts</span>
                ) : null}
              </div>
              {answer.answerText ? (
                <p style={{ margin: 0, whiteSpace: 'pre-wrap' }}>{answer.answerText}</p>
              ) : null}
              {Array.isArray(answer.selectedOptionIds) && answer.selectedOptionIds.length > 0 ? (
                <p className="acadItem__sub">Selected option IDs: {answer.selectedOptionIds.join(', ')}</p>
              ) : null}
              {answer.isCorrect !== null && answer.isCorrect !== undefined ? (
                <div className="acadFormActions">
                  <AcBadge tone={answer.isCorrect ? 'forest' : 'danger'}>{answer.isCorrect ? 'Correct' : 'Incorrect'}</AcBadge>
                </div>
              ) : null}
              {answer.feedback ? <p className="acadItem__sub">Feedback: {answer.feedback}</p> : null}
            </div>
          ))}
        </div>
      ) : null}
    </SectionCard>
  );
};

const AssessmentDetail = ({
  detail,
  loading,
  error,
  onRetry,
  onBack,
  actionBusy,
  startOrResume,
  reviewAttempt,
}) => {
  if (loading) return <AcLoading label="Loading assessment details..." />;
  if (error) {
    return (
      <div className="acadStack">
        <div className="acadFormActions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>Back to assessments</button>
        </div>
        <AcAlert onRetry={onRetry}>{error}</AcAlert>
      </div>
    );
  }
  if (!detail) return null;
  const state = detail.userState || {};
  const attempts = Array.isArray(detail.attempts) ? detail.attempts : [];
  const canStart = Boolean(state.canAttempt) && !state.hasActiveAttempt;

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>Back to assessments</button>
      </div>
      <SectionCard
        title={detail.title || 'Assessment'}
        subtitle={[detail.course?.courseCode, detail.course?.title].filter(Boolean).join(' · ') || 'Course assessment'}
        action={(
          <div className="acadFormActions">
            <AcBadge tone="neutral">{humanize(detail.type)}</AcBadge>
            {state.hasActiveAttempt ? (
              <button type="button" className="ui-btn ui-btn--primary ui-btn--sm" onClick={() => startOrResume(detail)} disabled={actionBusy}>
                {actionBusy ? 'Opening...' : 'Resume attempt'}
              </button>
            ) : canStart ? (
              <button type="button" className="ui-btn ui-btn--primary ui-btn--sm" onClick={() => startOrResume(detail)} disabled={actionBusy}>
                {actionBusy ? 'Starting...' : 'Start attempt'}
              </button>
            ) : (
              <AcBadge tone="gold">{state.remainingAttempts === 0 ? 'No attempts left' : 'Window closed'}</AcBadge>
            )}
          </div>
        )}
      >
        {detail.instructions ? <p style={{ whiteSpace: 'pre-wrap', marginTop: 0 }}>{detail.instructions}</p> : null}
        <div className="acadBreakdown">
          <div className="acadBreakdown__cell">
            <span>Opens</span>
            <strong>{formatDateTimeShort(detail.startsAt) || 'Anytime'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Closes</span>
            <strong>{formatDateTimeShort(detail.endsAt) || 'No closing date'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Duration</span>
            <strong>{detail.durationMinutes ? `${detail.durationMinutes} min` : 'Untimed'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Attempts</span>
            <strong>{state.attemptsCount ?? attempts.length} / {detail.maxAttempts ?? 1}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Passing</span>
            <strong>{formatPercent(detail.passingPercent)}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Questions</span>
            <strong>{detail.questionsCount ?? 0} · {detail.totalPoints ?? 0} pts</strong>
          </div>
        </div>
        {state.bestPercentage !== null && state.bestPercentage !== undefined ? (
          <p className="acadItem__sub" style={{ marginTop: 10 }}>Best graded percentage: <strong>{formatPercent(state.bestPercentage)}</strong></p>
        ) : null}
        {state.pendingManualGrading > 0 ? (
          <p className="acadItem__sub">You have {state.pendingManualGrading} submitted attempt{state.pendingManualGrading === 1 ? '' : 's'} awaiting manual grading.</p>
        ) : null}
      </SectionCard>

      <SectionCard title="Your attempts" subtitle="Attempt history and results for this assessment.">
        {attempts.length === 0 ? (
          <p className="acadItem__sub">You have not attempted this assessment yet.</p>
        ) : (
          <div className="acadTableWrap">
            <table className="acadTable">
              <thead>
                <tr>
                  <th>Attempt</th>
                  <th>Status</th>
                  <th>Score</th>
                  <th>Percentage</th>
                  <th>Submitted</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {attempts.map((attempt) => (
                  <tr key={attempt.id}>
                    <td><strong>#{attempt.attemptNumber}</strong></td>
                    <td><AcBadge tone={attemptStatusTone(attempt.status)}>{humanize(attempt.status)}</AcBadge></td>
                    <td>{attempt.score !== null && attempt.score !== undefined ? formatScore(attempt.score, attempt.maxScore) : '—'}</td>
                    <td>{attempt.percentage !== null && attempt.percentage !== undefined ? formatPercent(attempt.percentage) : '—'}</td>
                    <td>{formatDateTimeShort(attempt.submittedAt) || '—'}</td>
                    <td>
                      {attempt.status === 'in_progress' ? (
                        <button type="button" className="ui-btn ui-btn--primary ui-btn--sm" onClick={() => startOrResume(detail)} disabled={actionBusy}>
                          Resume
                        </button>
                      ) : (
                        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => reviewAttempt(attempt.id)} disabled={actionBusy}>
                          View attempt
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </SectionCard>
    </div>
  );
};

const AssessmentsPanel = ({ token, courses }) => {
  const [course, setCourse] = useState('');
  const [availability, setAvailability] = useState('all');
  const [page, setPage] = useState(1);
  const [selectedId, setSelectedId] = useState(null);
  const [selected, setSelected] = useState(null);
  const [detailLoading, setDetailLoading] = useState(false);
  const [detailError, setDetailError] = useState('');
  const [actionError, setActionError] = useState('');
  const [actionBusy, setActionBusy] = useState(false);
  const [runner, setRunner] = useState(null);
  const [result, setResult] = useState(null);
  const [success, setSuccess] = useState('');

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listStudentAssessments(token, { course, availability, page, per_page: 10 }),
    [token, course, availability, page],
    { initial: { items: [], pagination: null } },
  );

  const refreshDetail = useCallback(async (id) => {
    if (!id) return;
    setDetailLoading(true);
    setDetailError('');
    try {
      const detail = await academicApi.getStudentAssessment(token, id);
      setSelected(detail);
      return detail;
    } catch (err) {
      setDetailError(getApiErrorMessage(err, 'Unable to load the assessment.'));
      return null;
    } finally {
      setDetailLoading(false);
    }
  }, [token]);

  const openDetail = async (id) => {
    setSelectedId(id);
    setSelected(null);
    setRunner(null);
    setResult(null);
    setSuccess('');
    setActionError('');
    await refreshDetail(id);
  };

  const closeDetail = () => {
    setSelectedId(null);
    setSelected(null);
    setDetailError('');
    setActionError('');
    setRunner(null);
    setResult(null);
    setSuccess('');
    reload();
  };

  const startOrResume = async (assessment) => {
    if (!token || actionBusy || !assessment) return;
    setActionBusy(true);
    setActionError('');
    setSuccess('');
    try {
      const state = assessment.userState || {};
      if (state.hasActiveAttempt && state.activeAttemptId) {
        const payload = await academicApi.getAttempt(token, state.activeAttemptId);
        if (payload.autoSubmitted || payload.attempt?.status !== 'in_progress') {
          setResult(payload.attempt);
          if (payload.autoSubmitted) setSuccess('Time expired — your attempt was submitted automatically.');
          await refreshDetail(assessment.id);
          reload();
          return;
        }
        setResult(null);
        setRunner({ attempt: payload.attempt, questions: payload.questions || [], savedAnswers: payload.attempt.answers || [] });
      } else {
        const payload = await academicApi.startAssessmentAttempt(token, assessment.id);
        if (payload.attempt?.status !== 'in_progress') {
          setResult(payload.attempt);
          await refreshDetail(assessment.id);
          reload();
          return;
        }
        setResult(null);
        setRunner({ attempt: payload.attempt, questions: payload.questions || [], savedAnswers: payload.attempt.answers || [] });
      }
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to start the attempt.'));
    } finally {
      setActionBusy(false);
    }
  };

  const reviewAttempt = async (attemptId) => {
    if (!token || actionBusy || !attemptId) return;
    setActionBusy(true);
    setActionError('');
    try {
      const payload = await academicApi.getAttempt(token, attemptId);
      setResult(payload.attempt);
      if (payload.autoSubmitted) {
        setSuccess('Time expired — your attempt was submitted automatically.');
        if (selectedId) await refreshDetail(selectedId);
        reload();
      }
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to load the attempt.'));
    } finally {
      setActionBusy(false);
    }
  };

  const handleFinished = async (attemptResult) => {
    setRunner(null);
    setResult(attemptResult || null);
    setSuccess('Assessment submitted successfully.');
    if (selectedId) await refreshDetail(selectedId);
    reload();
  };

  const exitRunner = () => {
    setRunner(null);
    setSuccess('Your answers were saved. Resume the attempt before its timer expires.');
  };

  const items = Array.isArray(data?.items) ? data.items : [];

  if (runner) {
    return (
      <AttemptRunner
        token={token}
        runner={runner}
        onFinished={handleFinished}
        onExit={exitRunner}
      />
    );
  }

  if (selectedId) {
    return (
      <div className="acadSection">
        {success ? <AcAlert tone="success">{success}</AcAlert> : null}
        {actionError ? <AcAlert onRetry={() => refreshDetail(selectedId)} retryLabel="Reload">{actionError}</AcAlert> : null}
        {result ? <AttemptResultCard attempt={result} onDismiss={() => setResult(null)} /> : null}
        <AssessmentDetail
          detail={selected}
          loading={detailLoading}
          error={detailError}
          onRetry={() => refreshDetail(selectedId)}
          onBack={closeDetail}
          actionBusy={actionBusy}
          startOrResume={startOrResume}
          reviewAttempt={reviewAttempt}
        />
      </div>
    );
  }

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Course" htmlFor="student-assessment-course">
          <select id="student-assessment-course" className="ui-input" value={course} onChange={(event) => { setCourse(event.target.value); setPage(1); }}>
            <option value="">All courses</option>
            {(courses || []).map((item) => (
              <option key={item.id} value={item.id}>{[item.courseCode, item.title].filter(Boolean).join(' · ')}</option>
            ))}
          </select>
        </AcField>
        <AcField label="Availability" htmlFor="student-assessment-availability">
          <select id="student-assessment-availability" className="ui-input" value={availability} onChange={(event) => { setAvailability(event.target.value); setPage(1); }}>
            <option value="all">All</option>
            <option value="available">Open now</option>
            <option value="upcoming">Upcoming</option>
            <option value="closed">Closed</option>
          </select>
        </AcField>
        <div className="acadToolbar__actions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>Refresh</button>
        </div>
      </div>

      {loading && items.length === 0 ? <AcLoading label="Loading assessments..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconAward />} title="No assessments found">
          Quizzes, exams and practice assessments published for your enrolled courses will appear here.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadGridCards">
          {items.map((item) => {
            const state = item.userState || {};
            return (
              <article className="acadItem" key={item.id}>
                <div className="acadItem__head">
                  <h3>{item.title || 'Assessment'}</h3>
                  <AcBadge tone="neutral">{humanize(item.type)}</AcBadge>
                </div>
                <p className="acadItem__sub">
                  {[item.course?.courseCode, item.course?.title].filter(Boolean).join(' · ') || 'Course'}
                </p>
                <ul className="acadMeta">
                  <li><strong>{item.questionsCount ?? 0}</strong> questions</li>
                  <li><strong>{item.totalPoints ?? 0}</strong> pts</li>
                  <li><strong>{item.durationMinutes ? `${item.durationMinutes} min` : 'Untimed'}</strong></li>
                  <li>Attempts <strong>{state.attemptsCount ?? 0}/{item.maxAttempts ?? 1}</strong></li>
                </ul>
                <p className="acadItem__sub">
                  {item.startsAt ? `Opens ${formatDateTimeShort(item.startsAt)}` : 'Open availability'}
                  {item.endsAt ? ` · Closes ${formatDateTimeShort(item.endsAt)}` : ''}
                </p>
                {state.bestPercentage !== null && state.bestPercentage !== undefined ? (
                  <p className="acadItem__sub">Best result: <strong>{formatPercent(state.bestPercentage)}</strong></p>
                ) : null}
                <div className="acadFormActions">
                  <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => openDetail(item.id)}>
                    Details
                  </button>
                  {state.hasActiveAttempt ? (
                    <button type="button" className="ui-btn ui-btn--primary ui-btn--sm" onClick={() => openDetail(item.id)}>
                      Resume <IconArrowRight />
                    </button>
                  ) : state.canAttempt ? (
                    <button type="button" className="ui-btn ui-btn--primary ui-btn--sm" onClick={() => openDetail(item.id)}>
                      Open <IconArrowRight />
                    </button>
                  ) : (
                    <AcBadge tone="gold">{state.remainingAttempts === 0 ? 'Attempts used' : 'Not open'}</AcBadge>
                  )}
                </div>
              </article>
            );
          })}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />
    </div>
  );
};

/* --------------------------------------------------------------------------
 * Attendance
 * ------------------------------------------------------------------------ */

const AttendancePanel = ({ token }) => {
  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.getStudentAttendance(token),
    [token],
    { initial: null },
  );

  if (loading && !data) return <AcLoading label="Loading attendance records..." />;
  if (error && !data) return <AcAlert onRetry={reload}>{error}</AcAlert>;
  if (!data) return null;

  const overall = data.overall || {};
  const courses = Array.isArray(data.courses) ? data.courses : [];
  const warnings = Array.isArray(data.warnings) ? data.warnings : [];

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>Refresh</button>
      </div>

      <div className="dashStats">
        <StatCard label="Attendance" value={formatPercent(overall.percentage)} hint={data.rule?.description || 'Weighted across recorded sessions'} icon={<IconCalendar />} />
        <StatCard label="Present" value={Number(overall.present) || 0} hint={`${Number(overall.excused) || 0} excused`} icon={<IconCheck />} tone="clay" />
        <StatCard label="Late" value={Number(overall.late) || 0} hint="Late counts half" icon={<IconClock />} tone="gold" />
        <StatCard label="Absent" value={Number(overall.absent) || 0} hint={`${Number(overall.totalSessions) || 0} sessions recorded`} icon={<IconChart />} />
      </div>

      {warnings.length > 0 ? (
        <AcAlert>
          Attendance warning: {warnings.map((warning) => `${warning.courseTitle || 'Course'} (${formatPercent(warning.percentage)})`).join(', ')} below the {overall.warningThreshold ?? data.rule?.warningThreshold ?? 75}% threshold.
        </AcAlert>
      ) : null}

      {courses.length === 0 ? (
        <AcEmpty icon={<IconCalendar />} title="No attendance records yet">
          Attendance summaries appear once instructors record your attendance in enrolled courses.
        </AcEmpty>
      ) : (
        <div className="acadStack">
          {courses.map((row) => {
            const stats = row.stats || {};
            const history = Array.isArray(row.history) ? row.history : [];
            return (
              <SectionCard
                key={row.enrollmentId || row.course?.id}
                title={[row.course?.courseCode, row.course?.title].filter(Boolean).join(' · ') || 'Course'}
                subtitle={`${row.course?.creditUnits ?? 0} credit units`}
                action={(
                  <div className="acadFormActions">
                    {stats.warning ? <AcBadge tone="danger">Below threshold</AcBadge> : <AcBadge tone="forest">On track</AcBadge>}
                    <AcBadge tone="neutral">{formatPercent(stats.percentage)}</AcBadge>
                  </div>
                )}
              >
                <div className="acadBreakdown">
                  <div className="acadBreakdown__cell"><span>Present</span><strong>{Number(stats.present) || 0}</strong></div>
                  <div className="acadBreakdown__cell"><span>Late</span><strong>{Number(stats.late) || 0}</strong></div>
                  <div className="acadBreakdown__cell"><span>Absent</span><strong>{Number(stats.absent) || 0}</strong></div>
                  <div className="acadBreakdown__cell"><span>Excused</span><strong>{Number(stats.excused) || 0}</strong></div>
                </div>
                {history.length === 0 ? (
                  <p className="acadItem__sub" style={{ marginTop: 12 }}>No attendance history recorded for this course yet.</p>
                ) : (
                  <div className="acadTableWrap" style={{ marginTop: 12 }}>
                    <table className="acadTable">
                      <thead>
                        <tr>
                          <th>Date</th>
                          <th>Topic</th>
                          <th>Status</th>
                          <th>Remarks</th>
                        </tr>
                      </thead>
                      <tbody>
                        {history.map((entry) => (
                          <tr key={entry.id || entry.sessionId}>
                            <td>{formatDate(entry.date)}</td>
                            <td>{entry.topic || 'Class session'}</td>
                            <td><AcBadge tone={attendanceTone(entry.status)}>{humanize(entry.status) || '—'}</AcBadge></td>
                            <td>{entry.remarks || '—'}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </SectionCard>
            );
          })}
        </div>
      )}
    </div>
  );
};

/* --------------------------------------------------------------------------
 * Performance / GPA
 * ------------------------------------------------------------------------ */

const PerformancePanel = ({ token }) => {
  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.getStudentPerformance(token),
    [token],
    { initial: null },
  );

  if (loading && !data) return <AcLoading label="Loading academic performance..." />;
  if (error && !data) return <AcAlert onRetry={reload}>{error}</AcAlert>;
  if (!data) return null;

  const summary = data.summary || {};
  const terms = Array.isArray(data.terms) ? data.terms : [];
  const scale = Array.isArray(data.gradeScale) ? data.gradeScale : [];
  const trend = Array.isArray(data.trend) ? data.trend : [];

  const gradeTone = (row) => {
    if (!row || row.letterGrade === null || row.letterGrade === undefined) return 'neutral';
    if (row.passing === false) return 'danger';
    if (row.status !== 'finalized') return 'gold';
    return 'forest';
  };

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <AcBadge tone="forest">GPA scale {data.gpaScale ?? 4.0}</AcBadge>
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>Refresh</button>
      </div>

      <div className="dashStats">
        <StatCard label="Cumulative GPA" value={formatGpa(summary.cumulativeGpa)} hint={`${Number(summary.gradedCredits) || 0} graded credits`} icon={<IconGraduation />} />
        <StatCard label="Average score" value={formatPercent(summary.averageScore)} hint={`${Number(summary.finalizedCourses) || 0} finalized courses`} icon={<IconChart />} tone="clay" />
        <StatCard label="Earned credits" value={Number(summary.earnedCredits) || 0} hint={`${Number(summary.totalCredits) || 0} total credits`} icon={<IconAward />} tone="gold" />
        <StatCard label="Quality points" value={Number(summary.qualityPoints || 0).toFixed(2)} hint={`${Number(summary.pendingCourses) || 0} pending grades`} icon={<IconLayers />} />
      </div>

      <div className="acadTwoCol acadTwoCol--even">
        <SectionCard title="GPA trend" subtitle="Cumulative GPA by term using finalized grades only.">
          <BarList items={trend.map((point) => ({ label: point.label, value: point.value !== null && point.value !== undefined ? Number(point.value) * 25 : null }))} emptyLabel="Finalize course grades to build your GPA trend." />
          <p className="acadItem__sub" style={{ marginTop: 8 }}>Bars are scaled to a 4.0 GPA scale.</p>
        </SectionCard>

        <SectionCard title="Grade scale" subtitle="Score ranges, grade points and passing status.">
          {scale.length === 0 ? (
            <p className="acadItem__sub">Grade scale is not configured.</p>
          ) : (
            <div className="acadTableWrap">
              <table className="acadTable">
                <thead>
                  <tr>
                    <th>Grade</th>
                    <th>Range</th>
                    <th>Points</th>
                    <th>Passing</th>
                  </tr>
                </thead>
                <tbody>
                  {scale.map((entry) => (
                    <tr key={entry.letter}>
                      <td><span className={`acadGradePill${entry.isPassing ? '' : ' acadGradePill--fail'}`}>{entry.letter}</span></td>
                      <td>{Number(entry.minPercent)}% – {Number(entry.maxPercent)}%</td>
                      <td>{Number(entry.gradePoints).toFixed(2)}</td>
                      <td>{entry.isPassing ? 'Yes' : 'No'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </SectionCard>
      </div>

      <SectionCard title="Grades by term" subtitle="Finalized grades count toward GPA; draft and pending courses are listed without exposing drafts.">
        {terms.length === 0 ? (
          <AcEmpty icon={<IconGraduation />} title="No academic terms yet">
            Course grades will appear by term once you are enrolled in graded courses.
          </AcEmpty>
        ) : (
          <div className="acadStack">
            {terms.map((term) => (
              <div className="acadItem" key={term.key}>
                <div className="acadItem__head">
                  <div>
                    <h4>{term.label || 'Term'}</h4>
                    <p className="acadItem__sub">
                      {term.startsOn ? formatDate(term.startsOn) : '—'} – {term.endsOn ? formatDate(term.endsOn) : '—'}
                    </p>
                  </div>
                  <div className="acadFormActions">
                    <AcBadge tone="neutral">{term.gradedCourses ?? 0}/{term.courseCount ?? 0} graded</AcBadge>
                    <AcBadge tone="forest">GPA {formatGpa(term.gpa)}</AcBadge>
                  </div>
                </div>
                {(term.courses || []).length === 0 ? (
                  <p className="acadItem__sub">No courses in this term.</p>
                ) : (
                  <div className="acadTableWrap">
                    <table className="acadTable">
                      <thead>
                        <tr>
                          <th>Course</th>
                          <th>Credits</th>
                          <th>Score</th>
                          <th>Grade</th>
                          <th>Points</th>
                          <th>Status</th>
                          <th>Remarks</th>
                        </tr>
                      </thead>
                      <tbody>
                        {(term.courses || []).map((row) => (
                          <tr key={`${term.key}-${row.enrollmentId || row.course?.id}`}>
                            <td>
                              <strong>{row.course?.courseCode ? `${row.course.courseCode} · ` : ''}{row.course?.title || 'Course'}</strong>
                            </td>
                            <td>{Number(row.course?.creditUnits) || 0}</td>
                            <td>{row.scorePercent !== null && row.scorePercent !== undefined ? formatPercent(row.scorePercent) : '—'}</td>
                            <td>
                              <span className={`acadGradePill${row.letterGrade ? (row.passing === false ? ' acadGradePill--fail' : '') : ' acadGradePill--pending'}`}>
                                {row.letterGrade || 'Pending'}
                              </span>
                            </td>
                            <td>{row.gradePoints !== null && row.gradePoints !== undefined ? Number(row.gradePoints).toFixed(2) : '—'}</td>
                            <td><AcBadge tone={gradeTone(row)}>{humanize(row.status) || 'Pending'}</AcBadge></td>
                            <td>{row.remarks || '—'}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </div>
            ))}
          </div>
        )}
      </SectionCard>
    </div>
  );
};

/* --------------------------------------------------------------------------
 * Resources
 * ------------------------------------------------------------------------ */

const ResourcesPanel = ({ token, courses }) => {
  const [course, setCourse] = useState('');
  const [type, setType] = useState('');
  const [page, setPage] = useState(1);
  const [downloadError, setDownloadError] = useState('');
  const [downloadingId, setDownloadingId] = useState(null);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listStudentResources(token, { course, type, page, per_page: 12 }),
    [token, course, type, page],
    { initial: { items: [], pagination: null } },
  );

  const download = async (item) => {
    if (!token || downloadingId) return;
    setDownloadError('');
    setDownloadingId(item.id);
    try {
      await academicApi.downloadStudentResource(token, item.id, item.fileName || 'course-resource');
    } catch (err) {
      setDownloadError(getApiErrorMessage(err, 'Unable to download the resource.'));
    } finally {
      setDownloadingId(null);
    }
  };

  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      <div className="acadToolbar">
        <AcField label="Course" htmlFor="student-resource-course">
          <select id="student-resource-course" className="ui-input" value={course} onChange={(event) => { setCourse(event.target.value); setPage(1); }}>
            <option value="">All courses</option>
            {(courses || []).map((item) => (
              <option key={item.id} value={item.id}>{[item.courseCode, item.title].filter(Boolean).join(' · ')}</option>
            ))}
          </select>
        </AcField>
        <AcField label="Type" htmlFor="student-resource-type">
          <select id="student-resource-type" className="ui-input" value={type} onChange={(event) => { setType(event.target.value); setPage(1); }}>
            <option value="">All types</option>
            <option value="document">Document</option>
            <option value="link">Link</option>
            <option value="video">Video</option>
            <option value="slides">Slides</option>
            <option value="other">Other</option>
          </select>
        </AcField>
        <div className="acadToolbar__actions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>Refresh</button>
        </div>
      </div>

      {downloadError ? <AcAlert>{downloadError}</AcAlert> : null}
      {loading && items.length === 0 ? <AcLoading label="Loading course resources..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconBook />} title="No resources found">
          Handouts, links, slides and other resources shared by your instructors will appear here.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadGridCards">
          {items.map((item) => (
            <article className="acadItem" key={item.id}>
              <div className="acadItem__head">
                <h3>{item.title || 'Resource'}</h3>
                <AcBadge tone="neutral">{humanize(item.type) || 'Resource'}</AcBadge>
              </div>
              <p className="acadItem__sub">
                {item.courseTitle || 'Course'}{item.fileName ? ` · ${item.fileName}` : ''}
                {item.fileSize ? ` (${formatFileSize(item.fileSize)})` : ''}
              </p>
              {item.description ? <p className="acadItem__sub" style={{ whiteSpace: 'pre-wrap' }}>{item.description}</p> : null}
              <div className="acadFormActions">
                {item.isDownloadable && item.hasFile ? (
                  <button
                    type="button"
                    className="ui-btn ui-btn--primary ui-btn--sm"
                    onClick={() => download(item)}
                    disabled={downloadingId === item.id}
                  >
                    {downloadingId === item.id ? 'Downloading...' : 'Download resource'}
                  </button>
                ) : null}
                {item.externalUrl ? (
                  <a className="ui-btn ui-btn--secondary ui-btn--sm" href={item.externalUrl} target="_blank" rel="noreferrer noopener">
                    Open external link <IconArrowRight />
                  </a>
                ) : null}
                {!item.isDownloadable && item.hasFile ? (
                  <AcBadge tone="gold">Available in course player</AcBadge>
                ) : null}
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />
    </div>
  );
};

/* --------------------------------------------------------------------------
 * Portal
 * ------------------------------------------------------------------------ */

const StudentAcademics = ({ token }) => {
  const [tab, setTab] = useState('overview');
  const workspaceCourses = useAcademicLoad(
    async () => {
      if (!token) return [];
      const workspace = await academicApi.getStudentWorkspace(token);
      const rows = [];
      (Array.isArray(workspace.terms) ? workspace.terms : []).forEach((term) => {
        (Array.isArray(term.courses) ? term.courses : []).forEach((row) => {
          if (row?.course?.id) {
            rows.push({
              id: row.course.id,
              title: row.course.title,
              courseCode: row.course.courseCode,
            });
          }
        });
      });
      return rows;
    },
    [token],
    { initial: [] },
  );

  const tabs = [
    { key: 'overview', label: 'Overview' },
    { key: 'timetable', label: 'Timetable' },
    { key: 'calendar', label: 'Calendar' },
    { key: 'assignments', label: 'Assignments' },
    { key: 'assessments', label: 'Assessments' },
    { key: 'attendance', label: 'Attendance' },
    { key: 'performance', label: 'Performance & GPA' },
    { key: 'resources', label: 'Resources' },
  ];

  const courses = Array.isArray(workspaceCourses.data) ? workspaceCourses.data : [];

  return (
    <div className="acadSection">
      <SubTabs tabs={tabs} active={tab} onSelect={setTab} label="Student academic sections" />
      {tab === 'overview' ? <OverviewPanel token={token} /> : null}
      {tab === 'timetable' ? <TimetablePanel token={token} /> : null}
      {tab === 'calendar' ? <CalendarPanel token={token} /> : null}
      {tab === 'assignments' ? <AssignmentsPanel token={token} courses={courses} /> : null}
      {tab === 'assessments' ? <AssessmentsPanel token={token} courses={courses} /> : null}
      {tab === 'attendance' ? <AttendancePanel token={token} /> : null}
      {tab === 'performance' ? <PerformancePanel token={token} /> : null}
      {tab === 'resources' ? <ResourcesPanel token={token} courses={courses} /> : null}
    </div>
  );
};

export default StudentAcademics;
