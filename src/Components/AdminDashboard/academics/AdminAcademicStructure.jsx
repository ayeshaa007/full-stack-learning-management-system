import React, { useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { IconBuilding, IconPlus } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcModal,
  SubTabs,
} from '../../Academics/academicUi';
import {
  ACADEMIC_RESOURCES,
  DEGREE_TYPES,
  academicUnitDefaults,
  academicUnitFormFromItem,
  academicUnitPayload,
  formatDate,
  formatDateTimeShort,
  humanize,
} from '../../Academics/academicHelpers';
import { useAcademicLoad } from '../../Academics/useAcademicLoad';

const RESOURCE_META = {
  faculties: {
    singular: 'Faculty',
    hint: 'Top-level academic divisions that group departments and programs.',
    codeMax: 16,
  },
  departments: {
    singular: 'Department',
    hint: 'Departments belong to a faculty and group degree programs and courses.',
    codeMax: 16,
  },
  programs: {
    singular: 'Program',
    hint: 'Degree pathways belong to a department and can receive allocated courses.',
    codeMax: 24,
  },
  sessions: {
    singular: 'Academic session',
    hint: 'Academic years with start and end dates; semesters are organised inside sessions.',
  },
  semesters: {
    singular: 'Semester',
    hint: 'Teaching periods inside an academic session used to place courses and calendars.',
  },
};

const SESSION_STATUSES = ['active', 'upcoming', 'completed'];

