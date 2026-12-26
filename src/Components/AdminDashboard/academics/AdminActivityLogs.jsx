import React, { useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { IconClock, IconSearch } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcPager,
} from '../../Academics/academicUi';
import { formatDateTimeShort, humanize } from '../../Academics/academicHelpers';
import { useAcademicLoad } from '../../Academics/useAcademicLoad';

const EMPTY_FILTERS = {
  action: '',
  user: '',
  subject_type: '',
  from: '',
  to: '',
};

const AdminActivityLogs = ({ token }) => {
  const [draft, setDraft] = useState(EMPTY_FILTERS);
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listActivityLogs(token, {
      action: filters.action,
      user: filters.user,
      subject_type: filters.subject_type,
      from: filters.from,
      to: filters.to,
      search,
      page,
      per_page: 15,
    }),
    [token, filters, search, page],
    { initial: { items: [], pagination: null } },
  );

  const updateDraft = (key, value) => setDraft((current) => ({ ...current, [key]: value }));

  const applyFilters = (submitEvent) => {
    submitEvent.preventDefault();
    setPage(1);
    setFilters({
      action: draft.action.trim(),
      user: draft.user.trim(),
      subject_type: draft.subject_type.trim(),
      from: draft.from,
      to: draft.to,
    });
    setSearch(searchInput.trim());
  };

  const clearFilters = () => {
    setDraft(EMPTY_FILTERS);
    setFilters(EMPTY_FILTERS);
    setSearchInput('');
    setSearch('');
    setPage(1);
  };

  const hasFilters = Boolean(
    filters.action ||
    filters.user ||
    filters.subject_type ||
    filters.from ||
    filters.to ||
    search,
  );

  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      <form className="acadToolbar" onSubmit={applyFilters}>
        <AcField label="Search activity" htmlFor="activity-search" className="acadField--wide">
          <input
            id="activity-search"
            className="ui-input"
            type="search"
            maxLength={100}
            value={searchInput}
            onChange={(changeEvent) => setSearchInput(changeEvent.target.value)}
            placeholder="Description, action or subject ID..."
          />
        </AcField>

        <AcField label="Action" htmlFor="activity-action">
          <input
            id="activity-action"
            className="ui-input"
            type="text"
            maxLength={100}
            value={draft.action}
            onChange={(changeEvent) => updateDraft('action', changeEvent.target.value)}
            placeholder="e.g. enrollment"
          />
        </AcField>

        <AcField label="User" htmlFor="activity-user" hint="User public ID or numeric ID.">
          <input
            id="activity-user"
            className="ui-input"
            type="text"
            maxLength={64}
            value={draft.user}
            onChange={(changeEvent) => updateDraft('user', changeEvent.target.value)}
            placeholder="User ID"
          />
        </AcField>

        <AcField label="Subject type" htmlFor="activity-subject">
          <input
            id="activity-subject"
            className="ui-input"
            type="text"
            maxLength={120}
            value={draft.subject_type}
            onChange={(changeEvent) => updateDraft('subject_type', changeEvent.target.value)}
            placeholder="e.g. Course"
          />
        </AcField>

        <AcField label="From" htmlFor="activity-from">
          <input
            id="activity-from"
            className="ui-input"
            type="date"
            value={draft.from}
            onChange={(changeEvent) => updateDraft('from', changeEvent.target.value)}
          />
        </AcField>

        <AcField label="To" htmlFor="activity-to">
          <input
            id="activity-to"
            className="ui-input"
            type="date"
            value={draft.to}
            onChange={(changeEvent) => updateDraft('to', changeEvent.target.value)}
          />
        </AcField>

        <div className="acadToolbar__actions">
          <button type="submit" className="ui-btn ui-btn--primary ui-btn--sm">
            <IconSearch /> Apply
          </button>
          {hasFilters ? (
            <button type="button" className="ui-btn ui-btn--ghost ui-btn--sm" onClick={clearFilters}>
              Clear
            </button>
          ) : null}
          <button
            type="button"
            className="ui-btn ui-btn--secondary ui-btn--sm"
            onClick={reload}
            disabled={loading}
          >
            {loading ? 'Refreshing...' : 'Refresh'}
          </button>
        </div>
      </form>

      <p className="acadItem__sub" style={{ margin: 0 }}>
        An audit trail of administrative and academic actions recorded by the server, including who acted,
        what changed, the affected record and request metadata.
      </p>

      {loading && items.length === 0 ? <AcLoading label="Loading activity logs..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconClock />} title="No activity logs found">
          {hasFilters
            ? 'No recorded actions match the current filters. Try widening the date range or clearing filters.'
            : 'Actions performed by administrators, instructors and students will appear here.'}
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadStack">
          {items.map((log) => (
            <article className="acadItem" key={log.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{humanize(log.action) || log.action || 'Activity'}</h3>
                  <p className="acadItem__sub">
                    {log.user?.name || 'System'} Â· {log.user?.email || 'Unknown user'}
                    {log.createdAt ? ` Â· ${formatDateTimeShort(log.createdAt)}` : ''}
                  </p>
                </div>
                <div className="acadFormActions">
                  {log.user?.role ? <AcBadge tone="gold">{humanize(log.user.role)}</AcBadge> : null}
                  {log.subjectType ? <AcBadge tone="forest">{log.subjectType}</AcBadge> : null}
                </div>
              </div>

              {log.description ? (
                <p style={{ margin: '6px 0 0' }}>{log.description}</p>
              ) : null}

              <ul className="acadMeta">
                <li>Action <strong>{log.action || 'â€”'}</strong></li>
                <li>Subject ID <strong>{log.subjectPublicId || 'â€”'}</strong></li>
                <li>IP address <strong>{log.ipAddress || 'â€”'}</strong></li>
                {log.user?.id ? <li>User ID <strong>{log.user.id}</strong></li> : null}
              </ul>

              {log.metadata && Object.keys(log.metadata).length > 0 ? (
                <details>
                  <summary className="acadItem__sub" style={{ cursor: 'pointer' }}>
                    View metadata
                  </summary>
                  <pre
                    className="acadItem__sub"
                    style={{ whiteSpace: 'pre-wrap', overflowX: 'auto', margin: '6px 0 0' }}
                  >
                    {JSON.stringify(log.metadata, null, 2)}
                  </pre>
                </details>
              ) : null}
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />
    </div>
  );
};

export default AdminActivityLogs;
