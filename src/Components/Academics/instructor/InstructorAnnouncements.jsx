import React, { useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { IconMessage, IconPlus } from '../../ui/Icons';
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
  formatDateTimeShort,
  fromDateTimeInput,
  toDateTimeInput,
} from '../academicHelpers';
import { useAcademicLoad } from '../useAcademicLoad';

const emptyAnnouncementForm = () => ({
  title: '',
  body: '',
  isPinned: false,
  publishedAt: '',
});

const announcementFormFrom = (announcement) => ({
  title: announcement?.title || '',
  body: announcement?.body || '',
  isPinned: Boolean(announcement?.isPinned),
  publishedAt: toDateTimeInput(announcement?.publishedAt),
});

const AnnouncementEditorModal = ({ token, mode, announcement, courseOptions, onClose, onSaved }) => {
  const editing = mode === 'edit';
  const [courseId, setCourseId] = useState(courseOptions[0]?.id || '');
  const [form, setForm] = useState(() => (editing ? announcementFormFrom(announcement) : emptyAnnouncementForm()));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    if (!form.title.trim()) {
      setError('Announcement title is required.');
      return;
    }
    if (!form.body.trim()) {
      setError('Announcement message is required.');
      return;
    }
    if (!editing && !courseId) {
      setError('Select a course for this announcement.');
      return;
    }
    setSaving(true);
    try {
      const payload = {
        title: form.title.trim(),
        body: form.body.trim(),
        is_pinned: Boolean(form.isPinned),
      };
      const published = fromDateTimeInput(form.publishedAt);
      if (published) {
        payload.published_at = published;
      } else if (editing && announcement?.publishedAt) {
        payload.published_at = null;
      }
      if (editing) {
        await academicApi.updateAnnouncement(token, announcement.id, payload);
      } else {
        await academicApi.createAnnouncement(token, courseId, payload);
      }
      onSaved(editing ? 'Announcement updated successfully.' : 'Announcement published successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save the announcement.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={editing ? 'Edit announcement' : 'New course announcement'} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}

        {editing ? (
          <p className="acadItem__sub" style={{ marginTop: 0 }}>
            Course: <strong>{announcement?.courseTitle || 'Course'}</strong>
          </p>
        ) : (
          <AcField label="Course" htmlFor="announcement-editor-course" required>
            <select
              id="announcement-editor-course"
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

        <AcField label="Title" htmlFor="announcement-editor-title" required>
          <input
            id="announcement-editor-title"
            className="ui-input"
            type="text"
            maxLength={255}
            value={form.title}
            onChange={(event) => update('title', event.target.value)}
            required
          />
        </AcField>

        <AcField label="Message" htmlFor="announcement-editor-body" required>
          <textarea
            id="announcement-editor-body"
            className="ui-input"
            rows={6}
            maxLength={20000}
            value={form.body}
            onChange={(event) => update('body', event.target.value)}
            placeholder="Share updates, reminders and important course information..."
            required
          />
        </AcField>

        <div className="acadFormGrid">
          <AcField
            label="Publish at"
            htmlFor="announcement-editor-published"
            hint="Leave blank to publish now. A future time keeps it hidden from students until then."
          >
            <input
              id="announcement-editor-published"
              className="ui-input"
              type="datetime-local"
              value={form.publishedAt}
              onChange={(event) => update('publishedAt', event.target.value)}
            />
          </AcField>
          <div className="acadFormActions" style={{ alignItems: 'center' }}>
            <label className="acadCheckbox">
              <input
                type="checkbox"
                checked={Boolean(form.isPinned)}
                onChange={(event) => update('isPinned', event.target.checked)}
              />
              Pin to top of announcements
            </label>
          </div>
        </div>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : editing ? 'Save changes' : 'Publish announcement'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const InstructorAnnouncements = ({ token, courseOptions = [] }) => {
  const [course, setCourse] = useState('');
  const [page, setPage] = useState(1);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [editor, setEditor] = useState(null);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listInstructorAnnouncements(token, { course, page, per_page: 10 }),
    [token, course, page],
    { initial: { items: [], pagination: null } },
  );

  const handleDelete = async (announcement) => {
    if (busyId) return;
    if (!window.confirm(`Delete announcement "${announcement.title}"?`)) return;
    setBusyId(announcement.id);
    setSuccess('');
    setActionError('');
    try {
      await academicApi.deleteAnnouncement(token, announcement.id);
      setSuccess('Announcement deleted successfully.');
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete the announcement.'));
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
        <AcField label="Course" htmlFor="instructor-announcements-course">
          <select id="instructor-announcements-course" className="ui-input" value={course} onChange={(event) => { setCourse(event.target.value); setPage(1); }}>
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
            <IconPlus /> New announcement
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>
            Refresh
          </button>
        </div>
      </div>
      {courseOptions.length === 0 ? <p className="acadItem__sub">Create or publish a course before posting announcements.</p> : null}

      {loading && items.length === 0 ? <AcLoading label="Loading announcements..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconMessage />} title="No announcements found">
          Post course updates and pinned reminders for enrolled students.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((announcement) => (
            <article className="acadItem" key={announcement.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{announcement.title || 'Announcement'}</h3>
                  <p className="acadItem__sub">
                    {announcement.courseTitle || 'Institution-wide'}
                    {' · '}
                    {announcement.publishedAt
                      ? `Published ${formatDateTimeShort(announcement.publishedAt)}`
                      : `Created ${formatDateTimeShort(announcement.createdAt) || '—'}`}
                  </p>
                </div>
                <div className="acadFormActions">
                  {announcement.isPinned ? <AcBadge tone="gold">Pinned</AcBadge> : null}
                  {announcement.publishedAt && new Date(announcement.publishedAt).getTime() > Date.now() ? (
                    <AcBadge tone="clay">Scheduled</AcBadge>
                  ) : (
                    <AcBadge tone="forest">Published</AcBadge>
                  )}
                </div>
              </div>
              <p style={{ whiteSpace: 'pre-wrap', margin: 0 }}>{announcement.body}</p>
              <div className="acadFormActions">
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'edit', announcement }); }}
                >
                  Edit
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--ghost ui-btn--sm"
                  onClick={() => handleDelete(announcement)}
                  disabled={busyId === announcement.id}
                >
                  {busyId === announcement.id ? 'Deleting...' : 'Delete'}
                </button>
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {editor ? (
        <AnnouncementEditorModal
          key={`${editor.mode}-${editor.announcement?.id || 'new'}`}
          token={token}
          mode={editor.mode}
          announcement={editor.announcement}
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

export default InstructorAnnouncements;
