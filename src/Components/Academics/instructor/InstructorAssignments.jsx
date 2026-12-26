import React, { useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { SectionCard } from '../../ui/DashboardBits';
import { IconArrowRight, IconBook, IconPlus } from '../../ui/Icons';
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
  formatFileSize,
  formatPercent,
  formatScore,
  fromDateTimeInput,
  humanize,
  submissionStatusTone,
  toDateTimeInput,
  trimOrNull,
} from '../academicHelpers';
import { useAcademicLoad } from '../useAcademicLoad';

const emptyAssignmentForm = () => ({
  title: '',
  instructions: '',
  dueAt: '',
  maxScore: '100',
  allowLate: false,
  latePenaltyPercent: '0',
  isPublished: false,
});

const assignmentFormFrom = (assignment) => ({
  title: assignment?.title || '',
  instructions: assignment?.instructions || '',
  dueAt: toDateTimeInput(assignment?.dueAt),
  maxScore: assignment?.maxScore != null ? String(assignment.maxScore) : '100',
  allowLate: Boolean(assignment?.allowLate),
  latePenaltyPercent: String(assignment?.latePenaltyPercent ?? 0),
  isPublished: Boolean(assignment?.isPublished),
});

const AssignmentEditorModal = ({ token, mode, assignment, courseOptions, onClose, onSaved }) => {
  const [courseId, setCourseId] = useState(courseOptions[0]?.id || '');
  const [form, setForm] = useState(() => (mode === 'edit' ? assignmentFormFrom(assignment) : emptyAssignmentForm()));
  const [attachmentFile, setAttachmentFile] = useState(null);
  const [removeAttachment, setRemoveAttachment] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    if (!String(form.title).trim()) {
      setError('Assignment title is required.');
      return;
    }
    if (!form.dueAt) {
      setError('A due date and time is required.');
      return;
    }
    const maxScore = Number(form.maxScore);
    if (!Number.isFinite(maxScore) || maxScore < 0.1 || maxScore > 1000) {
      setError('Maximum score must be between 0.1 and 1000.');
      return;
    }
    const penalty = Number(form.latePenaltyPercent || 0);
    if (!Number.isInteger(penalty) || penalty < 0 || penalty > 100) {
      setError('Late penalty must be a whole number between 0 and 100.');
      return;
    }
    if (mode === 'create' && !courseId) {
      setError('Select a course for this assignment.');
      return;
    }

    setSaving(true);
    try {
      const payload = new FormData();
      payload.append('title', form.title.trim());
      payload.append('instructions', form.instructions.trim());
      payload.append('due_at', fromDateTimeInput(form.dueAt));
      payload.append('max_score', String(maxScore));
      payload.append('allow_late', form.allowLate ? '1' : '0');
      payload.append('late_penalty_percent', String(penalty));
      payload.append('is_published', form.isPublished ? '1' : '0');
      if (mode === 'edit' && removeAttachment) payload.append('remove_attachment', '1');
      if (attachmentFile) payload.append('attachment', attachmentFile);

      if (mode === 'create') {
        await academicApi.createAssignment(token, courseId, payload);
      } else {
        await academicApi.updateAssignment(token, assignment.id, payload);
      }
      onSaved(mode === 'create' ? 'Assignment created successfully.' : 'Assignment updated successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save the assignment.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal
      open
      title={mode === 'create' ? 'New assignment' : 'Edit assignment'}
      onClose={onClose}
    >
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}

        {mode === 'create' ? (
          <AcField label="Course" htmlFor="assignment-editor-course" required>
            <select id="assignment-editor-course" className="ui-input" value={courseId} onChange={(event) => setCourseId(event.target.value)}>
              {courseOptions.length === 0 ? <option value="">No courses available</option> : null}
              {courseOptions.map((course) => (
                <option key={course.id} value={course.id}>
                  {[course.courseCode, course.title].filter(Boolean).join(' · ')}
                </option>
              ))}
            </select>
          </AcField>
        ) : (
          <p className="acadItem__sub">
            Course: <strong>{[assignment?.course?.courseCode, assignment?.course?.title].filter(Boolean).join(' · ') || 'Course'}</strong>
          </p>
        )}

        <AcField label="Title" htmlFor="assignment-editor-title" required>
          <input
            id="assignment-editor-title"
            className="ui-input"
            type="text"
            maxLength={255}
            value={form.title}
            onChange={(event) => update('title', event.target.value)}
            required
          />
        </AcField>

        <AcField label="Instructions" htmlFor="assignment-editor-instructions">
          <textarea
            id="assignment-editor-instructions"
            className="ui-input"
            rows={4}
            maxLength={20000}
            value={form.instructions}
            onChange={(event) => update('instructions', event.target.value)}
            placeholder="Explain what students need to deliver..."
          />
        </AcField>

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Due date & time" htmlFor="assignment-editor-due" required>
            <input
              id="assignment-editor-due"
              className="ui-input"
              type="datetime-local"
              value={form.dueAt}
              onChange={(event) => update('dueAt', event.target.value)}
              required
            />
          </AcField>
          <AcField label="Max score" htmlFor="assignment-editor-max" required>
            <input
              id="assignment-editor-max"
              className="ui-input"
              type="number"
              min="0.1"
              max="1000"
              step="0.1"
              value={form.maxScore}
              onChange={(event) => update('maxScore', event.target.value)}
              required
            />
          </AcField>
          <AcField label="Late penalty %" htmlFor="assignment-editor-penalty">
            <input
              id="assignment-editor-penalty"
              className="ui-input"
              type="number"
              min="0"
              max="100"
              step="1"
              value={form.latePenaltyPercent}
              onChange={(event) => update('latePenaltyPercent', event.target.value)}
            />
          </AcField>
        </div>

        <div className="acadFormActions">
          <label className="acadCheckbox">
            <input type="checkbox" checked={form.allowLate} onChange={(event) => update('allowLate', event.target.checked)} />
            Accept late submissions
          </label>
          <label className="acadCheckbox">
            <input type="checkbox" checked={form.isPublished} onChange={(event) => update('isPublished', event.target.checked)} />
            Published to students
          </label>
        </div>

        <AcField
          label="Attachment"
          htmlFor="assignment-editor-file"
          hint="Optional PDF, document, slides, spreadsheet, archive, image or text file up to 10 MB."
        >
          <input
            id="assignment-editor-file"
            className="ui-input"
            type="file"
            onChange={(event) => setAttachmentFile(event.target.files?.[0] || null)}
          />
        </AcField>

        {mode === 'edit' && assignment?.attachment && !removeAttachment ? (
          <div className="acadFormActions">
            <span className="acadItem__sub">
              Current attachment: {assignment.attachment.name || 'Attachment'}
              {assignment.attachment.size ? ` (${formatFileSize(assignment.attachment.size)})` : ''}
            </span>
            <label className="acadCheckbox">
              <input type="checkbox" checked={removeAttachment} onChange={(event) => setRemoveAttachment(event.target.checked)} />
              Remove current attachment
            </label>
          </div>
        ) : null}
        {attachmentFile ? (
          <p className="acadItem__sub">Selected file: {attachmentFile.name} ({formatFileSize(attachmentFile.size)})</p>
        ) : null}

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : mode === 'create' ? 'Create assignment' : 'Save changes'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const GradeSubmissionModal = ({ token, submission, onClose, onSaved }) => {
  const [score, setScore] = useState(submission?.score != null ? String(submission.score) : '');
  const [feedback, setFeedback] = useState(submission?.feedback || '');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    const numeric = Number(score);
    if (score === '' || !Number.isFinite(numeric) || numeric < 0 || numeric > 1000) {
      setError('Enter a score between 0 and 1000.');
      return;
    }
    setSaving(true);
    try {
      await academicApi.gradeSubmission(token, submission.id, {
        score: numeric,
        feedback: trimOrNull(feedback),
      });
      onSaved();
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to grade this submission.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={`Grade ${submission?.student?.name || 'submission'}`} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}
        <p className="acadItem__sub">
          {submission?.assignmentTitle || 'Assignment'}
          {submission?.isLate ? ' · Submitted late (late penalty applies)' : ''}
          {' · '}Max score {submission?.maxScore ?? '—'}
        </p>
        <div className="acadFormGrid">
          <AcField label="Score" htmlFor="grade-submission-score" required>
            <input
              id="grade-submission-score"
              className="ui-input"
              type="number"
              min="0"
              max="1000"
              step="0.01"
              value={score}
              onChange={(event) => setScore(event.target.value)}
              required
            />
          </AcField>
        </div>
        <AcField label="Feedback" htmlFor="grade-submission-feedback" hint="Optional notes shown to the student.">
          <textarea
            id="grade-submission-feedback"
            className="ui-input"
            rows={4}
            maxLength={5000}
            value={feedback}
            onChange={(event) => setFeedback(event.target.value)}
          />
        </AcField>
        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving grade...' : 'Save grade'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const SubmissionsView = ({ token, assignment, onBack }) => {
  const [status, setStatus] = useState('all');
  const [page, setPage] = useState(1);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [downloadError, setDownloadError] = useState('');
  const [downloadingId, setDownloadingId] = useState(null);
  const [grading, setGrading] = useState(null);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listAssignmentSubmissions(token, assignment.id, { status, page, per_page: 10 }),
    [token, assignment.id, status, page],
    { initial: { assignment: null, items: [], pagination: null } },
  );

  const downloadSubmission = async (submission) => {
    if (!submission?.file || downloadingId) return;
    setDownloadError('');
    setDownloadingId(submission.id);
    try {
      await academicApi.downloadInstructorSubmissionFile(token, submission.id, submission.file.name || 'submission-file');
    } catch (err) {
      setDownloadError(getApiErrorMessage(err, 'Unable to download the submission file.'));
    } finally {
      setDownloadingId(null);
    }
  };

  const downloadAttachment = async () => {
    if (!assignment.attachment) return;
    setDownloadError('');
    try {
      await academicApi.downloadInstructorAssignmentAttachment(token, assignment.id, assignment.attachment.name || 'assignment-attachment');
    } catch (err) {
      setDownloadError(getApiErrorMessage(err, 'Unable to download the assignment attachment.'));
    }
  };

  const items = Array.isArray(data?.items) ? data.items : [];
  const info = data?.assignment || assignment;

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>
          Back to assignments
        </button>
      </div>

      <SectionCard
        title={`Submissions · ${info?.title || assignment.title}`}
        subtitle={[info?.course?.courseCode, info?.course?.title].filter(Boolean).join(' · ') || 'Grade student submissions'}
        action={(
          <div className="acadFormActions">
            {info?.attachment ? (
              <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={downloadAttachment}>
                Download attachment
              </button>
            ) : null}
          </div>
        )}
      >
        <div className="acadBreakdown">
          <div className="acadBreakdown__cell">
            <span>Due</span>
            <strong>{formatDateTimeShort(info?.dueAt) || '—'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Max score</span>
            <strong>{info?.maxScore ?? '—'}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Submissions</span>
            <strong>{info?.submissionsCount ?? items.length}</strong>
          </div>
          <div className="acadBreakdown__cell">
            <span>Graded</span>
            <strong>{info?.gradedCount ?? 0}</strong>
          </div>
        </div>
      </SectionCard>

      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}
      {downloadError ? <AcAlert>{downloadError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Submission status" htmlFor="submissions-status">
          <select id="submissions-status" className="ui-input" value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
            <option value="all">All submissions</option>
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

      {loading && items.length === 0 ? <AcLoading label="Loading submissions..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconBook />} title="No submissions yet">
          Student submissions will appear here as soon as they are handed in.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((submission) => (
            <article className="acadItem" key={submission.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{submission.student?.name || 'Student'}</h3>
                  <p className="acadItem__sub">{submission.student?.email || ''}</p>
                </div>
                <div className="acadFormActions">
                  <AcBadge tone={submissionStatusTone(submission.status)}>{humanize(submission.status)}</AcBadge>
                  {submission.isLate ? <AcBadge tone="clay">Late</AcBadge> : null}
                </div>
              </div>
              <ul className="acadMeta">
                <li>Submitted <strong>{formatDateTimeShort(submission.submittedAt) || '—'}</strong></li>
                {submission.status === 'graded' ? (
                  <li>Score <strong>{formatScore(submission.score, submission.maxScore)}</strong> ({formatPercent(submission.percentage)})</li>
                ) : (
                  <li><strong>Not graded yet</strong></li>
                )}
                {submission.gradedAt ? <li>Graded <strong>{formatDateTimeShort(submission.gradedAt)}</strong></li> : null}
              </ul>
              {submission.content ? (
                <p style={{ whiteSpace: 'pre-wrap', margin: 0 }}>{submission.content}</p>
              ) : (
                <p className="acadItem__sub">No written response was included.</p>
              )}
              {submission.feedback ? (
                <p className="acadItem__sub">Feedback: {submission.feedback}</p>
              ) : null}
              <div className="acadFormActions">
                {submission.file ? (
                  <button
                    type="button"
                    className="ui-btn ui-btn--secondary ui-btn--sm"
                    onClick={() => downloadSubmission(submission)}
                    disabled={downloadingId === submission.id}
                  >
                    {downloadingId === submission.id ? 'Downloading...' : `Download ${submission.file.name || 'file'}`}
                  </button>
                ) : null}
                <button
                  type="button"
                  className="ui-btn ui-btn--primary ui-btn--sm"
                  onClick={() => { setActionError(''); setSuccess(''); setGrading(submission); }}
                >
                  {submission.status === 'graded' ? 'Update grade' : 'Grade submission'}
                </button>
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {grading ? (
        <GradeSubmissionModal
          token={token}
          submission={grading}
          onClose={() => setGrading(null)}
          onSaved={() => {
            setGrading(null);
            setSuccess('Submission graded successfully.');
            reload();
          }}
        />
      ) : null}
    </div>
  );
};

const InstructorAssignments = ({ token, courseOptions }) => {
  const [course, setCourse] = useState('');
  const [status, setStatus] = useState('');
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [downloadError, setDownloadError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [editor, setEditor] = useState(null);
  const [submissionsFor, setSubmissionsFor] = useState(null);
  const [downloadingId, setDownloadingId] = useState(null);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listInstructorAssignments(token, { course, status, search, page, per_page: 10 }),
    [token, course, status, search, page],
    { initial: { items: [], pagination: null } },
  );

  const applySearch = (event) => {
    event.preventDefault();
    setPage(1);
    setSearch(searchInput.trim());
  };

  const downloadAttachment = async (assignment) => {
    if (!assignment?.attachment || downloadingId) return;
    setDownloadError('');
    setDownloadingId(assignment.id);
    try {
      await academicApi.downloadInstructorAssignmentAttachment(token, assignment.id, assignment.attachment.name || 'assignment-attachment');
    } catch (err) {
      setDownloadError(getApiErrorMessage(err, 'Unable to download the attachment.'));
    } finally {
      setDownloadingId(null);
    }
  };

  const handleDelete = async (assignment) => {
    if (busyId) return;
    if (!window.confirm(`Delete assignment "${assignment.title}"? Student submissions for it will be removed.`)) return;
    setBusyId(assignment.id);
    setActionError('');
    setSuccess('');
    try {
      await academicApi.deleteAssignment(token, assignment.id);
      setSuccess('Assignment deleted successfully.');
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete the assignment.'));
    } finally {
      setBusyId(null);
    }
  };

  if (submissionsFor) {
    return (
      <SubmissionsView
        token={token}
        assignment={submissionsFor}
        onBack={() => { setSubmissionsFor(null); reload(); }}
      />
    );
  }

  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}
      {downloadError ? <AcAlert>{downloadError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Course" htmlFor="instructor-assignment-course">
          <select id="instructor-assignment-course" className="ui-input" value={course} onChange={(event) => { setCourse(event.target.value); setPage(1); }}>
            <option value="">All courses</option>
            {courseOptions.map((item) => (
              <option key={item.id} value={item.id}>{[item.courseCode, item.title].filter(Boolean).join(' · ')}</option>
            ))}
          </select>
        </AcField>
        <AcField label="Status" htmlFor="instructor-assignment-status">
          <select id="instructor-assignment-status" className="ui-input" value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }}>
            <option value="">All statuses</option>
            <option value="published">Published</option>
            <option value="draft">Draft</option>
          </select>
        </AcField>
        <form onSubmit={applySearch} style={{ display: 'flex', flex: 1, gap: 8, alignItems: 'flex-end', flexWrap: 'wrap' }}>
          <AcField label="Search titles" htmlFor="instructor-assignment-search" className="acadField--wide">
            <input
              id="instructor-assignment-search"
              className="ui-input"
              type="search"
              maxLength={100}
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Search assignments..."
            />
          </AcField>
          <button type="submit" className="ui-btn ui-btn--secondary ui-btn--sm">Apply</button>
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
        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--primary ui-btn--sm"
            onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'create' }); }}
            disabled={courseOptions.length === 0}
          >
            <IconPlus /> New assignment
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>
            Refresh
          </button>
        </div>
      </div>
      {courseOptions.length === 0 ? (
        <p className="acadItem__sub">Create or publish a course before adding assignments.</p>
      ) : null}

      {loading && items.length === 0 ? <AcLoading label="Loading assignments..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconBook />} title="No assignments found">
          Create an assignment to collect and grade student work, or adjust the filters above.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((item) => (
            <article className="acadItem" key={item.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{item.title || 'Assignment'}</h3>
                  <p className="acadItem__sub">
                    {[item.course?.courseCode, item.course?.title].filter(Boolean).join(' · ') || 'Course'}
                  </p>
                </div>
                <div className="acadFormActions">
                  <AcBadge tone={item.isPublished ? 'forest' : 'gold'}>{item.isPublished ? 'Published' : 'Draft'}</AcBadge>
                  {item.allowLate ? <AcBadge tone="neutral">Late allowed (-{item.latePenaltyPercent ?? 0}%)</AcBadge> : null}
                </div>
              </div>
              <ul className="acadMeta">
                <li>Due <strong>{formatDateTimeShort(item.dueAt) || '—'}</strong></li>
                <li>Max score <strong>{item.maxScore ?? '—'}</strong></li>
                <li>Submissions <strong>{item.submissionsCount ?? 0}</strong></li>
                <li>Graded <strong>{item.gradedCount ?? 0}</strong></li>
              </ul>
              {item.instructions ? (
                <p className="acadItem__sub" style={{ whiteSpace: 'pre-wrap' }}>{item.instructions}</p>
              ) : null}
              {item.attachment ? (
                <div className="acadFormActions">
                  <span className="acadItem__sub">
                    Attachment: {item.attachment.name || 'Attachment'}
                    {item.attachment.size ? ` (${formatFileSize(item.attachment.size)})` : ''}
                  </span>
                  <button
                    type="button"
                    className="ui-btn ui-btn--secondary ui-btn--sm"
                    onClick={() => downloadAttachment(item)}
                    disabled={downloadingId === item.id}
                  >
                    {downloadingId === item.id ? 'Downloading...' : 'Download'}
                  </button>
                </div>
              ) : null}
              <div className="acadFormActions">
                <button
                  type="button"
                  className="ui-btn ui-btn--primary ui-btn--sm"
                  onClick={() => { setSuccess(''); setActionError(''); setSubmissionsFor(item); }}
                >
                  Submissions <IconArrowRight />
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'edit', assignment: item }); }}
                >
                  Edit
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--ghost ui-btn--sm"
                  onClick={() => handleDelete(item)}
                  disabled={busyId === item.id}
                >
                  {busyId === item.id ? 'Deleting...' : 'Delete'}
                </button>
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {editor ? (
        <AssignmentEditorModal
          token={token}
          mode={editor.mode}
          assignment={editor.assignment}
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

export default InstructorAssignments;
