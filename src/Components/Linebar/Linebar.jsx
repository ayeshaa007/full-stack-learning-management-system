import React, { useContext } from 'react';
import './Linebar.css';
import { AcademicContext } from '../../Context/AcademicContext';
import { IconBuilding, IconGraduation, IconStar, IconUsers } from '../ui/Icons';

const numberFormatter = new Intl.NumberFormat();

const Linebar = () => {
  const { structure, loading, error, reload } = useContext(AcademicContext);
  const summary = structure?.summary;

  const items = summary
    ? [
        {
          id: 'courses',
          value: numberFormatter.format(Number(summary.publishedCourses) || 0),
          label: 'Published courses',
          hint: 'Available in the catalog',
          icon: <IconGraduation />,
        },
        {
          id: 'programs',
          value: numberFormatter.format(Number(summary.programs) || 0),
          label: 'Degree programs',
          hint: `${Number(summary.faculties) || 0} faculties · ${Number(summary.departments) || 0} departments`,
          icon: <IconBuilding />,
        },
        {
          id: 'students',
          value: numberFormatter.format(Number(summary.students) || 0),
          label: 'Registered students',
          hint: `${Number(summary.enrollments) || 0} enrollments`,
          icon: <IconUsers />,
        },
        {
          id: 'rating',
          value: Number(summary.averageRating) > 0 ? Number(summary.averageRating).toFixed(1) : '—',
          label: 'Average course rating',
          hint: 'From verified student reviews',
          icon: <IconStar />,
        },
      ]
    : [];

  return (
    <section className="linebar" aria-label="Platform statistics from live records">
      <div className="linebar__inner ui-container">
        {loading ? (
          <div className="linebar__grid" aria-hidden="true">
            {[0, 1, 2, 3].map((index) => (
              <div className="linebar__item" key={index}>
                <span className="ui-skeleton linebar__skeletonIcon" />
                <div>
                  <span className="ui-skeleton linebar__skeletonValue" />
                  <span className="ui-skeleton linebar__skeletonLabel" />
                </div>
              </div>
            ))}
          </div>
        ) : error ? (
          <div className="linebar__error" role="alert">
            <span>Live platform statistics are unavailable right now.</span>
            <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload}>
              Try again
            </button>
          </div>
        ) : (
          <div className="linebar__grid">
            {items.map((item) => (
              <div className="linebar__item" key={item.id}>
                <span className="linebar__icon" aria-hidden="true">{item.icon}</span>
                <div>
                  <strong>{item.value}</strong>
                  <span className="linebar__label">{item.label}</span>
                  <small>{item.hint}</small>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </section>
  );
};

export default Linebar;
