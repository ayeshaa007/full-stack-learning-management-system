import React, { useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { adminApi } from '../../../services/adminApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { IconBook, IconPlus, IconSearch } from '../../ui/Icons';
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
  formatDateTimeShort,
  humanize,
  trimOrNull,
} from '../../Academics/academicHelpers';
import { useAcademicLoad } from '../../Academics/useAcademicLoad';

const CourseAllocationModal = ({ token, course, programs, semesters, onClose, onSaved }) => {
  const [programId, setProgramId] = useState(course?.program?.id || '');
  const [semesterId, setSemesterId] = useState(course?.semester?.id || '');
  const [courseCode, setCourseCode] = useState(course?.courseCode || '');
  const [creditUnits, setCreditUnits] = useState(
    course?.creditUnits !== null && course?.creditUnits !== undefined ? String(course.creditUnits) : '3',
  );
  const [requiresApproval, setRequiresApproval] = useState(Boolean(course?.requiresEnrollmentApproval));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    if (!programId) {
      setError('Select the academic program for this course.');
      return;
    }
    if (!semesterId) {
      setError('Select the semester for this course.');
      return;
    }
    const units = Number(creditUnits);
    if (!Number.isInteger(units) || units < 1 || units > 12) {
      setError('Credit units must be a whole number between 1 and 12.');
      return;
    }
    setSaving(true);
    try {
      await academicApi.allocateCourse(token, course.id, {
        program_id: programId,
        semester_id: semesterId,
        course_code: trimOrNull(courseCode),
        credit_units: units,
        requires_enrollment_approval: Boolean(requiresApproval),
      });
      onSaved('Course allocated successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to allocate the course.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={`Allocate ${course?.title || 'course'}`} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}
        <p className="acadItem__sub" style={{ margin: 0 }}>
          Instructor: <strong>{course?.instructor?.name || 'â€”'}</strong> Â· Status:{' '}
          <strong>{humanize(course?.status) || 'â€”'}</strong>
        </p>

        <AcField label="Program" htmlFor="allocation-program" required hint="Department and faculty are derived from the selected program.">
          <select
            id="allocation-program"
            className="ui-input"
            value={programId}
            onChange={(event) => setProgramId(event.target.value)}
            required
          >
            <option value="">Select a program</option>
            {programs.map((program) => (
              <option key={program.id} value={program.id}>
                {[
                  program.department?.faculty?.code,
                  program.department?.name,
                  program.code,
                  program.name,
                ].filter(Boolean).join(' Â· ')}
              </option>
            ))}
          </select>
        </AcField>

        <AcField label="Semester" htmlFor="allocation-semester" required>
          <select
            id="allocation-semester"
            className="ui-input"
            value={semesterId}
            onChange={(event) => setSemesterId(event.target.value)}
            required
          >
            <option value="">Select a semester</option>
            {semesters.map((semester) => (
              <option key={semester.id} value={semester.id}>
                {[semester.academicSession?.name, semester.name].filter(Boolean).join(' Â· ')}
                {semester.startsOn && semester.endsOn ? ` (${semester.startsOn} â€“ ${semester.endsOn})` : ''}
              </option>
            ))}
          </select>
        </AcField>

        <div className="acadFormGrid">
          <AcField label="Course code" htmlFor="allocation-code" hint="Optional, up to 32 characters. Saved in uppercase.">
            <input
              id="allocation-code"
              className="ui-input"
              type="text"
              maxLength={32}
              value={courseCode}
              onChange={(event) => setCourseCode(event.target.value)}
              placeholder="e.g. CS101"
            />
          </AcField>
          <AcField label="Credit units" htmlFor="allocation-credits" required hint="Whole number from 1 to 12.">
            <input
              id="allocation-credits"
              className="ui-input"
              type="number"
              min="1"
              max="12"
              step="1"
              value={creditUnits}
              onChange={(event) => setCreditUnits(event.target.value)}
              required
            />
          </AcField>
        </div>

        <label className="acadCheckbox">
          <input
            type="checkbox"
            checked={requiresApproval}
            onChange={(event) => setRequiresApproval(event.target.checked)}
          />
          Require administrator approval before students can access this course
        </label>
        <p className="acadItem__sub" style={{ margin: 0 }}>
          When approval is required, new free enrollments wait in pending status until an administrator
          approves or rejects them in the enrollment queue.
        </p>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Allocating...' : 'Save allocation'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const AdminCourseAllocation = ({ token }) => {
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [allocating, setAllocating] = useState(null);

  const {
    data: refs,
    loading: refsLoading,
    error: refsError,
    reload: reloadRefs,
  } = useAcademicLoad(
    async () => {
      const [programs, semesters] = await Promise.all([
        academicApi.listAcademicUnits(token, 'programs'),
        academicApi.listAcademicUnits(token, 'semesters'),
      ]);
      return {
        programs: Array.isArray(programs?.items) ? programs.items : [],
        semesters: Array.isArray(semesters?.items) ? semesters.items : [],
      };
    },
    [token],
    { initial: { programs: [], semesters: [] } },
  );

  const { data, loading, error, reload } = useAcademicLoad(
    () => adminApi.listCourses(token, { search, page, per_page: 10 }),
    [token, search, page],
    { initial: { items: [], pagination: null } },
  );

  const applySearch = (event) => {
    event.preventDefault();
    setPage(1);
    setSearch(searchInput.trim());
  };

  const programs = Array.isArray(refs?.programs) ? refs.programs : [];
  const semesters = Array.isArray(refs?.semesters) ? refs.semesters : [];
  const items = Array.isArray(data?.items) ? data.items : [];
  const canAllocate = programs.length > 0 && semesters.length > 0;

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Search courses" htmlFor="allocation-search" className="acadField--wide">
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <input
              id="allocation-search"
              className="ui-input"
              style={{ flex: 1, minWidth: 180 }}
              type="search"
              maxLength={255}
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Course title or instructor name..."
              onKeyDown={(event) => {
                if (event.key === 'Enter') {
                  event.preventDefault();
                  setPage(1);
                  setSearch(searchInput.trim());
                }
              }}
            />
            <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={applySearch}>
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
          </div>
        </AcField>
        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--secondary ui-btn--sm"
            onClick={() => { reloadRefs(); reload(); }}
            disabled={loading || refsLoading}
          >
            {loading || refsLoading ? 'Refreshing...' : 'Refresh'}
          </button>
        </div>
      </div>

      <p className="acadItem__sub" style={{ margin: 0 }}>
        Allocate each course to an academic program and semester, set its course code and credit units, and
        choose whether enrollment requires administrator approval. A course needs a valid allocation to
        contribute credits and program placement to student records.
      </p>

      {refsError ? <AcAlert onRetry={reloadRefs}>{refsError}</AcAlert> : null}
      {!refsError && !refsLoading && !canAllocate ? (
        <AcAlert>
          Programs and semesters are required before courses can be allocated. Create them in the Academic
          structure section first.
        </AcAlert>
      ) : null}

      {loading && items.length === 0 ? <AcLoading label="Loading courses..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconBook />} title="No courses found">
          Courses created by instructors will appear here for academic allocation.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((course) => {
            const allocated = Boolean(course.program?.id && course.semester?.id);
            return (
              <article className="acadItem" key={course.id}>
                <div className="acadItem__head">
                  <div>
                    <h3>{course.title || 'Course'}</h3>
                    <p className="acadItem__sub">
                      {[course.courseCode, course.instructor?.name, humanize(course.status)]
                        .filter(Boolean)
                        .join(' Â· ') || 'Course'}
                    </p>
                  </div>
                  <div className="acadFormActions">
                    {allocated ? <AcBadge tone="forest">Allocated</AcBadge> : <AcBadge tone="gold">Needs allocation</AcBadge>}
                    {course.requiresEnrollmentApproval ? <AcBadge tone="clay">Approval required</AcBadge> : null}
                  </div>
                </div>

                <ul className="acadMeta">
                  <li>Program <strong>{course.program?.name || 'Not allocated'}</strong></li>
                  <li>
                    Semester <strong>{course.semester ? [course.semester.session?.name, course.semester.name].filter(Boolean).join(' Â· ') : 'Not allocated'}</strong>
                  </li>
                  <li>Faculty <strong>{course.faculty?.name || 'â€”'}</strong></li>
                  <li>Department <strong>{course.department?.name || 'â€”'}</strong></li>
                  <li>Code <strong>{course.courseCode || 'Not set'}</strong></li>
                  <li>Credit units <strong>{course.creditUnits ?? 'Not set'}</strong></li>
                  {course.createdAt ? <li>Created <strong>{formatDateTimeShort(course.createdAt)}</strong></li> : null}
                </ul>

                <div className="acadFormActions">
                  <button
                    type="button"
                    className="ui-btn ui-btn--primary ui-btn--sm"
                    onClick={() => { setSuccess(''); setActionError(''); setAllocating(course); }}
                    disabled={!canAllocate}
                    title={!canAllocate ? 'Create programs and semesters before allocating courses.' : undefined}
                  >
                    <IconPlus /> {allocated ? 'Edit allocation' : 'Allocate course'}
                  </button>
                </div>
              </article>
            );
          })}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {allocating ? (
        <CourseAllocationModal
          key={allocating.id}
          token={token}
          course={allocating}
          programs={programs}
          semesters={semesters}
          onClose={() => setAllocating(null)}
          onSaved={(message) => {
            setAllocating(null);
            setSuccess(message);
            reload();
          }}
        />
      ) : null}
    </div>
  );
};

export default AdminCourseAllocation;
