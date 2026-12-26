import React, { useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { adminApi } from '../../../services/adminApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { IconCalendar, IconCheck, IconClock, IconGraduation, IconSearch } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcModal,
  AcPager,
  SubTabs,
} from '../../Academics/academicUi';
import {
  approvalTone,
  formatDateTimeShort,
  formatPercent,
  humanize,
  trimOrNull,
} from '../../Academics/academicHelpers';
import { useAcademicLoad } from '../../Academics/useAcademicLoad';

const APPROVAL_TABS = [
  { key: 'pending', label: 'Pending' },
  { key: 'approved', label: 'Approved' },
  { key: 'rejected', label: 'Rejected' },
  { key: 'all', label: 'All requests' },
];

const STATUS_OPTIONS = [
  { value: 'all', label: 'All enrollment statuses' },
  { value: 'active', label: 'Active' },
  { value: 'completed', label: 'Completed' },
];

const DetailRow = ({ label, children }) => (
  <div className="acadBreakdown__cell">
    <span>{label}</span>
    <strong>{children ?? '-'}</strong>
  </div>
);

const EnrollmentDetailModal = ({ token, enrollmentId, onClose, onDecided }) => {
  const [note, setNote] = useState('');
  const [saving, setSaving] = useState(false);
  const [decisionError, setDecisionError] = useState('');

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.getEnrollment(token, enrollmentId),
    [token, enrollmentId],
    { initial: null },
  );

  const decide = async (decision) => {
    if (saving) return;
    setDecisionError('');
    if (decision === 'reject' && !note.trim()) {
      setDecisionError('A note is required when rejecting an enrollment request.');
      return;
    }
    setSaving(true);
    try {
      await academicApi.decideEnrollment(token, enrollmentId, {
        decision,
        note: trimOrNull(note),
      });
      onDecided(
        decision === 'approve'
          ? 'Enrollment approved successfully.'
          : 'Enrollment rejected successfully.',
      );
    } catch (err) {
      setDecisionError(getApiErrorMessage(err, 'Unable to process the enrollment request.'));
    } finally {
      setSaving(false);
    }
  };

  const student = data?.student || {};
  const course = data?.course || {};
  const grade = data?.grade || null;
  const pending = data?.approvalStatus === 'pending';

  return (
    <AcModal open title="Enrollment request review" onClose={onClose}>
      {loading && !data ? <AcLoading label="Loading enrollment details..." /> : null}
      {error && !data ? (
        <div className="acadStack">
          <AcAlert onRetry={reload}>{error}</AcAlert>
          <div className="acadFormActions">
            <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onClose}>Close</button>
          </div>
        </div>
      ) : null}

      {data ? (
        <div className="acadForm">
          {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

          <div className="acadFormActions">
            <AcBadge tone={approvalTone(data.approvalStatus)}>{humanize(data.approvalStatus)}</AcBadge>
            <AcBadge tone="neutral">Enrollment {humanize(data.status)}</AcBadge>
            {course.requiresEnrollmentApproval ? <AcBadge tone="clay">Approval-required course</AcBadge> : null}
          </div>

          <div className="acadStack">
            <strong>Student</strong>
            <div className="acadBreakdown">
              <DetailRow label="Name">{student.name || '-'}</DetailRow>
              <DetailRow label="Email">{student.email || '-'}</DetailRow>
              <DetailRow label="Academic identifier">{student.academicIdentifier || '-'}</DetailRow>
              <DetailRow label="Faculty">{student.faculty?.name || 'Not assigned'}</DetailRow>
              <DetailRow label="Department">{student.department?.name || 'Not assigned'}</DetailRow>
              <DetailRow label="Program">{student.program?.name || 'Not assigned'}</DetailRow>
            </div>
          </div>

          <div className="acadStack">
            <strong>Course</strong>
            <div className="acadBreakdown">
              <DetailRow label="Course">
                {[course.courseCode, course.title].filter(Boolean).join(' Â· ') || '-'}
              </DetailRow>
              <DetailRow label="Instructor">{course.instructor?.name || '-'}</DetailRow>
              <DetailRow label="Program">{course.program?.name || 'Unallocated'}</DetailRow>
              <DetailRow label="Semester">
                {course.semester
                  ? [course.semester.session?.name, course.semester.name].filter(Boolean).join(' Â· ')
                  : '-'}
              </DetailRow>
              <DetailRow label="Credit units">{course.creditUnits ?? '-'}</DetailRow>
              <DetailRow label="Faculty">{course.faculty?.name || 'â€”'}</DetailRow>
            </div>
          </div>

          <div className="acadStack">
            <strong>Request details</strong>
            <div className="acadBreakdown">
              <DetailRow label="Requested">
                {formatDateTimeShort(data.enrolledAt) || '-'}
              </DetailRow>
              <DetailRow label="Approved by">{data.approvedBy?.name || '-'}</DetailRow>
              <DetailRow label="Approved at">{formatDateTimeShort(data.approvedAt) || '-'}</DetailRow>
              <DetailRow label="Completed at">{formatDateTimeShort(data.completedAt) || '-'}</DetailRow>
              <DetailRow label="Last accessed">{formatDateTimeShort(data.lastAccessedAt) || '-'}</DetailRow>
              <DetailRow label="Decision note">{data.decisionNote || '-'}</DetailRow>
            </div>
          </div>

          {grade ? (
            <div className="acadStack">
              <strong>Course grade</strong>
              <div className="acadBreakdown">
                <DetailRow label="Status">{humanize(grade.status) || '-'}</DetailRow>
                <DetailRow label="Letter grade">{grade.letterGrade || '-'}</DetailRow>
                <DetailRow label="Score">
                  {grade.scorePercent !== null && grade.scorePercent !== undefined
                    ? formatPercent(grade.scorePercent)
                    : '-'}
                </DetailRow>
                <DetailRow label="Grade points">
                  {grade.gradePoints !== null && grade.gradePoints !== undefined
                    ? Number(grade.gradePoints).toFixed(2)
                    : '-'}
                </DetailRow>
              </div>
            </div>
          ) : null}

          {pending ? (
            <div className="acadForm">
              <strong>Process request</strong>
              {decisionError ? <AcAlert>{decisionError}</AcAlert> : null}
              <AcField
                label="Decision note"
                htmlFor="enrollment-decision-note"
                hint="Required when rejecting; optional when approving. The student can see this note."
              >
                <textarea
                  id="enrollment-decision-note"
                  className="ui-input"
                  rows={3}
                  maxLength={500}
                  value={note}
                  onChange={(event) => setNote(event.target.value)}
                  placeholder="Explain the decision or share next steps..."
                  disabled={saving}
                />
              </AcField>
              <div className="acadFormActions">
                <button
                  type="button"
                  className="ui-btn ui-btn--primary"
                  onClick={() => decide('approve')}
                  disabled={saving}
                >
                  <IconCheck /> {saving ? 'Processing...' : 'Approve enrollment'}
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary"
                  onClick={() => decide('reject')}
                  disabled={saving}
                >
                  {saving ? 'Processing...' : 'Reject request'}
                </button>
                <button type="button" className="ui-btn ui-btn--ghost" onClick={onClose} disabled={saving}>
                  Close
                </button>
              </div>
            </div>
          ) : (
            <div className="acadFormActions">
              <p className="acadItem__sub" style={{ margin: 0 }}>
                This enrollment request has already been processed and can no longer be decided.
              </p>
              <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onClose}>
                Close
              </button>
            </div>
          )}
        </div>
      ) : null}
    </AcModal>
  );
};

