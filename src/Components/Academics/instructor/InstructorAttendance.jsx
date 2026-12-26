import React, { useEffect, useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { SectionCard, StatCard } from '../../ui/DashboardBits';
import { IconArrowRight, IconCalendar, IconCheck, IconClock, IconPlus } from '../../ui/Icons';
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
  ATTENDANCE_STATUSES,
  formatDate,
  formatPercent,
  humanize,
  trimOrNull,
} from '../academicHelpers';
import { useAcademicLoad } from '../useAcademicLoad';

const emptySessionForm = () => ({
  topic: '',
  sessionDate: '',
  startsAt: '',
  endsAt: '',
  status: 'open',
});

const sessionFormFrom = (session) => ({
  topic: session?.topic || '',
  sessionDate: session?.sessionDate ? String(session.sessionDate).slice(0, 10) : '',
  startsAt: session?.startsAt ? String(session.startsAt).slice(0, 5) : '',
  endsAt: session?.endsAt ? String(session.endsAt).slice(0, 5) : '',
  status: session?.status || 'open',
});

const AttendanceSessionModal = ({ token, mode, session, courseOptions, onClose, onSaved }) => {
  const editing = mode === 'edit';
  const [courseId, setCourseId] = useState(courseOptions[0]?.id || '');
  const [form, setForm] = useState(() => (editing ? sessionFormFrom(session) : emptySessionForm()));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    if (!editing && !courseId) {
      setError('Select a course for this attendance session.');
      return;
    }
    if (!form.sessionDate) {
      setError('Session date is required.');
      return;
    }
    if (form.startsAt && form.endsAt && form.endsAt <= form.startsAt) {
      setError('The end time must be after the start time.');
      return;
    }
    setSaving(true);
    try {
      const payload = {
        topic: trimOrNull(form.topic),
        session_date: form.sessionDate,
        starts_at: form.startsAt || null,
        ends_at: form.endsAt || null,
        status: form.status || 'open',
      };
      if (editing) {
        await academicApi.updateAttendanceSession(token, session.id, payload);
      } else {
        await academicApi.createAttendanceSession(token, courseId, payload);
      }
      onSaved(editing ? 'Attendance session updated successfully.' : 'Attendance session created successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save the attendance session.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={editing ? 'Edit attendance session' : 'New attendance session'} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}

        {editing ? (
          <p className="acadItem__sub">
            Course: <strong>{[session?.courseCode, session?.courseTitle].filter(Boolean).join(' · ') || 'Course'}</strong>
          </p>
        ) : (
          <AcField label="Course" htmlFor="attendance-editor-course" required>
            <select
              id="attendance-editor-course"
              className="ui-input"
              value={courseId}
              onChange={(event) => setCourseId(event.target.value)}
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

        <AcField label="Session date" htmlFor="attendance-editor-date" required>
          <input
            id="attendance-editor-date"
            className="ui-input"
            type="date"
            value={form.sessionDate}
            onChange={(event) => update('sessionDate', event.target.value)}
            required
          />
        </AcField>

        <AcField label="Topic" htmlFor="attendance-editor-topic" hint="Optional class topic or session label.">
          <input
            id="attendance-editor-topic"
            className="ui-input"
            type="text"
            maxLength={255}
            value={form.topic}
            onChange={(event) => update('topic', event.target.value)}
            placeholder="e.g. Week 3 lecture"
          />
        </AcField>

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Starts at" htmlFor="attendance-editor-starts">
            <input
              id="attendance-editor-starts"
              className="ui-input"
              type="time"
              value={form.startsAt}
              onChange={(event) => update('startsAt', event.target.value)}
            />
          </AcField>
          <AcField label="Ends at" htmlFor="attendance-editor-ends" hint="Must be after the start time.">
            <input
              id="attendance-editor-ends"
              className="ui-input"
              type="time"
              value={form.endsAt}
              onChange={(event) => update('endsAt', event.target.value)}
            />
          </AcField>
          <AcField label="Status" htmlFor="attendance-editor-status">
            <select id="attendance-editor-status" className="ui-input" value={form.status} onChange={(event) => update('status', event.target.value)}>
              <option value="open">Open</option>
              <option value="completed">Completed</option>
            </select>
          </AcField>
        </div>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : editing ? 'Save changes' : 'Create session'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const SessionDetail = ({ token, sessionId, onBack }) => {
  const [success, setSuccess] = useState('');
  const [markError, setMarkError] = useState('');
  const [saving, setSaving] = useState(false);
  const [marks, setMarks] = useState({});

  const { data, loading, error, reload } = useAcademicLoad(
    async () => {
      const session = await academicApi.getAttendanceSession(token, sessionId);
      const roster = await academicApi.getCourseAttendance(token, session.courseId);
      const initial = {};
      const existing = new Map(
        (Array.isArray(session.records) ? session.records : []).map((record) => [record.enrollmentId, record]),
      );
      (Array.isArray(roster.students) ? roster.students : []).forEach((row) => {
        const record = existing.get(row.enrollmentId);
        initial[row.enrollmentId] = {
          status: record?.status || 'present',
          remarks: record?.remarks || '',
        };
      });
      return { session, roster, initial };
    },
    [token, sessionId],
    { initial: null },
  );

  useEffect(() => {
    if (data?.initial) setMarks(data.initial);
  }, [data]);

  if (loading && !data) return <AcLoading label="Loading attendance session..." />;
  if (error && !data) {
    return (
      <div className="acadStack">
        <div className="acadFormActions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>Back to sessions</button>
        </div>
        <AcAlert onRetry={reload}>{error}</AcAlert>
      </div>
    );
  }
  if (!data) return null;

  const session = data.session || {};
  const roster = data.roster || {};
  const students = Array.isArray(roster.students) ? roster.students : [];
  const summary = session.summary || {};

  const updateMark = (enrollmentId, key, value) => {
    setMarks((current) => ({
      ...current,
      [enrollmentId]: { ...(current[enrollmentId] || { status: 'present', remarks: '' }), [key]: value },
    }));
  };

  const handleMark = async (event) => {
    event.preventDefault();
    if (saving) return;
    setMarkError('');
    setSuccess('');
    if (students.length === 0) {
      setMarkError('There are no approved students enrolled in this course to mark.');
      return;
    }
    const records = students.map((row) => ({
      enrollmentId: row.enrollmentId,
      status: marks[row.enrollmentId]?.status || 'present',
      remarks: trimOrNull(marks[row.enrollmentId]?.remarks),
    }));
    setSaving(true);
    try {
      await academicApi.markAttendance(token, session.id, records);
      setSuccess('Attendance marked successfully.');
      reload();
    } catch (err) {
      setMarkError(getApiErrorMessage(err, 'Unable to mark attendance.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>
          Back to sessions
        </button>
      </div>

      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      <SectionCard
        title={session.topic || 'Class attendance session'}
        subtitle={[session.courseCode, session.courseTitle].filter(Boolean).join(' · ') || 'Course'}
        action={(
          <div className="acadFormActions">
            <AcBadge tone={session.status === 'completed' ? 'forest' : 'gold'}>{humanize(session.status)}</AcBadge>
            <AcBadge tone="neutral">{formatDate(session.sessionDate)}</AcBadge>
          </div>
        )}
      >
        <div className="acadBreakdown">
          <div className="acadBreakdown__cell">
            <span>Date</span>
            <strong>{formatDate(session.sessionDate) || '—'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Time</span>
            <strong>
              {session.startsAt ? `${session.startsAt}${session.endsAt ? ` – ${session.endsAt}` : ''}` : '—'}
            </strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Attendance</span>
            <strong>{formatPercent(summary.percentage)}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Recorded</span>
            <strong>{Number(summary.totalSessions) || 0} student{Number(summary.totalSessions) === 1 ? '' : 's'}</strong>
          </div>
        </div>
        <div className="acadFormActions" style={{ marginTop: 10 }}>
          <AcBadge tone="forest">Present {Number(summary.present) || 0}</AcBadge>
          <AcBadge tone="gold">Late {Number(summary.late) || 0}</AcBadge>
          <AcBadge tone="danger">Absent {Number(summary.absent) || 0}</AcBadge>
          <AcBadge tone="neutral">Excused {Number(summary.excused) || 0}</AcBadge>
        </div>
      </SectionCard>

      <SectionCard
        title="Mark attendance"
        subtitle="Choose a status for each approved student. Saving marks the session as completed."
      >
        {markError ? <AcAlert>{markError}</AcAlert> : null}
        {students.length === 0 ? (
          <AcEmpty icon={<IconCheck />} title="No enrolled students">
            Approved enrollments for this course will appear here for attendance marking.
          </AcEmpty>
        ) : (
          <form className="acadForm" onSubmit={handleMark}>
            <div className="acadTableWrap">
              <table className="acadTable">
                <thead>
                  <tr>
                    <th>Student</th>
                    <th>Status</th>
                    <th>Remarks</th>
                  </tr>
                </thead>
                <tbody>
                  {students.map((row) => {
                    const mark = marks[row.enrollmentId] || { status: 'present', remarks: '' };
                    return (
                      <tr key={row.enrollmentId}>
                        <td>
                          <strong>{row.student?.name || 'Student'}</strong>
                          <div className="acadItem__sub">{row.student?.email || '—'}</div>
                        </td>
                        <td>
                          <select
                            className="ui-input"
                            aria-label={`Attendance status for ${row.student?.name || 'student'}`}
                            value={mark.status}
                            onChange={(event) => updateMark(row.enrollmentId, 'status', event.target.value)}
                          >
                            {ATTENDANCE_STATUSES.map((option) => (
                              <option key={option.value} value={option.value}>{option.label}</option>
                            ))}
                          </select>
                        </td>
                        <td>
                          <input
                            className="ui-input"
                            type="text"
                            maxLength={255}
                            aria-label={`Remarks for ${row.student?.name || 'student'}`}
                            placeholder="Optional note"
                            value={mark.remarks}
                            onChange={(event) => updateMark(row.enrollmentId, 'remarks', event.target.value)}
                          />
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
            <div className="acadFormActions">
              <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
                {saving ? 'Saving attendance...' : 'Save attendance'}
              </button>
              <button type="button" className="ui-btn ui-btn--secondary" onClick={() => setMarks(data.initial || {})} disabled={saving}>
                Reset to saved
              </button>
            </div>
          </form>
        )}
      </SectionCard>

      <SectionCard title="Course roster summary" subtitle="Cumulative attendance across all recorded sessions for this course.">
        {students.length === 0 ? (
          <p className="acadItem__sub">No approved students in this course yet.</p>
        ) : (
          <div className="acadTableWrap">
            <table className="acadTable">
              <thead>
                <tr>
                  <th>Student</th>
                  <th>Attendance</th>
                  <th>Present</th>
                  <th>Late</th>
                  <th>Absent</th>
                  <th>Excused</th>
                </tr>
              </thead>
              <tbody>
                {students.map((row) => {
                  const stats = row.stats || {};
                  return (
                    <tr key={row.enrollmentId}>
                      <td>
                        <strong>{row.student?.name || 'Student'}</strong>
                        <div className="acadItem__sub">{row.student?.email || '—'}</div>
                      </td>
                      <td>
                        <AcBadge tone={stats.warning ? 'danger' : 'forest'}>{formatPercent(stats.percentage)}</AcBadge>
                      </td>
                      <td>{Number(stats.present) || 0}</td>
                      <td>{Number(stats.late) || 0}</td>
                      <td>{Number(stats.absent) || 0}</td>
                      <td>{Number(stats.excused) || 0}</td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </SectionCard>
    </div>
  );
};

const InstructorAttendance = ({ token, courseOptions = [] }) => {
  const [course, setCourse] = useState('');
  const [page, setPage] = useState(1);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [selectedSessionId, setSelectedSessionId] = useState(null);
  const [editor, setEditor] = useState(null);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listAttendanceSessions(token, { course, page, per_page: 10 }),
    [token, course, page],
    { initial: { items: [], pagination: null } },
  );

  const handleDelete = async (session) => {
    if (busyId) return;
    if (!window.confirm(`Delete attendance session for ${formatDate(session.sessionDate)}? Recorded marks will be removed.`)) return;
    setBusyId(session.id);
    setSuccess('');
    setActionError('');
    try {
      await academicApi.deleteAttendanceSession(token, session.id);
      setSuccess('Attendance session deleted successfully.');
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete the attendance session.'));
    } finally {
      setBusyId(null);
    }
  };

  if (selectedSessionId) {
    return (
      <SessionDetail
        token={token}
        sessionId={selectedSessionId}
        onBack={() => { setSelectedSessionId(null); reload(); }}
      />
    );
  }

  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Course" htmlFor="attendance-sessions-course">
          <select id="attendance-sessions-course" className="ui-input" value={course} onChange={(event) => { setCourse(event.target.value); setPage(1); }}>
            <option value="">All courses</option>
            {courseOptions.map((item) => (
              <option key={item.id} value={item.id}>{[item.courseCode, item.title].filter(Boolean).join(' · ')}</option>
            ))}
          </select>
        </AcField>
        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--primary ui-btn--sm"
            onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'create' }); }}
            disabled={courseOptions.length === 0}
          >
            <IconPlus /> New session
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>
            Refresh
          </button>
        </div>
      </div>
      {courseOptions.length === 0 ? <p className="acadItem__sub">Create or publish a course before recording attendance.</p> : null}

      {loading && items.length === 0 ? <AcLoading label="Loading attendance sessions..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconCalendar />} title="No attendance sessions yet">
          Create a session for a class meeting, then mark each enrolled student present, late, absent or excused.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((session) => {
            const summary = session.summary || {};
            return (
              <article className="acadItem" key={session.id}>
                <div className="acadItem__head">
                  <div>
                    <h3>{session.topic || `Class session · ${formatDate(session.sessionDate)}`}</h3>
                    <p className="acadItem__sub">
                      {[session.courseCode, session.courseTitle].filter(Boolean).join(' · ') || 'Course'}
                    </p>
                  </div>
                  <div className="acadFormActions">
                    <AcBadge tone={session.status === 'completed' ? 'forest' : 'gold'}>{humanize(session.status)}</AcBadge>
                    <AcBadge tone="neutral">{formatDate(session.sessionDate)}</AcBadge>
                  </div>
                </div>
                <ul className="acadMeta">
                  <li>Time <strong>{session.startsAt ? `${session.startsAt}${session.endsAt ? ` – ${session.endsAt}` : ''}` : '—'}</strong></li>
                  <li>Records <strong>{session.recordsCount ?? 0}</strong></li>
                  <li>Attendance <strong>{formatPercent(summary.percentage)}</strong></li>
                  <li>Present <strong>{Number(summary.present) || 0}</strong></li>
                  <li>Late <strong>{Number(summary.late) || 0}</strong></li>
                  <li>Absent <strong>{Number(summary.absent) || 0}</strong></li>
                </ul>
                <div className="acadFormActions">
                  <button
                    type="button"
                    className="ui-btn ui-btn--primary ui-btn--sm"
                    onClick={() => { setSuccess(''); setActionError(''); setSelectedSessionId(session.id); }}
                  >
                    Mark attendance <IconArrowRight />
                  </button>
                  <button
                    type="button"
                    className="ui-btn ui-btn--secondary ui-btn--sm"
                    onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'edit', session }); }}
                  >
                    Edit session
                  </button>
                  <button
                    type="button"
                    className="ui-btn ui-btn--ghost ui-btn--sm"
                    onClick={() => handleDelete(session)}
                    disabled={busyId === session.id}
                  >
                    {busyId === session.id ? 'Deleting...' : 'Delete'}
                  </button>
                </div>
              </article>
            );
          })}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {editor ? (
        <AttendanceSessionModal
          key={`${editor.mode}-${editor.session?.id || 'new'}`}
          token={token}
          mode={editor.mode}
          session={editor.session}
          courseOptions={courseOptions}
          onClose={() => setEditor(null)}
          onSaved={(message) => {
            setEditor(null);
            setSuccess(message);
            reload();
          }}
        />
      ) : null}

      {items.length > 0 ? (
        <SectionCard title="Attendance overview" subtitle="Live summary across the listed sessions.">
          <div className="dashStats">
            <StatCard
              label="Sessions listed"
              value={items.length}
              hint={`${items.filter((item) => item.status === 'completed').length} completed`}
              icon={<IconCalendar />}
            />
            <StatCard
              label="Recorded marks"
              value={items.reduce((total, item) => total + (Number(item.recordsCount) || 0), 0)}
              hint="Across visible sessions"
              icon={<IconCheck />}
              tone="clay"
            />
            <StatCard
              label="Awaiting attendance"
              value={items.filter((item) => (Number(item.recordsCount) || 0) === 0).length}
              hint="Sessions with no marks yet"
              icon={<IconClock />}
              tone="gold"
            />
          </div>
        </SectionCard>
      ) : null}
    </div>
  );
};

export default InstructorAttendance;