const AcademicUnitEditorModal = ({ token, resource, item, units, onClose, onSaved }) => {
  const editing = Boolean(item);
  const meta = RESOURCE_META[resource] || { singular: 'Unit' };
  const [form, setForm] = useState(() => (
    editing ? academicUnitFormFromItem(resource, item) : academicUnitDefaults(resource)
  ));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const faculties = Array.isArray(units?.faculties?.items) ? units.faculties.items : [];
  const departments = Array.isArray(units?.departments?.items) ? units.departments.items : [];
  const sessions = Array.isArray(units?.sessions?.items) ? units.sessions.items : [];

  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  const hasCode = ['faculties', 'departments', 'programs'].includes(resource);

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');

    const name = String(form.name || '').trim();
    if (!name) {
      setError(`${meta.singular} name is required.`);
      return;
    }

    if (hasCode) {
      const code = String(form.code || '').trim();
      if (!code) {
        setError(`${meta.singular} code is required.`);
        return;
      }
      if (!/^[A-Za-z0-9_-]+$/.test(code)) {
        setError('Code may contain only letters, numbers, hyphens and underscores.');
        return;
      }
      if (code.length > meta.codeMax) {
        setError(`Code must be ${meta.codeMax} characters or fewer.`);
        return;
      }
    }

    if (resource === 'departments' && !form.faculty_id) {
      setError('Select the faculty this department belongs to.');
      return;
    }
    if (resource === 'programs') {
      if (!form.department_id) {
        setError('Select the department this program belongs to.');
        return;
      }
      if (form.duration_years !== '' && form.duration_years !== null && form.duration_years !== undefined) {
        const years = Number(form.duration_years);
        if (!Number.isInteger(years) || years < 1 || years > 10) {
          setError('Duration must be a whole number between 1 and 10 years.');
          return;
        }
      }
    }
    if (resource === 'semesters') {
      if (!form.academic_session_id) {
        setError('Select the academic session this semester belongs to.');
        return;
      }
      const sequence = Number(form.sequence);
      if (!Number.isInteger(sequence) || sequence < 1 || sequence > 10) {
        setError('Sequence must be a whole number between 1 and 10.');
        return;
      }
    }
    if (resource === 'sessions' || resource === 'semesters') {
      if (!form.starts_on || !form.ends_on) {
        setError('Start date and end date are required.');
        return;
      }
      if (form.ends_on <= form.starts_on) {
        setError('End date must be after the start date.');
        return;
      }
    }

    setSaving(true);
    try {
      const payload = academicUnitPayload(resource, form);
      if (editing) {
        await academicApi.updateAcademicUnit(token, resource, item.id, payload);
      } else {
        await academicApi.createAcademicUnit(token, resource, payload);
      }
      onSaved(editing ? `${meta.singular} updated successfully.` : `${meta.singular} created successfully.`);
    } catch (err) {
      setError(getApiErrorMessage(err, `Unable to save the ${meta.singular.toLowerCase()}.`));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={editing ? `Edit ${meta.singular.toLowerCase()}` : `New ${meta.singular.toLowerCase()}`} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}

        {resource === 'departments' ? (
          <AcField label="Faculty" htmlFor="unit-editor-faculty" required>
            <select
              id="unit-editor-faculty"
              className="ui-input"
              value={form.faculty_id}
              onChange={(event) => update('faculty_id', event.target.value)}
              required
            >
              <option value="">Select a faculty</option>
              {faculties.map((faculty) => (
                <option key={faculty.id} value={faculty.id}>
                  {[faculty.code, faculty.name].filter(Boolean).join(' Â· ')}
                </option>
              ))}
            </select>
          </AcField>
        ) : null}

        {resource === 'programs' ? (
          <AcField label="Department" htmlFor="unit-editor-department" required>
            <select
              id="unit-editor-department"
              className="ui-input"
              value={form.department_id}
              onChange={(event) => update('department_id', event.target.value)}
              required
            >
              <option value="">Select a department</option>
              {departments.map((department) => (
                <option key={department.id} value={department.id}>
                  {[
                    department.faculty?.code || department.faculty?.name,
                    department.code,
                    department.name,
                  ].filter(Boolean).join(' Â· ')}
                </option>
              ))}
            </select>
          </AcField>
        ) : null}

        {resource === 'semesters' ? (
          <AcField label="Academic session" htmlFor="unit-editor-session" required>
            <select
              id="unit-editor-session"
              className="ui-input"
              value={form.academic_session_id}
              onChange={(event) => update('academic_session_id', event.target.value)}
              required
            >
              <option value="">Select an academic session</option>
              {sessions.map((session) => (
                <option key={session.id} value={session.id}>
                  {session.name}
                  {session.startsOn && session.endsOn ? ` (${session.startsOn} â€“ ${session.endsOn})` : ''}
                </option>
              ))}
            </select>
          </AcField>
        ) : null}

        <div className={hasCode ? 'acadFormGrid' : 'acadForm'}>
          <AcField label="Name" htmlFor="unit-editor-name" required>
            <input
              id="unit-editor-name"
              className="ui-input"
              type="text"
              maxLength={resource === 'sessions' || resource === 'semesters' ? 60 : 255}
              value={form.name}
              onChange={(event) => update('name', event.target.value)}
              required
            />
          </AcField>
          {hasCode ? (
            <AcField
              label="Code"
              htmlFor="unit-editor-code"
              required
              hint={`Letters, numbers, hyphens and underscores (max ${meta.codeMax}).`}
            >
              <input
                id="unit-editor-code"
                className="ui-input"
                type="text"
                maxLength={meta.codeMax}
                value={form.code}
                onChange={(event) => update('code', event.target.value)}
                required
              />
            </AcField>
          ) : null}
        </div>

        {hasCode ? (
          <AcField label="Description" htmlFor="unit-editor-description" hint="Optional summary shown to administrators.">
            <textarea
              id="unit-editor-description"
              className="ui-input"
              rows={3}
              maxLength={5000}
              value={form.description || ''}
              onChange={(event) => update('description', event.target.value)}
            />
          </AcField>
        ) : null}

        {resource === 'programs' ? (
          <div className="acadFormGrid">
            <AcField label="Degree type" htmlFor="unit-editor-degree" required>
              <select
                id="unit-editor-degree"
                className="ui-input"
                value={form.degree_type}
                onChange={(event) => update('degree_type', event.target.value)}
                required
              >
                {DEGREE_TYPES.map((degree) => (
                  <option key={degree} value={degree}>{degree}</option>
                ))}
              </select>
            </AcField>
            <AcField label="Duration (years)" htmlFor="unit-editor-duration" hint="Optional, between 1 and 10 years.">
              <input
                id="unit-editor-duration"
                className="ui-input"
                type="number"
                min="1"
                max="10"
                step="1"
                value={form.duration_years}
                onChange={(event) => update('duration_years', event.target.value)}
              />
            </AcField>
          </div>
        ) : null}

        {resource === 'sessions' ? (
          <div className="acadFormGrid acadFormGrid--three">
            <AcField label="Starts on" htmlFor="unit-editor-starts" required>
              <input
                id="unit-editor-starts"
                className="ui-input"
                type="date"
                value={form.starts_on}
                onChange={(event) => update('starts_on', event.target.value)}
                required
              />
            </AcField>
            <AcField label="Ends on" htmlFor="unit-editor-ends" required hint="Must be after the start date.">
              <input
                id="unit-editor-ends"
                className="ui-input"
                type="date"
                value={form.ends_on}
                onChange={(event) => update('ends_on', event.target.value)}
                required
              />
            </AcField>
            <AcField label="Status" htmlFor="unit-editor-status">
              <select
                id="unit-editor-status"
                className="ui-input"
                value={form.status}
                onChange={(event) => update('status', event.target.value)}
              >
                {SESSION_STATUSES.map((status) => (
                  <option key={status} value={status}>{humanize(status)}</option>
                ))}
              </select>
            </AcField>
          </div>
        ) : null}

        {resource === 'semesters' ? (
          <div className="acadFormGrid acadFormGrid--three">
            <AcField label="Sequence" htmlFor="unit-editor-sequence" required hint="Order within the session (1â€“10).">
              <input
                id="unit-editor-sequence"
                className="ui-input"
                type="number"
                min="1"
                max="10"
                step="1"
                value={form.sequence}
                onChange={(event) => update('sequence', event.target.value)}
                required
              />
            </AcField>
            <AcField label="Starts on" htmlFor="unit-editor-starts" required>
              <input
                id="unit-editor-starts"
                className="ui-input"
                type="date"
                value={form.starts_on}
                onChange={(event) => update('starts_on', event.target.value)}
                required
              />
            </AcField>
            <AcField label="Ends on" htmlFor="unit-editor-ends" required hint="Must be after the start date.">
              <input
                id="unit-editor-ends"
                className="ui-input"
                type="date"
                value={form.ends_on}
                onChange={(event) => update('ends_on', event.target.value)}
                required
              />
            </AcField>
          </div>
        ) : null}

        {resource === 'sessions' || resource === 'semesters' ? (
          <label className="acadCheckbox">
            <input
              type="checkbox"
              checked={Boolean(form.is_current)}
              onChange={(event) => update('is_current', event.target.checked)}
            />
            Mark as the current {resource === 'sessions' ? 'academic session' : 'semester'}
          </label>
        ) : null}

        {editing && item?.createdAt ? (
          <p className="acadItem__sub" style={{ margin: 0 }}>
            Created {formatDateTimeShort(item.createdAt)}
          </p>
        ) : null}

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : editing ? 'Save changes' : `Create ${meta.singular.toLowerCase()}`}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const renderUnitSummary = (resource, item) => {
  if (resource === 'faculties') {
    return `${Number(item.departmentsCount) || 0} department${Number(item.departmentsCount) === 1 ? '' : 's'}`;
  }
  if (resource === 'departments') {
    return `${item.faculty?.name || 'Faculty'} Â· ${Number(item.programsCount) || 0} program${Number(item.programsCount) === 1 ? '' : 's'}`;
  }
  if (resource === 'programs') {
    return [
      item.department?.name || 'Department',
      item.department?.faculty?.name,
      item.degreeType,
      item.durationYears ? `${item.durationYears} yr${item.durationYears === 1 ? '' : 's'}` : null,
      `${Number(item.coursesCount) || 0} course${Number(item.coursesCount) === 1 ? '' : 's'}`,
    ].filter(Boolean).join(' Â· ');
  }
  if (resource === 'sessions') {
    return [
      `${formatDate(item.startsOn) || 'â€”'} â€“ ${formatDate(item.endsOn) || 'â€”'}`,
      `${Number(item.semestersCount) || 0} semester${Number(item.semestersCount) === 1 ? '' : 's'}`,
    ].join(' Â· ');
  }
  if (resource === 'semesters') {
    return [
      item.academicSession?.name || 'Academic session',
      `Sequence ${item.sequence ?? 1}`,
      `${formatDate(item.startsOn) || 'â€”'} â€“ ${formatDate(item.endsOn) || 'â€”'}`,
    ].join(' Â· ');
  }
  return '';
};

