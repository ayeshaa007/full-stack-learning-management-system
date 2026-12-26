import React, { useMemo, useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { adminApi } from '../../../services/adminApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { IconSearch, IconUsers } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcModal,
  AcPager,
} from '../../Academics/academicUi';
import { formatDateTimeShort, humanize, trimOrNull } from '../../Academics/academicHelpers';
import { useAcademicLoad } from '../../Academics/useAcademicLoad';

const ROLE_OPTIONS = [
  { value: '', label: 'All roles' },
  { value: 'student', label: 'Students' },
  { value: 'instructor', label: 'Instructors' },
  { value: 'admin', label: 'Administrators' },
];

const labelFor = (item, extra = []) => [item?.code, item?.name, ...extra].filter(Boolean).join(' Â· ');

const UserAcademicModal = ({ token, user, faculties, departments, programs, onClose, onSaved }) => {
  const [facultyId, setFacultyId] = useState(user?.facultyId || user?.faculty?.id || '');
  const [departmentId, setDepartmentId] = useState(user?.departmentId || user?.department?.id || '');
  const [programId, setProgramId] = useState(user?.programId || user?.program?.id || '');
  const [academicIdentifier, setAcademicIdentifier] = useState(user?.academicIdentifier || '');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const departmentOptions = useMemo(() => {
    if (!facultyId) return departments;
    return departments.filter((department) => (
      (department.facultyId || department.faculty?.id) === facultyId
    ));
  }, [departments, facultyId]);

  const programOptions = useMemo(() => {
    if (departmentId) {
      return programs.filter((program) => (
        (program.departmentId || program.department?.id) === departmentId
      ));
    }
    if (facultyId) {
      return programs.filter((program) => (
        (program.department?.faculty?.id || program.department?.facultyId) === facultyId
      ));
    }
    return programs;
  }, [programs, departmentId, facultyId]);

  const changeFaculty = (value) => {
    setFacultyId(value);
    setDepartmentId('');
    setProgramId('');
  };

  const changeDepartment = (value) => {
    setDepartmentId(value);
    setProgramId('');
  };

  const changeProgram = (value) => {
    setProgramId(value);
    if (!value) return;
    const program = programs.find((item) => item.id === value);
    if (program) {
      const nextDepartment = program.departmentId || program.department?.id || '';
      const nextFaculty = program.department?.faculty?.id || program.department?.facultyId || '';
      if (nextDepartment) setDepartmentId(nextDepartment);
      if (nextFaculty) setFacultyId(nextFaculty);
    }
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    if (academicIdentifier.trim().length > 40) {
      setError('Academic identifier must be 40 characters or fewer.');
      return;
    }

    let payload;
    if (programId) {
      payload = { program_id: programId, academic_identifier: trimOrNull(academicIdentifier) };
    } else if (departmentId) {
      payload = { department_id: departmentId, academic_identifier: trimOrNull(academicIdentifier) };
    } else if (facultyId) {
      payload = { faculty_id: facultyId, academic_identifier: trimOrNull(academicIdentifier) };
    } else {
      payload = {
        faculty_id: null,
        department_id: null,
        program_id: null,
        academic_identifier: trimOrNull(academicIdentifier),
      };
    }

    setSaving(true);
    try {
      await academicApi.assignUserAcademic(token, user.id, payload);
      onSaved('User academic assignment updated successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to update the user academic assignment.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={`Academic assignment Â· ${user?.name || 'User'}`} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}
        <p className="acadItem__sub" style={{ margin: 0 }}>
          {user?.email || 'â€”'} Â· Role: <strong>{humanize(user?.role) || 'â€”'}</strong>
        </p>

        <AcField
          label="Faculty"
          htmlFor="user-academic-faculty"
          hint="Choosing a faculty without a department or program clears lower placements."
        >
          <select
            id="user-academic-faculty"
            className="ui-input"
            value={facultyId}
            onChange={(event) => changeFaculty(event.target.value)}
          >
            <option value="">No faculty</option>
            {faculties.map((faculty) => (
              <option key={faculty.id} value={faculty.id}>{labelFor(faculty)}</option>
            ))}
          </select>
        </AcField>

        <AcField
          label="Department"
          htmlFor="user-academic-department"
          hint="Departments are filtered by the selected faculty. Choosing a department sets its faculty automatically."
        >
          <select
            id="user-academic-department"
            className="ui-input"
            value={departmentId}
            onChange={(event) => changeDepartment(event.target.value)}
            disabled={departmentOptions.length === 0}
          >
            <option value="">No department</option>
            {departmentOptions.map((department) => (
              <option key={department.id} value={department.id}>{labelFor(department)}</option>
            ))}
          </select>
        </AcField>

        <AcField
          label="Program"
          htmlFor="user-academic-program"
          hint="The highest placement selected wins. Choosing a program sets its department and faculty automatically."
        >
          <select
            id="user-academic-program"
            className="ui-input"
            value={programId}
            onChange={(event) => changeProgram(event.target.value)}
            disabled={programOptions.length === 0}
          >
            <option value="">No program</option>
            {programOptions.map((program) => (
              <option key={program.id} value={program.id}>
                {labelFor(program, [program.degreeType])}
              </option>
            ))}
          </select>
        </AcField>

        <AcField
          label="Academic identifier"
          htmlFor="user-academic-identifier"
          hint="Optional student or staff number, up to 40 characters. Saved in uppercase."
        >
          <input
            id="user-academic-identifier"
            className="ui-input"
            type="text"
            maxLength={40}
            value={academicIdentifier}
            onChange={(event) => setAcademicIdentifier(event.target.value)}
            placeholder="e.g. STU-2026-001"
          />
        </AcField>

        <p className="acadItem__sub" style={{ margin: 0 }}>
          Leave faculty, department and program empty to remove academic placement while optionally keeping the
          identifier.
        </p>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : 'Save academic assignment'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const AdminUserAcademic = ({ token }) => {
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [role, setRole] = useState('');
  const [page, setPage] = useState(1);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [editingUser, setEditingUser] = useState(null);

  const {
    data: refs,
    loading: refsLoading,
    error: refsError,
    reload: reloadRefs,
  } = useAcademicLoad(
    async () => {
      const [faculties, departments, programs] = await Promise.all([
        academicApi.listAcademicUnits(token, 'faculties'),
        academicApi.listAcademicUnits(token, 'departments'),
        academicApi.listAcademicUnits(token, 'programs'),
      ]);
      return {
        faculties: Array.isArray(faculties?.items) ? faculties.items : [],
        departments: Array.isArray(departments?.items) ? departments.items : [],
        programs: Array.isArray(programs?.items) ? programs.items : [],
      };
    },
    [token],
    { initial: { faculties: [], departments: [], programs: [] } },
  );

  const { data, loading, error, reload } = useAcademicLoad(
    () => adminApi.listUsers(token, { search, role, page, per_page: 10 }),
    [token, search, role, page],
    { initial: { items: [], pagination: null } },
  );

  const applySearch = (event) => {
    event.preventDefault();
    setPage(1);
    setSearch(searchInput.trim());
  };

  const faculties = Array.isArray(refs?.faculties) ? refs.faculties : [];
  const departments = Array.isArray(refs?.departments) ? refs.departments : [];
  const programs = Array.isArray(refs?.programs) ? refs.programs : [];
  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Search users" htmlFor="user-academic-search" className="acadField--wide">
          <form onSubmit={applySearch} style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <input
              id="user-academic-search"
              className="ui-input"
              style={{ flex: 1, minWidth: 180 }}
              type="search"
              maxLength={255}
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Name or email..."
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
        <AcField label="Role" htmlFor="user-academic-role">
          <select
            id="user-academic-role"
            className="ui-input"
            value={role}
            onChange={(event) => { setRole(event.target.value); setPage(1); }}
          >
            {ROLE_OPTIONS.map((option) => (
              <option key={option.value} value={option.value}>{option.label}</option>
            ))}
          </select>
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
        Assign students and instructors to a faculty, department or program and maintain their academic
        identifier. Program placement overrides department and faculty placement automatically.
      </p>

      {refsError ? <AcAlert onRetry={reloadRefs}>{refsError}</AcAlert> : null}
      {!refsError && !refsLoading && faculties.length === 0 && departments.length === 0 && programs.length === 0 ? (
        <AcAlert>
          No academic structure exists yet. Create faculties, departments and programs in the Academic structure
          section before assigning users.
        </AcAlert>
      ) : null}

      {loading && items.length === 0 ? <AcLoading label="Loading users..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconUsers />} title="No users found">
          Try adjusting the search text or role filter.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((user) => (
            <article className="acadItem" key={user.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{user.name || 'User'}</h3>
                  <p className="acadItem__sub">
                    {user.email || 'â€”'} Â· {humanize(user.role) || 'User'}
                  </p>
                </div>
                <div className="acadFormActions">
                  <AcBadge tone={user.role === 'admin' ? 'clay' : user.role === 'instructor' ? 'gold' : 'forest'}>
                    {humanize(user.role) || 'User'}
                  </AcBadge>
                  {user.isActive === false ? <AcBadge tone="danger">Inactive</AcBadge> : null}
                  {user.academicIdentifier ? <AcBadge tone="neutral">{user.academicIdentifier}</AcBadge> : null}
                </div>
              </div>

              <ul className="acadMeta">
                <li>Faculty <strong>{user.faculty?.name || 'Not assigned'}</strong></li>
                <li>Department <strong>{user.department?.name || 'Not assigned'}</strong></li>
                <li>Program <strong>{user.program?.name || 'Not assigned'}</strong></li>
                {user.createdAt ? <li>Joined <strong>{formatDateTimeShort(user.createdAt)}</strong></li> : null}
              </ul>

              <div className="acadFormActions">
                <button
                  type="button"
                  className="ui-btn ui-btn--primary ui-btn--sm"
                  onClick={() => { setSuccess(''); setActionError(''); setEditingUser(user); }}
                  disabled={faculties.length === 0 && departments.length === 0 && programs.length === 0}
                >
                  Assign academic placement
                </button>
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {editingUser ? (
        <UserAcademicModal
          key={editingUser.id}
          token={token}
          user={editingUser}
          faculties={faculties}
          departments={departments}
          programs={programs}
          onClose={() => setEditingUser(null)}
          onSaved={(message) => {
            setEditingUser(null);
            setSuccess(message);
            reload();
          }}
        />
      ) : null}
    </div>
  );
};

export default AdminUserAcademic;
