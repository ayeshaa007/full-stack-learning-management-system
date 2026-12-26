import React, { useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { adminApi } from '../../../services/adminApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { IconCalendar, IconPlus, IconSearch } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcModal,
  AcPager,
} from '../../Academics/academicUi';
import {
  CALENDAR_AUDIENCES,
  CALENDAR_EVENT_TYPES,
  calendarEventFormFromItem,
  calendarEventPayloadFromForm,
  calendarEventTone,
  emptyCalendarEventForm,
  formatDateTimeShort,
  humanize,
} from '../../Academics/academicHelpers';
import { useAcademicLoad } from '../../Academics/useAcademicLoad';

const PUBLISHED_OPTIONS = [
  { value: '', label: 'All visibility' },
  { value: 'true', label: 'Published' },
  { value: 'false', label: 'Drafts' },
];

const CalendarEventEditorModal = ({ token, event, refs, onClose, onSaved }) => {
  const editing = Boolean(event);
  const [form, setForm] = useState(() => (
    editing ? calendarEventFormFromItem(event) : emptyCalendarEventForm()
  ));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const courses = Array.isArray(refs?.courses) ? refs.courses : [];
  const semesters = Array.isArray(refs?.semesters) ? refs.semesters : [];
  const sessions = Array.isArray(refs?.sessions) ? refs.sessions : [];

  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  const handleSubmit = async (submitEvent) => {
    submitEvent.preventDefault();
    if (saving) return;
    setError('');

    if (!String(form.title || '').trim()) {
      setError('Event title is required.');
      return;
    }
    if (!form.startsAt) {
      setError('Start date and time are required.');
      return;
    }
    if (form.endsAt && form.endsAt < form.startsAt) {
      setError('End date and time must be on or after the start.');
      return;
    }

    setSaving(true);
    try {
      const payload = calendarEventPayloadFromForm(form);
      if (editing) {
        await academicApi.updateCalendarEvent(token, event.id, payload);
      } else {
        await academicApi.createCalendarEvent(token, payload);
      }
      onSaved(editing ? 'Calendar event updated successfully.' : 'Calendar event created successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save the calendar event.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={editing ? 'Edit calendar event' : 'New calendar event'} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}

        <AcField label="Title" htmlFor="calendar-event-title" required>
          <input
            id="calendar-event-title"
            className="ui-input"
            type="text"
            maxLength={255}
            value={form.title}
            onChange={(changeEvent) => update('title', changeEvent.target.value)}
            placeholder="e.g. Mid-semester examination week"
            required
          />
        </AcField>

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Event type" htmlFor="calendar-event-type">
            <select
              id="calendar-event-type"
              className="ui-input"
              value={form.type}
              onChange={(changeEvent) => update('type', changeEvent.target.value)}
            >
              {CALENDAR_EVENT_TYPES.map((type) => (
                <option key={type} value={type}>{humanize(type)}</option>
              ))}
            </select>
          </AcField>
          <AcField label="Audience" htmlFor="calendar-event-audience">
            <select
              id="calendar-event-audience"
              className="ui-input"
              value={form.audience}
              onChange={(changeEvent) => update('audience', changeEvent.target.value)}
            >
              {CALENDAR_AUDIENCES.map((audience) => (
                <option key={audience.value} value={audience.value}>{audience.label}</option>
              ))}
            </select>
          </AcField>
          <AcField label="Location" htmlFor="calendar-event-location">
            <input
              id="calendar-event-location"
              className="ui-input"
              type="text"
              maxLength={255}
              value={form.location}
              onChange={(changeEvent) => update('location', changeEvent.target.value)}
              placeholder="Optional venue or link"
            />
          </AcField>
        </div>

        <div className="acadFormGrid">
          <AcField label="Starts at" htmlFor="calendar-event-starts" required>
            <input
              id="calendar-event-starts"
              className="ui-input"
              type="datetime-local"
              value={form.startsAt}
              onChange={(changeEvent) => update('startsAt', changeEvent.target.value)}
              required
            />
          </AcField>
          <AcField label="Ends at" htmlFor="calendar-event-ends" hint="Optional; must be on or after the start.">
            <input
              id="calendar-event-ends"
              className="ui-input"
              type="datetime-local"
              value={form.endsAt}
              onChange={(changeEvent) => update('endsAt', changeEvent.target.value)}
            />
          </AcField>
        </div>

        <label className="acadCheckbox">
          <input
            type="checkbox"
            checked={Boolean(form.allDay)}
            onChange={(changeEvent) => update('allDay', changeEvent.target.checked)}
          />
          All-day event
        </label>

        <AcField label="Description" htmlFor="calendar-event-description">
          <textarea
            id="calendar-event-description"
            className="ui-input"
            rows={3}
            maxLength={10000}
            value={form.description}
            onChange={(changeEvent) => update('description', changeEvent.target.value)}
            placeholder="Optional details shown on the academic calendar..."
          />
        </AcField>

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Course" htmlFor="calendar-event-course" hint="Optional course link.">
            <select
              id="calendar-event-course"
              className="ui-input"
              value={form.courseId}
              onChange={(changeEvent) => update('courseId', changeEvent.target.value)}
            >
              <option value="">No course</option>
              {courses.map((course) => (
                <option key={course.id} value={course.id}>
                  {[course.courseCode, course.title].filter(Boolean).join(' Â· ')}
                </option>
              ))}
            </select>
          </AcField>
          <AcField label="Semester" htmlFor="calendar-event-semester" hint="Optional semester link.">
            <select
              id="calendar-event-semester"
              className="ui-input"
              value={form.semesterId}
              onChange={(changeEvent) => update('semesterId', changeEvent.target.value)}
            >
              <option value="">No semester</option>
              {semesters.map((semester) => (
                <option key={semester.id} value={semester.id}>
                  {[semester.academicSession?.name, semester.name].filter(Boolean).join(' Â· ')}
                </option>
              ))}
            </select>
          </AcField>
          <AcField label="Academic session" htmlFor="calendar-event-session" hint="Optional session link.">
            <select
              id="calendar-event-session"
              className="ui-input"
              value={form.academicSessionId}
              onChange={(changeEvent) => update('academicSessionId', changeEvent.target.value)}
            >
              <option value="">No session</option>
              {sessions.map((session) => (
                <option key={session.id} value={session.id}>{session.name}</option>
              ))}
            </select>
          </AcField>
        </div>

        <label className="acadCheckbox">
          <input
            type="checkbox"
            checked={Boolean(form.isPublished)}
            onChange={(changeEvent) => update('isPublished', changeEvent.target.checked)}
          />
          Publish this event to the academic calendar
        </label>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : editing ? 'Save changes' : 'Create event'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const AdminCalendarEvents = ({ token }) => {
  const [typeFilter, setTypeFilter] = useState('');
  const [audienceFilter, setAudienceFilter] = useState('');
  const [publishedFilter, setPublishedFilter] = useState('');
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [editor, setEditor] = useState(null);

  const refsState = useAcademicLoad(
    async () => {
      const [courses, semesters, sessions] = await Promise.all([
        adminApi.listCourses(token, { per_page: 50 }),
        academicApi.listAcademicUnits(token, 'semesters'),
        academicApi.listAcademicUnits(token, 'sessions'),
      ]);
      return {
        courses: Array.isArray(courses?.items) ? courses.items : [],
        semesters: Array.isArray(semesters?.items) ? semesters.items : [],
        sessions: Array.isArray(sessions?.items) ? sessions.items : [],
      };
    },
    [token],
    { initial: { courses: [], semesters: [], sessions: [] } },
  );

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listCalendarEvents(token, {
      type: typeFilter || 'all',
      audience: audienceFilter,
      is_published: publishedFilter,
      search,
      page,
      per_page: 10,
    }),
    [token, typeFilter, audienceFilter, publishedFilter, search, page],
    { initial: { items: [], pagination: null } },
  );

  const applySearch = (submitEvent) => {
    submitEvent.preventDefault();
    setPage(1);
    setSearch(searchInput.trim());
  };

  const handleDelete = async (event) => {
    if (busyId) return;
    if (!window.confirm(`Delete calendar event "${event.title}"? This cannot be undone.`)) return;
    setBusyId(event.id);
    setSuccess('');
    setActionError('');
    try {
      await academicApi.deleteCalendarEvent(token, event.id);
      setSuccess('Calendar event deleted successfully.');
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete the calendar event.'));
    } finally {
      setBusyId(null);
    }
  };

  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Search events" htmlFor="calendar-admin-search" className="acadField--wide">
          <form onSubmit={applySearch} style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <input
              id="calendar-admin-search"
              className="ui-input"
              style={{ flex: 1, minWidth: 180 }}
              type="search"
              maxLength={100}
              value={searchInput}
              onChange={(changeEvent) => setSearchInput(changeEvent.target.value)}
              placeholder="Title, description or location..."
            />
            <button type="submit" className="ui-btn ui-btn--secondary ui-btn--sm">
              <IconSearch /> Search
            </button>
            {search ? (
              <button
                type="button"
                className="ui-btn ui-btn--ghost ui-btn--sm"
                onClick={() => { setSearchInput(''); setSearch(''); setPage(1); }}
              >
                Clear
              </button>
            ) : null}
          </form>
        </AcField>

        <AcField label="Type" htmlFor="calendar-admin-type">
          <select
            id="calendar-admin-type"
            className="ui-input"
            value={typeFilter}
            onChange={(changeEvent) => { setTypeFilter(changeEvent.target.value); setPage(1); }}
          >
            <option value="">All types</option>
            {CALENDAR_EVENT_TYPES.map((type) => (
              <option key={type} value={type}>{humanize(type)}</option>
            ))}
          </select>
        </AcField>

        <AcField label="Audience" htmlFor="calendar-admin-audience">
          <select
            id="calendar-admin-audience"
            className="ui-input"
            value={audienceFilter}
            onChange={(changeEvent) => { setAudienceFilter(changeEvent.target.value); setPage(1); }}
          >
            <option value="">All audiences</option>
            {CALENDAR_AUDIENCES.map((audience) => (
              <option key={audience.value} value={audience.value}>{audience.label}</option>
            ))}
          </select>
        </AcField>

        <AcField label="Visibility" htmlFor="calendar-admin-published">
          <select
            id="calendar-admin-published"
            className="ui-input"
            value={publishedFilter}
            onChange={(changeEvent) => { setPublishedFilter(changeEvent.target.value); setPage(1); }}
          >
            {PUBLISHED_OPTIONS.map((option) => (
              <option key={option.value} value={option.value}>{option.label}</option>
            ))}
          </select>
        </AcField>

        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--primary ui-btn--sm"
            onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'create' }); }}
          >
            <IconPlus /> New event
          </button>
          <button
            type="button"
            className="ui-btn ui-btn--secondary ui-btn--sm"
            onClick={() => { refsState.reload(); reload(); }}
            disabled={loading || refsState.loading}
          >
            {loading || refsState.loading ? 'Refreshing...' : 'Refresh'}
          </button>
        </div>
      </div>

      <p className="acadItem__sub" style={{ margin: 0 }}>
        Publish institution-wide events, holidays, exam windows, deadlines and registration dates. Events can be
        linked to a course, semester or academic session and published to students and instructors.
      </p>

      {refsState.error ? <AcAlert onRetry={refsState.reload}>{refsState.error}</AcAlert> : null}

      {loading && items.length === 0 ? <AcLoading label="Loading calendar events..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconCalendar />} title="No calendar events found">
          Create an event to share academic dates with students and instructors, or adjust the filters above.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((event) => (
            <article className="acadItem" key={event.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{event.title || 'Calendar event'}</h3>
                  <p className="acadItem__sub">
                    {formatDateTimeShort(event.startsAt) || 'â€”'}
                    {event.endsAt ? ` â€“ ${formatDateTimeShort(event.endsAt)}` : ''}
                    {event.allDay ? ' Â· All day' : ''}
                    {event.location ? ` Â· ${event.location}` : ''}
                  </p>
                </div>
                <div className="acadFormActions">
                  <AcBadge tone={calendarEventTone(event.type)}>{humanize(event.type) || 'Event'}</AcBadge>
                  <AcBadge tone="neutral">{humanize(event.audience) || 'Everyone'}</AcBadge>
                  {event.isPublished ? <AcBadge tone="forest">Published</AcBadge> : <AcBadge tone="gold">Draft</AcBadge>}
                </div>
              </div>

              {event.description ? (
                <p className="acadItem__sub" style={{ whiteSpace: 'pre-wrap' }}>{event.description}</p>
              ) : null}

              <ul className="acadMeta">
                {event.course ? (
                  <li>Course <strong>{[event.course.courseCode, event.course.title].filter(Boolean).join(' Â· ')}</strong></li>
                ) : null}
                {event.semester ? <li>Semester <strong>{event.semester.name}</strong></li> : null}
                {event.academicSession ? <li>Session <strong>{event.academicSession.name}</strong></li> : null}
                {event.institution ? <li>Institution <strong>{event.institution.name}</strong></li> : null}
                {event.createdBy ? <li>Created by <strong>{event.createdBy.name}</strong></li> : null}
              </ul>

              <div className="acadFormActions">
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'edit', item: event }); }}
                >
                  Edit
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--ghost ui-btn--sm"
                  onClick={() => handleDelete(event)}
                  disabled={busyId === event.id}
                >
                  {busyId === event.id ? 'Deleting...' : 'Delete'}
                </button>
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {editor ? (
        <CalendarEventEditorModal
          key={`${editor.mode}-${editor.item?.id || 'new'}`}
          token={token}
          event={editor.item}
          refs={refsState.data}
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

export default AdminCalendarEvents;
