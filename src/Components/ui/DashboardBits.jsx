import React from 'react';
import './dashboard.css';

export const StatCard = ({ label, value, hint, icon, tone = 'forest' }) => (
  <article className={`dashStat dashStat--${tone}`}>
    <div className="dashStat__top">
      <p>{label}</p>
      {icon ? <span className="dashStat__icon" aria-hidden="true">{icon}</span> : null}
    </div>
    <strong className="dashStat__value">{value}</strong>
    {hint ? <small className="dashStat__hint">{hint}</small> : null}
  </article>
);

export const SectionCard = ({ title, subtitle, action = null, children, className = '' }) => (
  <section className={`dashCard ${className}`.trim()}>
    {(title || action) ? (
      <div className="dashCard__head">
        <div>
          {title ? <h2>{title}</h2> : null}
          {subtitle ? <p className="dashCard__hint">{subtitle}</p> : null}
        </div>
        {action ? <div className="dashCard__action">{action}</div> : null}
      </div>
    ) : null}
    {children}
  </section>
);

export const StatusPill = ({ status = 'neutral', children }) => (
  <span className={`dashPill dashPill--${status}`}>{children}</span>
);

export const MetricBar = ({ value = 0, tone = 'forest', label }) => {
  const percent = Math.max(0, Math.min(100, Number(value) || 0));
  return (
    <div
      className={`dashMeter${tone === 'clay' ? ' dashMeter--clay' : ''}`}
      role="progressbar"
      aria-valuemin={0}
      aria-valuemax={100}
      aria-valuenow={percent}
      aria-label={label}
    >
      <span style={{ width: `${percent}%` }} />
    </div>
  );
};
