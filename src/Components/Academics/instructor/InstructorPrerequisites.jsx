import React, { useEffect, useMemo, useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { courseApi } from '../../../services/courseApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { SectionCard } from '../../ui/DashboardBits';
import { IconArrowRight, IconBook, IconLayers } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
} from '../academicUi';
import { humanize } from '../academicHelpers';
import { useAcademicLoad } from '../useAcademicLoad';

const flattenLessons = (course) => {
  const modules = Array.isArray(course?.modules) ? course.modules : [];
  const rows = [];
  modules.forEach((module) => {
    const lessons = Array.isArray(module.lessons) ? module.lessons : [];
    lessons.forEach((lesson) => {
      rows.push({
        ...lesson,
        moduleId: module.id,
        moduleTitle: module.title,
      });
    });
  });
  return rows;
};

const InstructorPrerequisites = ({ token, courseOptions = [] }) => {
  const [course, setCourse] = useState(() => courseOptions[0]?.id || '');
  const [lessonId, setLessonId] = useState('');
  const [selectedIds, setSelectedIds] = useState([]);
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (!course && courseOptions.length > 0) setCourse(courseOptions[0].id);
  }, [course, courseOptions]);

  const {
    data: courseData,
    loading: courseLoading,
    error: courseError,
    reload: reloadCourse,
  } = useAcademicLoad(
    () => {
      if (!course) return Promise.resolve(null);
      return courseApi.getInstructorCourse(token, course);
    },
    [token, course],
    { initial: null },
  );

  const lessons = useMemo(() => flattenLessons(courseData), [courseData]);

  // Keep the selected lesson valid whenever the course's lessons change.
  useEffect(() => {
    if (lessons.length === 0) {
      if (lessonId) setLessonId('');
      return;
    }
    if (!lessonId || !lessons.some((lesson) => lesson.id === lessonId)) {
      setLessonId(lessons[0].id);
    }
  }, [lessons, lessonId]);

  // Reset selection state when switching courses.
  useEffect(() => {
    setSuccess('');
    setActionError('');
    setSelectedIds([]);
  }, [course]);

  const {
    data: prerequisiteData,
    loading: prereqLoading,
    error: prereqError,
    reload: reloadPrereqs,
  } = useAcademicLoad(
    () => {
      if (!lessonId) return Promise.resolve(null);
      return academicApi.getPrerequisites(token, lessonId);
    },
    [token, lessonId],
    { initial: null },
  );

  useEffect(() => {
    const ids = Array.isArray(prerequisiteData?.prerequisites)
      ? prerequisiteData.prerequisites.map((item) => item.id)
      : [];
    setSelectedIds(ids);
    setActionError('');
  }, [prerequisiteData]);

  // Load the originating metadata for selected prerequisites so we can show titles
  // even when the prerequisite belongs to the same course list (always does).
  const lessonById = useMemo(() => {
    const map = new Map();
    lessons.forEach((lesson) => map.set(lesson.id, lesson));
    return map;
  }, [lessons]);

  const currentLesson = lessonById.get(lessonId) || null;

  const savedPrerequisites = Array.isArray(prerequisiteData?.prerequisites)
    ? prerequisiteData.prerequisites
    : [];
  const savedIds = savedPrerequisites.map((item) => item.id);

  const selectedRows = selectedIds.map((id) => {
    const lesson = lessonById.get(id);
    const saved = savedPrerequisites.find((item) => item.id === id);
    return {
      id,
      title: lesson?.title || saved?.title || 'Lesson',
      moduleTitle: lesson?.moduleTitle || null,
    };
  });

  const availableLessons = lessons.filter(
    (lesson) => lesson.id !== lessonId && !selectedIds.includes(lesson.id),
  );

  const isDirty =
    selectedIds.length !== savedIds.length || selectedIds.some((id) => !savedIds.includes(id));

  const updateSelection = (nextIds) => {
    setSelectedIds(nextIds);
    setSuccess('');
    setActionError('');
  };

  const addPrerequisite = (id) => {
    if (!id || selectedIds.includes(id)) return;
    updateSelection([...selectedIds, id]);
  };

  const removePrerequisite = (id) => {
    updateSelection(selectedIds.filter((item) => item !== id));
  };

  const resetToSaved = () => {
    setSelectedIds(savedIds);
    setActionError('');
  };

  const handleSave = async (event) => {
    event.preventDefault();
    if (saving || !lessonId) return;
    setSuccess('');
    setActionError('');
    if (selectedIds.length > 20) {
      setActionError('A lesson can have at most 20 prerequisites.');
      return;
    }
    if (selectedIds.includes(lessonId)) {
      setActionError('A lesson cannot be a prerequisite for itself.');
      return;
    }
    setSaving(true);
    try {
      await academicApi.syncPrerequisites(token, lessonId, selectedIds);
      setSuccess('Lesson prerequisites saved successfully.');
      reloadPrereqs();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to save lesson prerequisites.'));
    } finally {
      setSaving(false);
    }
  };

  const selectedCourse = courseOptions.find((item) => item.id === course);
  const courseLabel = selectedCourse
    ? [selectedCourse.courseCode, selectedCourse.title].filter(Boolean).join(' · ')
    : '';

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Course" htmlFor="prereq-course">
          <select
            id="prereq-course"
            className="ui-input"
            value={course}
            onChange={(event) => {
              setCourse(event.target.value);
              setLessonId('');
            }}
          >
            {courseOptions.length === 0 ? <option value="">No courses available</option> : null}
            {courseOptions.map((item) => (
              <option key={item.id} value={item.id}>
                {[item.courseCode, item.title].filter(Boolean).join(' · ')}
              </option>
            ))}
          </select>
        </AcField>
        <AcField label="Lesson" htmlFor="prereq-lesson" hint="Choose the lesson whose required prior lessons you want to manage.">
          <select
            id="prereq-lesson"
            className="ui-input"
            value={lessonId}
            onChange={(event) => {
              setLessonId(event.target.value);
              setSuccess('');
              setActionError('');
            }}
            disabled={lessons.length === 0 || courseLoading}
          >
            {lessons.length === 0 ? <option value="">No lessons available</option> : null}
            {lessons.map((lesson) => (
              <option key={lesson.id} value={lesson.id}>
                {lesson.moduleTitle ? `${lesson.moduleTitle} · ` : ''}{lesson.title || 'Lesson'}
              </option>
            ))}
          </select>
        </AcField>
        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--secondary ui-btn--sm"
            onClick={() => { reloadCourse(); if (lessonId) reloadPrereqs(); }}
            disabled={courseLoading || prereqLoading || !course}
          >
            Refresh
          </button>
        </div>
      </div>

      {!course ? (
        <AcEmpty icon={<IconLayers />} title="Select a course">
          Choose one of your courses to manage lesson prerequisites that gate student progress.
        </AcEmpty>
      ) : (
        <>
          {courseLoading && !courseData ? <AcLoading label="Loading course lessons..." /> : null}
          {courseError ? <AcAlert onRetry={reloadCourse}>{courseError}</AcAlert> : null}

          {courseData && lessons.length === 0 ? (
            <AcEmpty icon={<IconBook />} title="No lessons in this course">
              Add lessons to your course modules first, then return here to chain prerequisites.
            </AcEmpty>
          ) : null}

          {lessonId && lessons.length > 0 ? (
            <>
              {prereqLoading && !prerequisiteData ? <AcLoading label="Loading prerequisites..." /> : null}
              {prereqError ? <AcAlert onRetry={reloadPrereqs}>{prereqError}</AcAlert> : null}

              <SectionCard
                title={currentLesson?.title || 'Selected lesson'}
                subtitle={[courseLabel, currentLesson?.moduleTitle].filter(Boolean).join(' · ') || 'Lesson prerequisites'}
                action={(
                  <div className="acadFormActions">
                    <AcBadge tone="neutral">{selectedIds.length} prerequisite{selectedIds.length === 1 ? '' : 's'}</AcBadge>
                    {isDirty ? <AcBadge tone="gold">Unsaved changes</AcBadge> : <AcBadge tone="forest">Saved</AcBadge>}
                  </div>
                )}
              >
                <p className="acadItem__sub" style={{ marginTop: 0 }}>
                  Students must complete the selected lessons before they can open this lesson. Prerequisites must be
                  lessons from this same course and cannot form a dependency cycle.
                </p>
                {currentLesson ? (
                  <ul className="acadMeta">
                    <li>Type <strong>{humanize(currentLesson.contentType) || 'Lesson'}</strong></li>
                    <li>Position <strong>{currentLesson.position ?? '—'}</strong></li>
                    {currentLesson.duration ? <li>Duration <strong>{currentLesson.duration} min</strong></li> : null}
                  </ul>
                ) : null}
              </SectionCard>

              <form className="acadForm" onSubmit={handleSave}>
                <SectionCard
                  title="Current prerequisites"
                  subtitle="These lessons must be completed before this lesson becomes available."
                >
                  {selectedRows.length === 0 ? (
                    <p className="acadItem__sub">No prerequisites are set for this lesson.</p>
                  ) : (
                    <div className="acadStack">
                      {selectedRows.map((row) => (
                        <div className="acadQuestion" key={row.id}>
                          <div className="acadQuestion__head">
                            <span>{row.title}</span>
                            <div className="acadFormActions">
                              {row.moduleTitle ? <AcBadge tone="neutral">{row.moduleTitle}</AcBadge> : null}
                              <button
                                type="button"
                                className="ui-btn ui-btn--ghost ui-btn--sm"
                                onClick={() => removePrerequisite(row.id)}
                                disabled={saving}
                              >
                                Remove
                              </button>
                            </div>
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </SectionCard>

                <SectionCard
                  title="Add prerequisites"
                  subtitle="Only lessons from the selected course that are not already prerequisites are listed."
                >
                  {prereqLoading && !prerequisiteData ? (
                    <AcLoading label="Loading available lessons..." />
                  ) : availableLessons.length === 0 ? (
                    <p className="acadItem__sub">
                      {lessons.length <= 1
                        ? 'This course needs at least two lessons before a prerequisite can be added.'
                        : 'Every other lesson in this course is already a prerequisite.'}
                    </p>
                  ) : (
                    <div className="acadStack">
                      {availableLessons.map((lesson) => (
                        <div className="acadItem" key={lesson.id}>
                          <div className="acadItem__head">
                            <div>
                              <h4>{lesson.title || 'Lesson'}</h4>
                              <p className="acadItem__sub">
                                {[lesson.moduleTitle, humanize(lesson.contentType), lesson.duration ? `${lesson.duration} min` : null]
                                  .filter(Boolean)
                                  .join(' · ')}
                              </p>
                            </div>
                            <button
                              type="button"
                              className="ui-btn ui-btn--secondary ui-btn--sm"
                              onClick={() => addPrerequisite(lesson.id)}
                              disabled={saving || selectedIds.length >= 20}
                            >
                              Add prerequisite <IconArrowRight />
                            </button>
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </SectionCard>

                <div className="acadFormActions">
                  <button type="submit" className="ui-btn ui-btn--primary" disabled={saving || !isDirty}>
                    {saving ? 'Saving...' : 'Save prerequisites'}
                  </button>
                  <button
                    type="button"
                    className="ui-btn ui-btn--secondary"
                    onClick={resetToSaved}
                    disabled={saving || !isDirty}
                  >
                    Discard changes
                  </button>
                </div>
              </form>
            </>
          ) : null}
        </>
      )}
    </div>
  );
};

export default InstructorPrerequisites;
