import React from 'react';
import { IconArrowRight, IconClose } from '../ui/Icons';
import './academics.css';

export const SubTabs = ({ tabs = [], active, onSelect, label = 'Academic sections' }) => (
  <div className="acadSubtabs" role="tablist" aria-label={label}>
    {tabs.map((tab) => (
      <button
        key={tab.key}
        type="button"
        role="tab"
        aria-selected={active === tab.key}
        className={`acadSubtab${active === tab.key ? ' is-active' : ''}`}
        onClick={() => onSelect(tab.key)}
      >
        {tab.label}
        {tab.badge !== undefined && tab.badge !== null ? (
          <span className="acadSubtab__badge">{tab.badge}</span>
        ) : null}
      </button>
    ))}
  </div>
);

export const AcAlert = ({ tone = 'error', children, onRetry, retryLabel = 'Try again' }) => {
  if (!children) return null;
  return (
    <div className={`dashAlert${tone === 'success' ? ' dashAlert--success' : ''}`} role={tone === 'success' ? 'status' : 'alert'}>
      <p>{children}</p>
      {onRetry ? (
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onRetry}>
          {retryLabel}
        </button>
      ) : null}
    </div>
  );
};

export const AcLoading = ({ label = 'Loading academic records...' }) => (
  <div className="acadLoading" role="status" aria-live="polite">
    <span className="ui-skeleton acadSkeletonLine" aria-hidden="true" />
    <span className="ui-skeleton acadSkeletonLine" aria-hidden="true" />
    <span>{label}</span>
  </div>
);

export const AcField = ({ label, htmlFor, hint, required = false, children, className = '' }) => (
  <div className={`ui-field acadField ${className}`.trim()}>
    <label htmlFor={htmlFor}>
      {label}
      {required ? ' *' : ''}
    </label>
    {children}
    {hint ? <small className="acadField__hint">{hint}</small> : null}
  </div>
);

export const AcPager = ({ pagination, onPage }) => {
  if (!pagination || Number(pagination.total) <= 0) return null;
  const currentPage = Number(pagination.currentPage || pagination.current_page || 1);
  const lastPage = Number(pagination.lastPage || pagination.last_page || 1);
  return (
    <div className="acadPager">
      <span>
        Showing {pagination.from ?? 0}–{pagination.to ?? 0} of {pagination.total}
      </span>
      <div className="acadPager__actions">
        <button
          type="button"
          className="ui-btn ui-btn--secondary ui-btn--sm"
          disabled={currentPage <= 1}
          onClick={() => onPage(currentPage - 1)}
        >
          Previous
        </button>
        <span>
          Page {currentPage} of {lastPage}
        </span>
        <button
          type="button"
          className="ui-btn ui-btn--secondary ui-btn--sm"
          disabled={currentPage >= lastPage}
          onClick={() => onPage(currentPage + 1)}
        >
          Next <IconArrowRight />
        </button>
      </div>
    </div>
  );
};

export const AcEmpty = ({ title, children, icon = null, action = null }) => (
  <div className="ui-state ui-empty acadEmpty">
    {icon ? <span className="ui-empty__icon" aria-hidden="true">{icon}</span> : null}
    <strong className="ui-empty__title">{title}</strong>
    {children ? <p>{children}</p> : null}
    {action}
  </div>
);

export const AcBadge = ({ tone = 'neutral', children }) => {
  const cls = tone === 'forest' ? '' : tone === 'clay' ? ' ui-badge--clay' : tone === 'gold' ? ' ui-badge--gold' : tone === 'danger' ? ' ui-badge--danger' : ' ui-badge--neutral';
  return <span className={`ui-badge${cls}`}>{children}</span>;
};

export const AcModal = ({ open, title, onClose, children, footer = null }) => {
  if (!open) return null;
  return (
    <div className="acadModalBackdrop" role="presentation" onMouseDown={(event) => {
      if (event.target === event.currentTarget) onClose?.();
    }}>
      <div className="acadModal" role="dialog" aria-modal="true" aria-label={title}>
        <header className="acadModal__head">
          <h3>{title}</h3>
          <button type="button" className="ui-btn ui-btn--ghost ui-btn--icon ui-btn--sm" onClick={onClose} aria-label="Close dialog">
            <IconClose />
          </button>
        </header>
        <div className="acadModal__body">{children}</div>
        {footer ? <footer className="acadModal__foot">{footer}</footer> : null}
      </div>
    </div>
  );
};
