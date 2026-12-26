import React, { useEffect, useMemo, useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { IconShield } from '../../ui/Icons';
import { AcAlert, AcBadge, AcEmpty, AcLoading } from '../../Academics/academicUi';
import {
  changedPermissions,
  humanize,
  setPermissionValue,
} from '../../Academics/academicHelpers';
import { useAcademicLoad } from '../../Academics/useAcademicLoad';

const ROLE_ORDER = ['student', 'instructor', 'admin'];
const ROLE_LABELS = {
  student: 'Students',
  instructor: 'Instructors',
  admin: 'Administrators',
};

const AdminPermissions = ({ token }) => {
  const [draft, setDraft] = useState(null);
  const [saving, setSaving] = useState(false);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');

  const { data, setData, loading, error, reload } = useAcademicLoad(
    async () => {
      const matrix = await academicApi.getPermissions(token);
      return matrix || { roles: {} };
    },
    [token],
    { initial: null },
  );

  useEffect(() => {
    if (data) setDraft(data);
  }, [data]);

  const changes = useMemo(() => changedPermissions(data, draft), [data, draft]);
  const roles = useMemo(() => {
    const keys = Object.keys(draft?.roles || {});
    return [
      ...ROLE_ORDER.filter((role) => keys.includes(role)),
      ...keys.filter((role) => !ROLE_ORDER.includes(role)),
    ];
  }, [draft]);

  const handleToggle = (role, permission, allowed) => {
    setDraft((current) => setPermissionValue(current, role, permission, allowed));
    setSuccess('');
    setActionError('');
  };

  const handleSave = async () => {
    if (saving || changes.length === 0) return;
    setSaving(true);
    setSuccess('');
    setActionError('');
    try {
      const updated = await academicApi.updatePermissions(token, changes);
      const next = updated || { roles: {} };
      setDraft(next);
      setData(next);
      setSuccess(
        `${changes.length} permission change${changes.length === 1 ? '' : 's'} saved successfully.`,
      );
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to update the permissions.'));
    } finally {
      setSaving(false);
    }
  };

  const handleReset = () => {
    setDraft(data);
    setSuccess('');
    setActionError('');
  };

  if (loading && !draft) return <AcLoading label="Loading role permissions..." />;
  if (error && !draft) {
    return (
      <div className="acadSection">
        <AcAlert onRetry={reload}>{error}</AcAlert>
      </div>
    );
  }

  const totalPermissions = roles.reduce(
    (sum, role) => sum + (Array.isArray(draft?.roles?.[role]) ? draft.roles[role].length : 0),
    0,
  );

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      <div className="acadToolbar">
        <div style={{ flex: 1, minWidth: 220 }}>
          <strong>Role permission matrix</strong>
          <p className="acadItem__sub" style={{ margin: '2px 0 0' }}>
            Control what students, instructors and administrators can do across the LMS. Protected permissions
            are permanently locked to prevent administrators from losing access to permission management.
          </p>
        </div>
        <div className="acadToolbar__actions">
          <AcBadge tone={changes.length > 0 ? 'gold' : 'neutral'}>
            {changes.length > 0
              ? `${changes.length} unsaved change${changes.length === 1 ? '' : 's'}`
              : 'No unsaved changes'}
          </AcBadge>
          <button
            type="button"
            className="ui-btn ui-btn--secondary ui-btn--sm"
            onClick={handleReset}
            disabled={saving || changes.length === 0}
          >
            Discard changes
          </button>
          <button
            type="button"
            className="ui-btn ui-btn--primary ui-btn--sm"
            onClick={handleSave}
            disabled={saving || changes.length === 0}
          >
            {saving ? 'Saving...' : 'Save permissions'}
          </button>
          <button
            type="button"
            className="ui-btn ui-btn--ghost ui-btn--sm"
            onClick={reload}
            disabled={loading || saving}
          >
            {loading ? 'Refreshing...' : 'Refresh'}
          </button>
        </div>
      </div>

      {totalPermissions === 0 ? (
        <AcEmpty icon={<IconShield />} title="No permissions configured">
          Permission definitions will appear here once the backend permission catalog is available.
        </AcEmpty>
      ) : null}

      {roles.length > 0 ? (
        <div className="acadStack">
          {roles.map((role) => {
            const rows = Array.isArray(draft?.roles?.[role]) ? draft.roles[role] : [];
            const enabled = rows.filter((row) => row.allowed).length;
            return (
              <article className="acadItem" key={role}>
                <div className="acadItem__head">
                  <div>
                    <h3>{ROLE_LABELS[role] || humanize(role) || role}</h3>
                    <p className="acadItem__sub">
                      {enabled} of {rows.length} permission{rows.length === 1 ? '' : 's'} enabled
                    </p>
                  </div>
                  <AcBadge tone={role === 'admin' ? 'clay' : role === 'instructor' ? 'gold' : 'forest'}>
                    {humanize(role) || role}
                  </AcBadge>
                </div>

                <div className="acadTableWrap">
                  <table className="acadTable">
                    <thead>
                      <tr>
                        <th>Permission</th>
                        <th>Key</th>
                        <th>Allowed</th>
                        <th>Status</th>
                      </tr>
                    </thead>
                    <tbody>
                      {rows.map((row) => (
                        <tr key={`${role}-${row.permission}`}>
                          <td>
                            <strong>{humanize(row.permission) || row.permission}</strong>
                          </td>
                          <td>
                            <code>{row.permission}</code>
                          </td>
                          <td>
                            <label className="acadCheckbox" style={{ margin: 0 }}>
                              <input
                                type="checkbox"
                                checked={Boolean(row.allowed)}
                                disabled={!row.editable || saving}
                                onChange={(changeEvent) => handleToggle(
                                  role,
                                  row.permission,
                                  changeEvent.target.checked,
                                )}
                                aria-label={`${humanize(row.permission) || row.permission} for ${ROLE_LABELS[role] || role}`}
                              />
                              {row.allowed ? 'Allowed' : 'Denied'}
                            </label>
                          </td>
                          <td>
                            {row.editable ? (
                              <AcBadge tone="forest">Editable</AcBadge>
                            ) : (
                              <AcBadge tone="clay">Protected</AcBadge>
                            )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </article>
            );
          })}
        </div>
      ) : null}
    </div>
  );
};

export default AdminPermissions;
