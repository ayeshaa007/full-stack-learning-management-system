import React, { useEffect, useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { SectionCard } from '../../ui/DashboardBits';
import { IconBook, IconPlus } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcModal,
} from '../academicUi';
import {
  ACADEMIC_RESOURCES,
  formatDateTimeShort,
  formatFileSize,
  humanize,
} from '../academicHelpers';
import { useAcademicLoad } from '../useAcademicLoad';

const emptyResourceForm = () => ({
  title: '',
  description: '',
  type: 'document',
  isDownloadable: true,
  position: '',
  externalUrl: '',
});

const ResourceUploadModal = ({ token, courseId, courseLabel, onClose, onSaved }) => {
  const [form, setForm] = useState(emptyResourceForm);
  const [file, setFile] = useState(null);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    if (!form.title.trim()) {
      setError('Resource title is required.');
      return;
    }
    const external = form.externalUrl.trim();
    if (!file && !external) {
      setError('Upload a file or provide an external URL.');
      return;
    }
    if (file && external) {
      setError('Provide either an uploaded file or an external URL, not both.');
      return;
    }
    if (external) {
      try {
        const parsed = new URL(external);
        if (!['http:', 'https:'].includes(parsed.protocol)) {
          setError('External URL must start with http:// or https://.');
          return;
        }
      } catch {
        setError('Enter a valid external URL.');
        return;
      }
    }
    if (form.position !== '') {
      const position = Number(form.position);
      if (!Number.isInteger(position) || position < 0 || position > 10000) {
        setError('Position must be a whole number between 0 and 10000.');
        return;
      }
    }
    if (file && file.size > 10 * 1024 * 1024) {
      setError('The file must be 10 MB or smaller.');
      return;
    }

    setSaving(true);
    try {
      const payload = new FormData();
      payload.append('title', form.title.trim());
      if (form.description.trim()) payload.append('description', form.description.trim());
      payload.append('type', form.type || (file ? 'document' : 'link'));
      payload.append('is_downloadable', form.isDownloadable ? '1' : '0');
      if (form.position !== '') payload.append('position', String(Number(form.position)));
      if (external) {
        payload.append('external_url', external);
      } else if (file) {
        payload.append('file', file);
      }
      await academicApi.uploadCourseResource(token, courseId, payload);
      onSaved('Course resource added successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to add the resource.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title="Add course resource" onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}
        <p className="acadItem__sub" style={{ marginTop: 0 }}>
          Course: <strong>{courseLabel || 'Selected course'}</strong>
        </p>

        <AcField label="Title" htmlFor="resource-editor-title" required>
          <input
            id="resource-editor-title"
            className="ui-input"
            type="text"
            maxLength={255}
            value={form.title}
            onChange={(event) => update('title', event.target.value)}
            required
          />
        </AcField>

        <AcField label="Description" htmlFor="resource-editor-description">
          <textarea
            id="resource-editor-description"
            className="ui-input"
            rows={3}
            maxLength={5000}
            value={form.description}
            onChange={(event) => update('description', event.target.value)}
          />
        </AcField>

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Type" htmlFor="resource-editor-type">
            <select id="resource-editor-type" className="ui-input" value={form.type} onChange={(event) => update('type', event.target.value)}>
              {ACADEMIC_RESOURCES.map((option) => (
                <option key={option.value} value={option.value}>{option.label}</option>
              ))}
            </select>
          </AcField>
          <AcField label="Position" htmlFor="resource-editor-position" hint="Optional sort order (0–10000).">
            <input
              id="resource-editor-position"
              className="ui-input"
              type="number"
              min="0"
              max="10000"
              step="1"
              value={form.position}
              onChange={(event) => update('position', event.target.value)}
            />
          </AcField>
          <div className="acadFormActions" style={{ alignItems: 'center' }}>
            <label className="acadCheckbox">
              <input
                type="checkbox"
                checked={form.isDownloadable}
                onChange={(event) => update('isDownloadable', event.target.checked)}
              />
              Downloadable by students
            </label>
          </div>
        </div>

        <AcField
          label="Upload file"
          htmlFor="resource-editor-file"
          hint="PDF, document, slides, spreadsheet, archive, image or text file up to 10 MB. Do not combine with an external URL."
        >
          <input
            id="resource-editor-file"
            className="ui-input"
            type="file"
            onChange={(event) => setFile(event.target.files?.[0] || null)}
          />
        </AcField>
        {file ? (
          <p className="acadItem__sub">
            Selected file: {file.name} ({formatFileSize(file.size)})
          </p>
        ) : null}

        <AcField label="Or external URL" htmlFor="resource-editor-url" hint="Link to a video, article or external file instead of uploading.">
          <input
            id="resource-editor-url"
            className="ui-input"
            type="url"
            maxLength={2048}
            value={form.externalUrl}
            onChange={(event) => update('externalUrl', event.target.value)}
            placeholder="https://..."
            disabled={Boolean(file)}
          />
        </AcField>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Uploading...' : 'Add resource'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const InstructorResources = ({ token, courseOptions = [] }) => {
  const [course, setCourse] = useState(() => courseOptions[0]?.id || '');
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [downloadingId, setDownloadingId] = useState(null);
  const [uploading, setUploading] = useState(false);

  useEffect(() => {
    if (!course && courseOptions.length > 0) setCourse(courseOptions[0].id);
  }, [course, courseOptions]);

  const { data, loading, error, reload } = useAcademicLoad(
    () => {
      if (!course) return Promise.resolve({ items: [] });
      return academicApi.listCourseResources(token, course);
    },
    [token, course],
    { initial: { items: [] } },
  );

  const selectedCourse = courseOptions.find((item) => item.id === course);
  const courseLabel = selectedCourse ? [selectedCourse.courseCode, selectedCourse.title].filter(Boolean).join(' · ') : '';

  const handleDelete = async (resource) => {
    if (busyId) return;
    if (!window.confirm(`Delete resource "${resource.title}"?`)) return;
    setBusyId(resource.id);
    setSuccess('');
    setActionError('');
    try {
      await academicApi.deleteCourseResource(token, resource.id);
      setSuccess('Course resource deleted successfully.');
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete the resource.'));
    } finally {
      setBusyId(null);
    }
  };

  const handleDownload = async (resource) => {
    if (!resource.hasFile || downloadingId) return;
    setActionError('');
    setDownloadingId(resource.id);
    try {
      await academicApi.downloadInstructorResource(token, resource.id, resource.fileName || 'course-resource');
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to download the resource.'));
    } finally {
      setDownloadingId(null);
    }
  };

  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Course resources" htmlFor="resources-course">
          <select
            id="resources-course"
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
            onClick={() => { setSuccess(''); setActionError(''); setUploading(true); }}
            disabled={!course}
          >
            <IconPlus /> Add resource
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading || !course}>
            Refresh
          </button>
        </div>
      </div>

      {!course ? (
        <AcEmpty icon={<IconBook />} title="Select a course">
          Choose one of your courses to manage handouts, links, slides and videos.
        </AcEmpty>
      ) : (
        <>
          {loading && items.length === 0 ? <AcLoading label="Loading course resources..." /> : null}
          {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

          {!loading && !error && items.length === 0 ? (
            <AcEmpty icon={<IconBook />} title="No resources yet">
              Upload files or add external links so students can access them from the course resource library.
            </AcEmpty>
          ) : null}

          {items.length > 0 ? (
            <SectionCard
              title={selectedCourse?.title || 'Course resources'}
              subtitle={`${items.length} resource${items.length === 1 ? '' : 's'} shared with enrolled students`}
            >
              <div className="acadStack">
                {items.map((resource) => (
                  <article className="acadItem" key={resource.id}>
                    <div className="acadItem__head">
                      <div>
                        <h4>{resource.title || 'Resource'}</h4>
                        <p className="acadItem__sub">
                          {[humanize(resource.type), resource.fileName, resource.fileSize ? formatFileSize(resource.fileSize) : null]
                            .filter(Boolean)
                            .join(' · ')}
                        </p>
                      </div>
                      <div className="acadFormActions">
                        <AcBadge tone="neutral">{humanize(resource.type) || 'Resource'}</AcBadge>
                        {resource.isDownloadable ? <AcBadge tone="forest">Downloadable</AcBadge> : <AcBadge tone="gold">View only</AcBadge>}
                        {resource.createdAt ? <span className="acadItem__sub">{formatDateTimeShort(resource.createdAt)}</span> : null}
                      </div>
                    </div>
                    {resource.description ? (
                      <p className="acadItem__sub" style={{ whiteSpace: 'pre-wrap' }}>{resource.description}</p>
                    ) : null}
                    <div className="acadFormActions">
                      {resource.hasFile ? (
                        <button
                          type="button"
                          className="ui-btn ui-btn--secondary ui-btn--sm"
                          onClick={() => handleDownload(resource)}
                          disabled={downloadingId === resource.id}
                        >
                          {downloadingId === resource.id ? 'Downloading...' : 'Download file'}
                        </button>
                      ) : null}
                      {resource.externalUrl ? (
                        <a
                          className="ui-btn ui-btn--secondary ui-btn--sm"
                          href={resource.externalUrl}
                          target="_blank"
                          rel="noreferrer noopener"
                        >
                          Open external link
                        </a>
                      ) : null}
                      <button
                        type="button"
                        className="ui-btn ui-btn--ghost ui-btn--sm"
                        onClick={() => handleDelete(resource)}
                        disabled={busyId === resource.id}
                      >
                        {busyId === resource.id ? 'Deleting...' : 'Delete'}
                      </button>
                    </div>
                  </article>
                ))}
              </div>
            </SectionCard>
          ) : null}
        </>
      )}

      {uploading ? (
        <ResourceUploadModal
          key={course}
          token={token}
          courseId={course}
          courseLabel={courseLabel}
          onClose={() => setUploading(false)}
          onSaved={(message) => {
            setUploading(false);
            setSuccess(message);
            reload();
          }}
        />
      ) : null}
    </div>
  );
};

export default InstructorResources;