const AdminAcademicStructure = ({ token }) => {
  const [activeResource, setActiveResource] = useState('faculties');
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [editor, setEditor] = useState(null);

  const { data: units, loading, error, reload } = useAcademicLoad(
    async () => {
      const entries = await Promise.all(
        ACADEMIC_RESOURCES.map(async (resource) => [
          resource.key,
          await academicApi.listAcademicUnits(token, resource.key),
        ]),
      );
      return Object.fromEntries(entries);
    },
    [token],
    { initial: null },
  );

  const activeMeta = RESOURCE_META[activeResource] || { singular: 'Unit' };
  const current = units?.[activeResource];
  const items = Array.isArray(current?.items) ? current.items : [];
  const institution = current?.institution || null;

  const tabs = ACADEMIC_RESOURCES.map((resource) => ({
    key: resource.key,
    label: resource.label,
    badge: units?.[resource.key] ? (Array.isArray(units[resource.key].items) ? units[resource.key].items.length : 0) : undefined,
  }));

  const handleDelete = async (item) => {
    if (busyId) return;
    if (!window.confirm(
      `Delete ${activeMeta.singular.toLowerCase()} "${item.name}"? This is only possible when no other records reference it.`,
    )) return;
    setBusyId(item.id);
    setSuccess('');
    setActionError('');
    try {
      await academicApi.deleteAcademicUnit(token, activeResource, item.id);
      setSuccess(`${activeMeta.singular} deleted successfully.`);
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, `Unable to delete the ${activeMeta.singular.toLowerCase()}.`));
    } finally {
      setBusyId(null);
    }
  };

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <SubTabs
        tabs={tabs}
        active={activeResource}
        onSelect={(key) => {
          setActiveResource(key);
          setSuccess('');
          setActionError('');
        }}
        label="Academic structure resources"
      />

      <div className="acadToolbar">
        <div style={{ flex: 1, minWidth: 220 }}>
          <strong>
            {ACADEMIC_RESOURCES.find((resource) => resource.key === activeResource)?.label || 'Academic structure'}
            {institution?.name ? ` Â· ${institution.name}` : ''}
          </strong>
          <p className="acadItem__sub" style={{ margin: '2px 0 0' }}>{activeMeta.hint}</p>
        </div>
        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--primary ui-btn--sm"
            onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'create' }); }}
            disabled={!units}
          >
            <IconPlus /> New {activeMeta.singular.toLowerCase()}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>
            {loading ? 'Refreshing...' : 'Refresh'}
          </button>
        </div>
      </div>

      {loading && !units ? <AcLoading label="Loading academic structure..." /> : null}
      {!units && error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}
      {units && error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {units && !error && items.length === 0 ? (
        <AcEmpty icon={<IconBuilding />} title={`No ${activeMeta.singular.toLowerCase()}s configured yet`}>
          Create the first {activeMeta.singular.toLowerCase()} to build the academic structure.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((item) => {
            const isCurrent = Boolean(item.isCurrent);
            const status = item.status;
            return (
              <article className="acadItem" key={item.id}>
                <div className="acadItem__head">
                  <div>
                    <h3>
                      {item.name || activeMeta.singular}
                      {item.code ? <span className="acadItem__sub"> Â· {item.code}</span> : null}
                    </h3>
                    <p className="acadItem__sub">{renderUnitSummary(activeResource, item)}</p>
                  </div>
                  <div className="acadFormActions">
                    {status ? (
                      <AcBadge tone={status === 'active' ? 'forest' : status === 'upcoming' ? 'gold' : 'neutral'}>
                        {humanize(status)}
                      </AcBadge>
                    ) : null}
                    {resourceHasCurrent(activeResource) && isCurrent ? <AcBadge tone="clay">Current</AcBadge> : null}
                    {item.createdAt ? (
                      <span className="acadItem__sub">Created {formatDateTimeShort(item.createdAt)}</span>
                    ) : null}
                  </div>
                </div>

                {item.description ? (
                  <p className="acadItem__sub" style={{ whiteSpace: 'pre-wrap' }}>{item.description}</p>
                ) : null}

                {activeResource === 'sessions' && Array.isArray(item.semesters) && item.semesters.length > 0 ? (
                  <ul className="acadMeta">
                    {item.semesters.map((semester) => (
                      <li key={semester.id}>
                        {semester.name} <strong>{formatDate(semester.startsOn)} â€“ {formatDate(semester.endsOn)}</strong>
                      </li>
                    ))}
                  </ul>
                ) : null}

                <div className="acadFormActions">
                  <button
                    type="button"
                    className="ui-btn ui-btn--secondary ui-btn--sm"
                    onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'edit', item }); }}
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
            );
          })}
        </div>
      ) : null}

      {editor ? (
        <AcademicUnitEditorModal
          key={`${editor.mode}-${editor.item?.id || 'new'}-${activeResource}`}
          token={token}
          resource={activeResource}
          item={editor.item}
          units={units}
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

const resourceHasCurrent = (resource) => resource === 'sessions' || resource === 'semesters';

export default AdminAcademicStructure;
