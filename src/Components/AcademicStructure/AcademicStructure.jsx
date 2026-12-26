import React, { useContext } from 'react';
import './AcademicStructure.css';
import { AcademicContext } from '../../Context/AcademicContext';
import { Reveal } from '../ui/Motion';
import EmptyState from '../ui/EmptyState';
import AcademicTimeline from '../ui/AcademicTimeline';
import { IconBook, IconBuilding, IconCalendar, IconLayers } from '../ui/Icons';

const AcademicStructure = () => {
  const { structure, loading, error, reload } = useContext(AcademicContext);
  const institution = structure?.institution;
  const summary = structure?.summary;
  const faculties = Array.isArray(structure?.faculties) ? structure.faculties : [];
  const sessions = Array.isArray(structure?.sessions) ? structure.sessions : [];

  return (
    <section className="academicSection ui-section" id="academic">
      <div className="ui-container">
        <div className="academicSection__layout">
          <Reveal className="academicSection__aside">
            <div className="academicSection__asideCard ui-panel ui-panel--dark">
              <span className="ui-eyebrow academicSection__eyebrow">Academic structure</span>
              <h2>{institution ? institution.name : 'A clear path through every program'}</h2>
              <p>
                Faculties, departments, and degree programs give learners and instructors a
                shared map for where each course belongs.
              </p>

              {loading ? (
                <div className="academicSection__summary" aria-hidden="true">
                  {[0, 1, 2].map((index) => (
                    <span className="ui-skeleton academicSection__skeleton" key={index} />
                  ))}
                </div>
              ) : (
                <div className="academicSection__summary">
                  <div>
                    <strong>{Number(summary?.faculties) || 0}</strong>
                    <span>Faculties</span>
                  </div>
                  <div>
                    <strong>{Number(summary?.departments) || 0}</strong>
                    <span>Departments</span>
                  </div>
                  <div>
                    <strong>{Number(summary?.programs) || 0}</strong>
                    <span>Programs</span>
                  </div>
                </div>
              )}

              <div className="academicSection__calendar">
                <h3><IconCalendar /> Academic calendar</h3>
                {loading ? (
                  <span className="ui-skeleton academicSection__skeletonLine" />
                ) : (
                  <AcademicTimeline sessions={sessions} />
                )}
              </div>
            </div>
          </Reveal>

          <div className="academicSection__main">
            <Reveal>
              <div className="ui-section-head">
                <div>
                  <span className="ui-eyebrow">Faculties &amp; programs</span>
                  <h2>Find your academic home</h2>
                  <p className="ui-lede">
                    Each faculty groups departments and degree programs so courses stay aligned
                    with real study pathways.
                  </p>
                </div>
              </div>
            </Reveal>

            {loading ? (
              <div className="academicSection__list" aria-hidden="true">
                {[0, 1, 2].map((index) => (
                  <div className="academicSection__faculty ui-panel" key={index}>
                    <span className="ui-skeleton academicSection__skeletonLine" />
                    <span className="ui-skeleton academicSection__skeletonLine academicSection__skeletonLine--short" />
                    <span className="ui-skeleton academicSection__skeletonLine academicSection__skeletonLine--short" />
                  </div>
                ))}
              </div>
            ) : error ? (
              <EmptyState
                icon={<IconBuilding />}
                title="Academic structure could not be loaded"
                action={(
                  <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload}>
                    Try again
                  </button>
                )}
              >
                {error}
              </EmptyState>
            ) : faculties.length === 0 ? (
              <EmptyState icon={<IconLayers />} title="Academic structure is being prepared">
                Faculties and programs will be published here as soon as the institution
                structure is configured.
              </EmptyState>
            ) : (
              <div className="academicSection__list">
                {faculties.map((faculty, index) => (
                  <Reveal key={faculty.id || faculty.slug} delay={Math.min(index * 0.06, 0.18)}>
                    <article className="academicSection__faculty ui-panel">
                      <header className="academicSection__facultyHead">
                        <span className="academicSection__facultyCode">{faculty.code}</span>
                        <div>
                          <h3>{faculty.name}</h3>
                          {faculty.description ? <p>{faculty.description}</p> : null}
                        </div>
                        <span className="ui-badge ui-badge--neutral">
                          {Number(faculty.publishedCoursesCount) || 0} live{' '}
                          {(Number(faculty.publishedCoursesCount) || 0) === 1 ? 'course' : 'courses'}
                        </span>
                      </header>

                      <div className="academicSection__departments">
                        {(faculty.departments || []).map((department) => (
                          <div className="academicSection__department" key={department.id || department.slug}>
                            <div className="academicSection__departmentName">
                              <IconBook />
                              <span>{department.name}</span>
                            </div>
                            {(department.programs || []).length > 0 ? (
                              <ul className="academicSection__programs">
                                {department.programs.map((program) => (
                                  <li key={program.id || program.slug}>
                                    <strong>{program.name}</strong>
                                    <span>
                                      {program.degreeType}
                                      {program.durationYears ? ` · ${program.durationYears} yrs` : ''}
                                      {program.code ? ` · ${program.code}` : ''}
                                    </span>
                                  </li>
                                ))}
                              </ul>
                            ) : (
                              <p className="ui-muted academicSection__noPrograms">
                                Programs for this department are not listed yet.
                              </p>
                            )}
                          </div>
                        ))}
                      </div>
                    </article>
                  </Reveal>
                ))}
              </div>
            )}
          </div>
        </div>
      </div>
    </section>
  );
};

export default AcademicStructure;
