import React from 'react';

export const ProgressRing = ({ value = 0, size = 96, stroke = 9, label, tone = 'forest' }) => {
  const safeValue = Math.max(0, Math.min(100, Number(value) || 0));
  const radius = (size - stroke) / 2;
  const circumference = 2 * Math.PI * radius;
  const dash = (safeValue / 100) * circumference;
  const strokeColor = tone === 'clay' ? '#C96F4A' : '#2A6B57';

  return (
    <div
      className="ui-ring"
      style={{ width: size, height: size }}
      role="img"
      aria-label={`${label || 'Progress'}: ${safeValue}%`}
    >
      <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`}>
        <circle
          cx={size / 2}
          cy={size / 2}
          r={radius}
          fill="none"
          stroke="#EDE3D1"
          strokeWidth={stroke}
        />
        <circle
          cx={size / 2}
          cy={size / 2}
          r={radius}
          fill="none"
          stroke={strokeColor}
          strokeWidth={stroke}
          strokeLinecap="round"
          strokeDasharray={`${dash} ${circumference - dash}`}
          transform={`rotate(-90 ${size / 2} ${size / 2})`}
          style={{ transition: 'stroke-dasharray 600ms cubic-bezier(0.22, 1, 0.36, 1)' }}
        />
      </svg>
      <div className="ui-ring__value" aria-hidden="true">
        <strong>{safeValue}%</strong>
        {label ? <span>{label}</span> : null}
      </div>
    </div>
  );
};

export const BarChart = ({ data = [], valueFormatter = (value) => value, tone = 'forest' }) => {
  const safeData = Array.isArray(data) ? data : [];
  const max = Math.max(1, ...safeData.map((item) => Number(item.value) || 0));

  if (safeData.length === 0) {
    return <p className="ui-muted">No data to visualise yet.</p>;
  }

  return (
    <div className="ui-bars" role="list" aria-label="Bar chart">
      {safeData.map((item) => {
        const value = Number(item.value) || 0;
        const height = Math.max(value > 0 ? 6 : 0, Math.round((value / max) * 100));
        return (
          <div className="ui-bars__item" role="listitem" key={item.label} title={`${item.label}: ${valueFormatter(value)}`}>
            <div className="ui-bars__track">
              <div
                className={`ui-bars__fill${tone === 'clay' ? ' ui-bars__fill--clay' : ''}`}
                style={{ height: `${height}%` }}
              />
            </div>
            <strong className="ui-bars__value">{valueFormatter(value)}</strong>
            <span className="ui-bars__label">{item.label}</span>
          </div>
        );
      })}
    </div>
  );
};
