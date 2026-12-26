import React, { useEffect, useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { SectionCard } from '../../ui/DashboardBits';
import { IconChart } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcLoading,
  AcPager,
  SubTabs,
} from '../../Academics/academicUi';
import { REPORT_TYPES, reportTypeLabel } from '../../Academics/academicHelpers';
import { useAcademicLoad } from '../../Academics/useAcademicLoad';

const PAGE_SIZE = 20;

const normalizeRow = (row) => {
  if (Array.isArray(row)) return row;
  if (row && typeof row === 'object') return Object.values(row);
  return [row];
};

const AdminReports = ({ token }) => {
  const [type, setType] = useState(REPORT_TYPES[0]?.key || 'enrollments');
  const [page, setPage] = useState(1);
  const [exporting, setExporting] = useState(false);
  const [exportError, setExportError] = useState('');
  const [exportSuccess, setExportSuccess] = useState('');

  const { data: report, loading, error, reload } = useAcademicLoad(
    () => academicApi.getReport(token, type),
    [token, type],
    { initial: null },
  );

  useEffect(() => {
    setPage(1);
    setExportError('');
    setExportSuccess('');
  }, [type]);

  const tabs = REPORT_TYPES.map((item) => ({ key: item.key, label: item.label }));
  const headers = Array.isArray(report?.headers) ? report.headers : [];
  const rows = Array.isArray(report?.rows) ? report.rows.map(normalizeRow) : [];
  const total = rows.length;
  const lastPage = Math.max(1, Math.ceil(total / PAGE_SIZE));
  const safePage = Math.min(page, lastPage);
  const startIndex = (safePage - 1) * PAGE_SIZE;
  const pageRows = rows.slice(startIndex, startIndex + PAGE_SIZE);

  const pagination = total > 0
    ? {
        currentPage: safePage,
        lastPage,
        total,
        from: startIndex + 1,
        to: Math.min(total, startIndex + PAGE_SIZE),
      }
    : null;

  const handleExport = async () => {
    if (exporting) return;
    setExportError('');
    setExportSuccess('');
    setExporting(true);
    try {
      await academicApi.exportReport(token, type);
      setExportSuccess(
        `${reportTypeLabel(type)} report downloaded as academic-${type}.csv.`,
      );
    } catch (err) {
      setExportError(getApiErrorMessage(err, 'Unable to export the report.'));
    } finally {
      setExporting(false);
    }
  };

  return (
    <div className="acadSection">
      <SubTabs tabs={tabs} active={type} onSelect={setType} label="Academic report types" />

      {exportSuccess ? <AcAlert tone="success">{exportSuccess}</AcAlert> : null}
      {exportError ? <AcAlert>{exportError}</AcAlert> : null}

      <div className="acadToolbar">
        <div style={{ flex: 1, minWidth: 200 }}>
          <strong>{reportTypeLabel(type)} report</strong>
          <p className="acadItem__sub" style={{ margin: '2px 0 0' }}>
            Generated live from the database with real enrollment, grade, attendance and assessment records.
            Download the CSV for offline analysis or archiving.
          </p>
        </div>
        <div className="acadToolbar__actions">
          <AcBadge tone="neutral">{total} row{total === 1 ? '' : 's'}</AcBadge>
          <button
            type="button"
            className="ui-btn ui-btn--secondary ui-btn--sm"
            onClick={reload}
            disabled={loading}
          >
            {loading ? 'Refreshing...' : 'Refresh'}
          </button>
          <button
            type="button"
            className="ui-btn ui-btn--primary ui-btn--sm"
            onClick={handleExport}
            disabled={exporting || loading}
          >
            {exporting ? 'Preparing CSV...' : 'Download CSV'}
          </button>
        </div>
      </div>

      {loading && !report ? <AcLoading label={`Loading ${reportTypeLabel(type).toLowerCase()} report...`} /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && report && total === 0 ? (
        <AcEmpty icon={<IconChart />} title="No rows in this report yet">
          Records will appear here once students enroll, grades are finalized, attendance is marked or
          assessments are attempted.
        </AcEmpty>
      ) : null}

      {report && total > 0 ? (
        <SectionCard
          title={`${reportTypeLabel(type)} records`}
          subtitle={report.filename ? `CSV file: ${report.filename}` : 'Live report table'}
        >
          <div className="acadTableWrap">
            <table className="acadTable">
              <thead>
                <tr>
                  {headers.map((header, index) => (
                    <th key={`${header}-${index}`}>{header}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {pageRows.map((row, rowIndex) => (
                  <tr key={`row-${startIndex + rowIndex}`}>
                    {headers.map((header, cellIndex) => {
                      const value = row[cellIndex];
                      const text = value === null || value === undefined || value === '' ? '-' : String(value);
                      return <td key={`${header}-${cellIndex}`}>{text}</td>;
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </SectionCard>
      ) : null}

      <AcPager pagination={pagination} onPage={(next) => setPage(next)} />
    </div>
  );
};

export default AdminReports;
