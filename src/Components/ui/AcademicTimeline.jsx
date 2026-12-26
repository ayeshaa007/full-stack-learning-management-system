import React from 'react';

const formatRange = (start, end) => {
  if (!start && !end) return '';
  const formatter = (value) => {
    if (!value) return '';
    const date = new Date(`${value}T00:00:00`);
    if (Number.isNaN(date.getTime())) return value;
    return date.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
  };
  const from = formatter(start);
  const to = formatter(end);
  return from && to ? `${from} – ${to}` : from || to;
};

export const AcademicTimeline = ({ sessions = [] }) => {
  if (!Array.isArray(sessions) || sessions.length === 0) {
    return (
      <p className="ui-muted">
        Academic sessions will appear here once the institution calendar is published.
      </p>
    );
  }

  return (
    <ol className="ui-timeline">
      {sessions.map((session) => (
        <li className={`ui-timeline__item${session.isCurrent ? ' is-current' : ''}`} key={session.id || session.name}>
          <div className="ui-timeline__marker" aria-hidden="true" />
          <div className="ui-timeline__content">
            <div className="ui-timeline__head">
              <h4>{session.name}</h4>
              {session.isCurrent ? <span className="ui-badge">Current session</span> : null}
            </div>
            <p className="ui-timeline__meta">{formatRange(session.startsOn, session.endsOn)}</p>
            {Array.isArray(session.semesters) && session.semesters.length > 0 ? (
              <ul className="ui-timeline__semesters">
                {session.semesters.map((semester) => (
                  <li key={semester.id || semester.name}>
                    <span className="ui-timeline__dot" aria-hidden="true" />
                    <div>
                      <strong>{semester.name}</strong>
                      {semester.isCurrent ? <span className="ui-badge ui-badge--clay">Now</span> : null}
                      <small>{formatRange(semester.startsOn, semester.endsOn)}</small>
                    </div>
                  </li>
                ))}
              </ul>
            ) : null}
          </div>
        </li>
      ))}
    </ol>
  );
};

export default AcademicTimeline;
