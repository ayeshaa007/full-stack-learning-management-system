import React from 'react';
import { formatStatus } from '../../utils/status';

export const StatusBadge = ({ status }) => (
  <span className={`badge badge-${String(status || 'unknown').toLowerCase()}`}>
    {formatStatus(status)}
  </span>
);

export const Feedback = ({ error, success }) => (
  <>
    {error ? (
      <div className="adminFeedback error" role="alert">
        {error}
      </div>
    ) : null}
    {success ? (
      <div className="adminFeedback success" role="status">
        {success}
      </div>
    ) : null}
  </>
);

export const LoadingState = ({ label = 'Loading...' }) => (
  <div className="adminState" role="status" aria-live="polite">
    {label}
  </div>
);

export const EmptyState = ({ children }) => (
  <div className="adminState">{children}</div>
);

export const Pagination = ({ pagination, onPageChange, busy = false }) => {
  if (!pagination || !pagination.total) return null;

  const currentPage = Number(pagination.currentPage || 1);
  const lastPage = Number(pagination.lastPage || 1);

  return (
    <div className="paginationBar">
      <span>
        Showing {pagination.from ?? 0}–{pagination.to ?? 0} of {pagination.total}
      </span>
      <div className="paginationActions">
        <button
          type="button"
          className="secondaryBtn"
          disabled={busy || currentPage <= 1}
          onClick={() => onPageChange(currentPage - 1)}
        >
          Previous
        </button>
        <span className="paginationPage">
          Page {currentPage} of {lastPage}
        </span>
        <button
          type="button"
          className="secondaryBtn"
          disabled={busy || currentPage >= lastPage}
          onClick={() => onPageChange(currentPage + 1)}
        >
          Next
        </button>
      </div>
    </div>
  );
};
