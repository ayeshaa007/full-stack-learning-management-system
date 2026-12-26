import React, { useEffect, useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { SectionCard } from '../../ui/DashboardBits';
import { IconCalendar, IconPlus } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcModal,
} from '../academicUi';
import { DAY_LABELS, humanize, trimOrNull } from '../academicHelpers';
import { useAcademicLoad } from '../useAcademicLoad';

const MODE_OPTIONS = [
  { value: 'on_campus', label: 'On campus' },
  { value: 'online', label: 'Online' },
  { value: 'hybrid', label: 'Hybrid' },
];

const emptyScheduleForm = () => ({
  dayOfWeek: '1',
  startsAt: '09:00',
  endsAt: '10:00',
  room: '',
  building: '',
  mode: 'on_campus',
  notes: '',
});

const scheduleFormFrom = (schedule) => ({
  dayOfWeek: String(schedule?.dayOfWeek ?? 1),
  startsAt: schedule?.startsAt ? String(schedule.startsAt).slice(0, 5) : '',
  endsAt: schedule?.endsAt ? String(schedule.endsAt).slice(0, 5) : '',
  room: schedule?.room || '',
  building: schedule?.building || '',
  mode: schedule?.mode || 'on_campus',
  notes: schedule?.notes || '',
});

const ScheduleEditorModal = ({ token, mode, schedule, courseId, courseLabel, onClose, onSaved }) => {
  const editing = mode === 'edit';
  const [form, setForm] = useState(() => (editing ? scheduleFormFrom(schedule) : emptyScheduleForm()));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    const day = Number(form.dayOfWeek);
    if (!Number.isInteger(day) || day < 1 || day > 7) {
      setError('Choose a valid day of the week.');
      return;
    }
    if (!form.startsAt || !form.endsAt) {
      setError('Start time and end time are required.');
      return;
    }
    if (form.endsAt <= form.startsAt) {
      setError('The end time must be after the start time.');
      return;
    }
    setSaving(true);
    try {
      const payload = {
        day_of_week: day,
        starts_at: form.startsAt,
        ends_at: form.endsAt,
        room: trimOrNull(form.room),
        building: trimOrNull(form.building),
        mode: form.mode || 'on_campus',
        notes: trimOrNull(form.notes),
      };
      if (editing) {
        await academicApi.updateSchedule(token, schedule.id, payload);
      } else {
        await academicApi.createSchedule(token, courseId, payload);
      }
      onSaved(editing ? 'Class schedule updated successfully.' : 'Class schedule created successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save the class schedule.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={editing ? 'Edit class schedule' : 'New class schedule'} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}
        <p className="acadItem__sub" style={{ marginTop: 0 }}>
          Course: <strong>{courseLabel || 'Selected course'}</strong>
        </p>

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Day of week" htmlFor="schedule-editor-day" required>
            <select id="schedule-editor-day" className="ui-input" value={form.dayOfWeek} onChange={(event) => update('dayOfWeek', event.target.value)} required>
              {[1, 2, 3, 4, 5, 6, 7].map((value) => (
                <option key={value} value={value}>{DAY_LABELS[value]}</option>
              ))}
            </select>
          </AcField>
          <AcField label="Starts at" htmlFor="schedule-editor-start" required>
            <input
              id="schedule-editor-start"
              className="ui-input"
              type="time"
              value={form.startsAt}
              onChange={(event) => update('startsAt', event.target.value)}
              required
            />
          </AcField>
          <AcField label="Ends at" htmlFor="schedule-editor-end" required hint="Must be after the start time.">
            <input
              id="schedule-editor-end"
              className="ui-input"
              type="time"
              value={form.endsAt}
              onChange={(event) => update('endsAt', event.target.value)}
              required
            />
          </AcField>
        </div>

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Room" htmlFor="schedule-editor-room">
            <input
              id="schedule-editor-room"
              className="ui-input"
              type="text"
              maxLength={80}
              value={form.room}
              onChange={(event) => update('room', event.target.value)}
              placeholder="e.g. Room 204"
            />
          </AcField>
          <AcField label="Building" htmlFor="schedule-editor-building">
            <input
              id="schedule-editor-building"
              className="ui-input"
              type="text"
              maxLength={80}
              value={form.building}
              onChange={(event) => update('building', event.target.value)}
              placeholder="e.g. Science Hall"
            />
          </AcField>
          <AcField label="Mode" htmlFor="schedule-editor-mode">
            <select id="schedule-editor-mode" className="ui-input" value={form.mode} onChange={(event) => update('mode', event.target.value)}>
              {MODE_OPTIONS.map((option) => (
                <option key={option.value} value={option.value}>{option.label}</option>
              ))}
            </select>
          </AcField>
        </div>

        <AcField label="Notes" htmlFor="schedule-editor-notes" hint="Optional guidance shown to students on their timetable.">
          <input
            id="schedule-editor-notes"
            className="ui-input"
            type="text"
            maxLength={255}
            value={form.notes}
            onChange={(event) => update('notes', event.target.value)}
          />
        </AcField>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : editing ? 'Save changes' : 'Create schedule'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const InstructorSchedules = ({ token, courseOptions = [] }) => {
  const [course, setCourse] = useState(() => courseOptions[0]?.id || '');
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [editor, setEditor] = useState(null);

  useEffect(() => {
    if (!course && courseOptions.length > 0) setCourse(courseOptions[0].id);
  }, [course, courseOptions]);

  const { data, loading, error, reload } = useAcademicLoad(
    () => {
      if (!course) return Promise.resolve({ items: [] });
      return academicApi.listCourseSchedules(token, course);
    },
    [token, course],
    { initial: { items: [] } },
  );

  const selectedCourse = courseOptions.find((item) => item.id === course);
  const courseLabel = selectedCourse ? [selectedCourse.courseCode, selectedCourse.title].filter(Boolean).join(' · ') : '';

  const handleDelete = async (schedule) => {
    if (busyId) return;
    if (!window.confirm(`Delete ${DAY_LABELS[Number(schedule.dayOfWeek)] || 'this'} ${schedule.startsAt}–${schedule.endsAt} class meeting?`)) return;
    setBusyId(schedule.id);
    setSuccess('');
    setActionError('');
    try {
      await academicApi.deleteSchedule(token, schedule.id);
      setSuccess('Class schedule deleted successfully.');
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete the class schedule.'));
    } finally {
      setBusyId(null);
    }
  };

  const items = (Array.isArray(data?.items) ? data.items : [])
    .slice()
    .sort((a, b) => (Number(a.dayOfWeek) - Number(b.dayOfWeek)) || String(a.startsAt).localeCompare(String(b.startsAt)));

  const weeklyMinutes = items.reduce((total, item) => {
    const [startH, startM] = String(item.startsAt || '0:0').split(':').map(Number);
    const [endH, endM] = String(item.endsAt || '0:0').split(':').map(Number);
    const minutes = (endH * 60 + endM) - (startH * 60 + startM);
    return total + (Number.isFinite(minutes) && minutes > 0 ? minutes : 0);
  }, 0);

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Course schedule" htmlFor="schedules-course">
          <select
            id="schedules-course"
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
          <button
            type="button"
            className="ui-btn ui-btn--primary ui-btn--sm"
            onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'create' }); }}
            disabled={!course}
          >
            <IconPlus /> New class time
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading || !course}>
            Refresh
          </button>
        </div>
      </div>

      {!course ? (
        <AcEmpty icon={<IconCalendar />} title="Select a course">
          Choose one of your courses to manage its weekly class timetable.
        </AcEmpty>
      ) : (
        <>
          {loading && items.length === 0 ? <AcLoading label="Loading class schedules..." /> : null}
          {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

          {!loading && !error && items.length === 0 ? (
            <AcEmpty icon={<IconCalendar />} title="No class times scheduled">
              Add weekly class meetings so enrolled students see them in their timetable and calendar.
            </AcEmpty>
          ) : null}

          {items.length > 0 ? (
            <SectionCard
              title={selectedCourse?.title || 'Weekly class schedule'}
              subtitle={`${items.length} weekly meeting${items.length === 1 ? '' : 's'} · ${(weeklyMinutes / 60).toFixed(1)} contact hour${weeklyMinutes === 60 ? '' : 's'} per week`}
            >
              <div className="acadStack">
                {items.map((schedule) => (
                  <article className="acadItem" key={schedule.id}>
                    <div className="acadItem__head">
                      <div>
                        <h4>{DAY_LABELS[Number(schedule.dayOfWeek)] || `Day ${schedule.dayOfWeek}`} · {schedule.startsAt} – {schedule.endsAt}</h4>
                        <p className="acadItem__sub">
                          {[schedule.building, schedule.room].filter(Boolean).join(' · ') || 'Location to be confirmed'}
                        </p>
                      </div>
                      <div className="acadFormActions">
                        <AcBadge tone={schedule.mode === 'online' ? 'clay' : schedule.mode === 'hybrid' ? 'gold' : 'forest'}>
                          {humanize(schedule.mode) || 'On campus'}
                        </AcBadge>
                        {schedule.semester?.name ? <AcBadge tone="neutral">{schedule.semester.name}</AcBadge> : null}
                      </div>
                    </div>
                    {schedule.notes ? <p className="acadItem__sub">{schedule.notes}</p> : null}
                    <div className="acadFormActions">
                      <button
                        type="button"
                        className="ui-btn ui-btn--secondary ui-btn--sm"
                        onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'edit', schedule }); }}
                      >
                        Edit schedule
                      </button>
                      <button
                        type="button"
                        className="ui-btn ui-btn--ghost ui-btn--sm"
                        onClick={() => handleDelete(schedule)}
                        disabled={busyId === schedule.id}
                      >
                        {busyId === schedule.id ? 'Deleting...' : 'Delete'}
                      </button>
                    </div>
                  </article>
                ))}
              </div>
            </SectionCard>
          ) : null}
        </>
      )}

      {editor ? (
        <ScheduleEditorModal
          key={`${editor.mode}-${editor.schedule?.id || 'new'}`}
          token={token}
          mode={editor.mode}
          schedule={editor.schedule}
          courseId={course}
          courseLabel={courseLabel}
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

export default InstructorSchedules;