const AdminEnrollmentApprovals = ({ token, onPendingRefresh }) => {
  const [approvalStatus, setApprovalStatus] = useState('pending');
  const [statusFilter, setStatusFilter] = useState('all');
  const [courseFilter, setCourseFilter] = useState('');
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [detailId, setDetailId] = useState(null);

  const coursesState = useAcademicLoad(
    () => adminApi.listCourses(token, { per_page: 50 }),
    [token],
    { initial: { items: [], pagination: null } },
  );

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listEnrollments(token, {
      approval_status: approvalStatus,
      status: statusFilter === 'all' ? '' : statusFilter,
      course: courseFilter,
      search,
      page,
      per_page: 10,
    }),
    [token, approvalStatus, statusFilter, courseFilter, search, page],
    { initial: { items: [], pagination: null, counts: { pending: 0, approved: 0, rejected: 0 } } },
  );

  const applySearch = (event) => {
    event.preventDefault();
    setPage(1);
    setSearch(searchInput.trim());
  };

  const counts = data?.counts || {};
  const pending = Number(counts.pending) || 0;
  const approved = Number(counts.approved) || 0;
  const rejected = Number(counts.rejected) || 0;

  const tabs = APPROVAL_TABS.map((tab) => ({
    ...tab,
    badge: tab.key === 'all' ? pending + approved + rejected : Number(counts[tab.key]) || 0,
  }));

  const items = Array.isArray(data?.items) ? data.items : [];
  const courseList = Array.isArray(coursesState.data?.items) ? coursesState.data.items : [];

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <SubTabs
        tabs={tabs}
        active={approvalStatus}
        onSelect={(key) => {
          setApprovalStatus(key);
          setPage(1);
          setSuccess('');
          setActionError('');
        }}
        label="Enrollment approval filters"
      />

      <div className="acadToolbar">
        <AcField label="Search requests" htmlFor="enrollment-search" className="acadField--wide">
          <form onSubmit={applySearch} style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <input
              id="enrollment-search"
              className="ui-input"
              style={{ flex: 1, minWidth: 180 }}
              type="search"
              maxLength={100}
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Student name, email, academic ID, course title or code..."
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
                Clear search
              </button>
            ) : null}
          </form>
        </AcField>
        <AcField label="Course" htmlFor="enrollment-course-filter">
          <select
            id="enrollment-course-filter"
            className="ui-input"
            value={courseFilter}
            onChange={(event) => { setCourseFilter(event.target.value); setPage(1); }}
          >
            <option value="">All courses</option>
            {courseList.map((course) => (
              <option key={course.id} value={course.id}>
                {[course.courseCode, course.title].filter(Boolean).join(' Â· ')}
              </option>
            ))}
          </select>
        </AcField>
        <AcField label="Enrollment status" htmlFor="enrollment-status-filter">
          <select
            id="enrollment-status-filter"
            className="ui-input"
            value={statusFilter}
            onChange={(event) => { setStatusFilter(event.target.value); setPage(1); }}
          >
            {STATUS_OPTIONS.map((option) => (
              <option key={option.value} value={option.value}>{option.label}</option>
            ))}
          </select>
        </AcField>
        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--secondary ui-btn--sm"
            onClick={() => { coursesState.reload(); reload(); }}
            disabled={loading || coursesState.loading}
          >
            {loading ? 'Refreshing...' : 'Refresh'}
          </button>
        </div>
      </div>

      <p className="acadItem__sub" style={{ margin: 0 }}>
        Courses that require approval hold free enrollments in a pending state until an administrator approves
        or rejects them. Pending and rejected students cannot access protected course content.
      </p>

      {coursesState.error ? <AcAlert onRetry={coursesState.reload}>{coursesState.error}</AcAlert> : null}

      {loading && items.length === 0 ? <AcLoading label="Loading enrollment requests..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty
          icon={approvalStatus === 'pending' ? <IconClock /> : <IconGraduation />}
          title={approvalStatus === 'pending' ? 'No pending enrollment requests' : 'No enrollment records found'}
        >
          {approvalStatus === 'pending'
            ? 'New requests for approval-required courses will appear here.'
            : 'Try another approval status, course or search term.'}
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((enrollment) => (
            <article className="acadItem" key={enrollment.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{enrollment.student?.name || 'Student'}</h3>
                  <p className="acadItem__sub">
                    {[enrollment.student?.email, enrollment.student?.academicIdentifier].filter(Boolean).join(' Â· ') || 'Student account'}
                  </p>
                </div>
                <div className="acadFormActions">
                  <AcBadge tone={approvalTone(enrollment.approvalStatus)}>
                    {humanize(enrollment.approvalStatus)}
                  </AcBadge>
                  <AcBadge tone="neutral">{humanize(enrollment.status)}</AcBadge>
                </div>
              </div>

              <p style={{ margin: '6px 0 0' }}>
                <strong>{enrollment.course?.title || 'Course'}</strong>
                <span className="acadItem__sub">
                  {enrollment.course?.courseCode ? ` Â· ${enrollment.course.courseCode}` : ''}
                  {enrollment.course?.program?.name ? ` Â· ${enrollment.course.program.name}` : ''}
                </span>
              </p>

              <ul className="acadMeta">
                <li>Requested <strong>{formatDateTimeShort(enrollment.enrolledAt) || 'â€”'}</strong></li>
                {enrollment.course?.requiresEnrollmentApproval ? (
                  <li>Requires approval <strong>Yes</strong></li>
                ) : null}
                {enrollment.approvedBy?.name ? (
                  <li>Processed by <strong>{enrollment.approvedBy.name}</strong></li>
                ) : null}
                {enrollment.approvedAt ? (
                  <li>Processed at <strong>{formatDateTimeShort(enrollment.approvedAt)}</strong></li>
                ) : null}
                {enrollment.decisionNote ? (
                  <li>Note <strong>{enrollment.decisionNote}</strong></li>
                ) : null}
              </ul>

              <div className="acadFormActions">
                <button
                  type="button"
                  className="ui-btn ui-btn--primary ui-btn--sm"
                  onClick={() => { setSuccess(''); setActionError(''); setDetailId(enrollment.id); }}
                >
                  <IconCalendar /> {enrollment.approvalStatus === 'pending' ? 'Review request' : 'View details'}
                </button>
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {detailId ? (
        <EnrollmentDetailModal
          key={detailId}
          token={token}
          enrollmentId={detailId}
          onClose={() => setDetailId(null)}
          onDecided={(message) => {
            setDetailId(null);
            setSuccess(message);
            reload();
            onPendingRefresh?.();
          }}
        />
      ) : null}
    </div>
  );
};

export default AdminEnrollmentApprovals;
