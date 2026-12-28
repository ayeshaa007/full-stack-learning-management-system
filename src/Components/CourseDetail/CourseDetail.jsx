import React, { useCallback, useContext, useEffect, useState } from 'react'
import './CourseDetail.css'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { CourseContext } from '../../Context/CourseContext'
import { StudentContext } from '../../Context/StudentContext'
import { AuthContext } from '../../Context/AuthContext'
import { courseApi } from '../../services/courseApi'
import { learningApi } from '../../services/learningApi'
import { formatMoney } from '../../utils/money';
import Navbar from '../Navbar/Navbar'
import CourseReviews from './CourseReviews'
import CourseQuestions from './CourseQuestions'
import {
  IconArrowRight,
  IconAward,
  IconBook,
  IconCheck,
  IconChevronDown,
  IconChevronRight,
  IconClock,
  IconFileText,
  IconLayers,
  IconLink,
  IconLock,
  IconShield,
  IconStar,
  IconVideo,
} from '../ui/Icons'

const TABS = [
  { id: "overview", label: "Overview" },
  { id: "curriculum", label: "Curriculum" },
  { id: "reviews", label: "Reviews" },
  { id: "qa", label: "Q&A" },
];

const RELATED_REASON_LABELS = {
  sameCategory: "Same category",
  sameLevel: "Same level",
  sameInstructor: "Same instructor",
};

const padNumber = (value) => String(value).padStart(2, '0');

const lessonIconFor = (contentType) => {
  if (contentType === 'video') return IconVideo;
  if (contentType === 'article') return IconFileText;
  if (contentType === 'link') return IconLink;
  return IconBook;
};

const formatCourseDate = (value) => {
  if (!value) return '';
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value));
  if (!match) return String(value);
  const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
  if (Number.isNaN(date.getTime())) return String(value);
  return date.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
};

const CourseDetail = () => {
  const { courseId } = useParams();
  const [searchParams, setSearchParams] = useSearchParams();
  const { courses, viewingCourseIndex } = useContext(CourseContext);
  const { currentUser } = useContext(StudentContext);
  const { user, token } = useContext(AuthContext);
  const [activeTab, setActiveTab] = useState(() => {
    const tab = searchParams.get('tab');
    return TABS.some((item) => item.id === tab) ? tab : "overview";
  });
  const [collapsedModules, setCollapsedModules] = useState(() => new Set());
  const [apiCourse, setApiCourse] = useState(null);
  const [loading, setLoading] = useState(Boolean(courseId));
  const [error, setError] = useState("");
  const [enrollment, setEnrollment] = useState(null);
  const [enrollmentLoading, setEnrollmentLoading] = useState(false);
  const [enrollmentChecked, setEnrollmentChecked] = useState(false);
  const [enrollBusy, setEnrollBusy] = useState(false);
  const [enrollError, setEnrollError] = useState("");
  const [relatedCourses, setRelatedCourses] = useState([]);
  const [relatedLoading, setRelatedLoading] = useState(false);
  const [relatedError, setRelatedError] = useState("");
  const [relatedReloadKey, setRelatedReloadKey] = useState(0);

  const tabParam = searchParams.get('tab');

  useEffect(() => {
    if (TABS.some((item) => item.id === tabParam)) {
      setActiveTab(tabParam);
    }
  }, [tabParam]);

  const selectTab = (tabId) => {
    setActiveTab(tabId);
    const params = new URLSearchParams(searchParams);
    if (tabId && tabId !== 'overview') {
      params.set('tab', tabId);
    } else {
      params.delete('tab');
    }
    setSearchParams(params, { replace: true });
  };

  const handleTabKeyDown = (event, index) => {
    let nextIndex = null;
    if (event.key === 'ArrowRight') nextIndex = (index + 1) % TABS.length;
    else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + TABS.length) % TABS.length;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = TABS.length - 1;
    if (nextIndex === null) return;
    event.preventDefault();
    const nextTab = TABS[nextIndex];
    selectTab(nextTab.id);
    if (typeof document !== 'undefined') {
      const nextButton = document.getElementById(`course-tab-${nextTab.id}`);
      if (nextButton) nextButton.focus();
    }
  };

  const toggleModule = (key) => {
    setCollapsedModules((previous) => {
      const next = new Set(previous);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });
  };

  const handleReviewSummary = useCallback((summary) => {
    const ratingAverage = Number(summary && summary.averageRating) || 0;
    const reviewsCount = Number(summary && summary.reviewsCount) || 0;

    setApiCourse((previous) => {
      if (!previous) return previous;
      if (
        Number(previous.ratingAverage || 0) === ratingAverage
        && Number(previous.reviewsCount || 0) === reviewsCount
      ) {
        return previous;
      }
      return { ...previous, ratingAverage, reviewsCount };
    });
  }, []);

  const apiCourseId = apiCourse ? apiCourse.id : null;

  useEffect(() => {
    if (!courseId) {
      setLoading(false);
      return undefined;
    }

    let cancelled = false;
    setLoading(true);
    setError('');
    setApiCourse(null);

    courseApi
      .getCourse(courseId)
      .then((data) => {
        if (!cancelled) setApiCourse(data);
      })
      .catch((err) => {
        if (!cancelled) {
          setError(err && err.message ? err.message : 'Unable to load this course.');
        }
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [courseId]);

  useEffect(() => {
    if (!apiCourseId) {
      setRelatedCourses([]);
      setRelatedLoading(false);
      setRelatedError("");
      return undefined;
    }

    const controller = new AbortController();
    setRelatedCourses([]);
    setRelatedLoading(true);
    setRelatedError("");

    courseApi
      .getRelatedCourses(apiCourseId, { limit: 4 }, { signal: controller.signal })
      .then((data) => {
        if (controller.signal.aborted) return;
        setRelatedCourses(data && Array.isArray(data.items) ? data.items : []);
      })
      .catch((err) => {
        if (err && err.name === 'AbortError') return;
        setRelatedCourses([]);
        setRelatedError(err && err.message ? err.message : 'Unable to load related courses.');
      })
      .finally(() => {
        if (!controller.signal.aborted) setRelatedLoading(false);
      });

    return () => controller.abort();
  }, [apiCourseId, relatedReloadKey]);

  useEffect(() => {
    let cancelled = false;

    if (!apiCourseId || !token || user?.role !== 'student') {
      setEnrollment(null);
      setEnrollmentLoading(false);
      setEnrollmentChecked(false);
      setEnrollError("");
      return undefined;
    }

    setEnrollmentLoading(true);
    setEnrollmentChecked(false);
    setEnrollError("");

    learningApi
      .listEnrollments(token, { course: apiCourseId, per_page: 1 })
      .then((data) => {
        if (cancelled) return;
        const items = data && Array.isArray(data.items) ? data.items : [];
        setEnrollment(items[0] || null);
      })
      .catch((err) => {
        if (!cancelled) {
          setEnrollment(null);
          setEnrollError(err && err.message ? err.message : 'Unable to check your enrollment status.');
        }
      })
      .finally(() => {
        if (!cancelled) {
          setEnrollmentLoading(false);
          setEnrollmentChecked(true);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [apiCourseId, token, user]);

  const handleEnroll = async () => {
    if (!token || !apiCourse || enrollBusy) return;

    setEnrollBusy(true);
    setEnrollError("");

    try {
      const created = await learningApi.enrollCourse(token, apiCourse.id);
      setEnrollment(created);
    } catch (err) {
      setEnrollError(err && err.message ? err.message : 'Unable to enroll in this course.');

      if (err && err.status === 409) {
        try {
          const data = await learningApi.listEnrollments(token, {
            course: apiCourse.id,
            per_page: 1,
          });
          const existing = data && Array.isArray(data.items) ? data.items[0] : null;
          if (existing) {
            setEnrollment(existing);
            setEnrollError("");
          }
        } catch {
          // Keep the original conflict message.
        }
      }
    } finally {
      setEnrollBusy(false);
    }
  };

  if (loading) {
    return (
      <>
        <Navbar />
        <div className='courseDetail courseDetail--studio courseDetail--state'>
          <div className="courseState" role="status">
            <span className="courseState__spinner" aria-hidden="true" />
            <p>Loading course...</p>
          </div>
        </div>
      </>
    );
  }

  if (error) {
    return (
      <>
        <Navbar />
        <div className='courseDetail courseDetail--studio courseDetail--state'>
          <div className="courseState">
            <p className="courseState__eyebrow">Course unavailable</p>
            <h1>We couldn&apos;t load this course</h1>
            <p>{error}</p>
            <Link to="/courses" className="cdBtn cdBtn--primary">
              Back to courses <IconArrowRight width={17} height={17} />
            </Link>
          </div>
        </div>
      </>
    );
  }

  const legacyCourse = viewingCourseIndex !== null ? courses[viewingCourseIndex] : null;
  const isApiCourse = Boolean(apiCourse);
  const source = apiCourse || legacyCourse;

  if (!source) {
    return (
      <>
        <Navbar />
        <div className='courseDetail courseDetail--studio courseDetail--state'>
          <div className="courseState">
            <p className="courseState__eyebrow">Course catalog</p>
            <h1>No course selected</h1>
            <p>No course selected. Please go back to the course catalog and pick a course.</p>
            <Link to="/courses" className="cdBtn cdBtn--primary">
              Browse courses <IconArrowRight width={17} height={17} />
            </Link>
          </div>
        </div>
      </>
    );
  }

  const title = isApiCourse ? source.title : source.basics.title;
  const description = isApiCourse ? (source.description || "No description provided.") : source.basics.overview;
  const thumbnail = isApiCourse ? source.thumbnail : source.basics.thumbnail;
  const author = isApiCourse ? (source.instructor ? source.instructor.name : "Instructor") : source.author;
  const modules = isApiCourse ? (source.modules || []) : (source.modules || []);
  const enrolled = isApiCourse ? [] : (source.enrolled || []);
  const reviews = isApiCourse ? [] : (source.reviews || []);
  const qas = isApiCourse ? [] : (source.QAs || []);
  const isEnrolled =
    !isApiCourse && !!currentUser && enrolled.some((s) => s.email === currentUser.email);

  const totalLessons = modules.reduce(
    (sum, m) => sum + ((m.lessons && m.lessons.length) || 0),
    0
  );

  let priceLabel = "Free";
  if (isApiCourse) {
    if (source.priceCents > 0) priceLabel = formatMoney(source.priceCents, source.currency);
  } else if (source.pricing && source.pricing.price === "paid") {
    priceLabel = `$ ${source.pricing.dollars}`;
  }

  const ratingAverage = Number(source.ratingAverage || 0);
  const reviewsCount = Number(source.reviewsCount || 0);
  const authorInitials = String(author || 'Instructor')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase() || 'I';

  const enrollmentProgress = enrollment && enrollment.progress ? enrollment.progress : null;
  const enrollmentPercent = enrollmentProgress
    ? Math.max(0, Math.min(100, Number(enrollmentProgress.progressPercent) || 0))
    : 0;
  const completedLessonIds = enrollmentProgress && Array.isArray(enrollmentProgress.completedLessonIds)
    ? enrollmentProgress.completedLessonIds
    : [];
  const hasCompletionData = isApiCourse && Boolean(enrollment) && Array.isArray(
    enrollmentProgress && enrollmentProgress.completedLessonIds
  );

  const courseFacts = isApiCourse
    ? [
        source.category && source.category.name ? { label: 'Category', value: source.category.name } : null,
        source.level ? { label: 'Level', value: source.level } : null,
        source.courseCode ? { label: 'Course code', value: source.courseCode } : null,
        source.creditUnits !== undefined && source.creditUnits !== null && source.creditUnits !== ''
          ? { label: 'Credit units', value: source.creditUnits }
          : null,
        source.program && source.program.name ? { label: 'Program', value: source.program.name } : null,
        source.department && source.department.name ? { label: 'Department', value: source.department.name } : null,
        source.faculty && source.faculty.name ? { label: 'Faculty', value: source.faculty.name } : null,
        source.semester && source.semester.name ? { label: 'Semester', value: source.semester.name } : null,
        source.startDate ? { label: 'Start date', value: formatCourseDate(source.startDate) } : null,
      ].filter(Boolean)
    : [];

  const isStudent = user?.role === 'student';
  const hasApiEnrollment = Boolean(enrollment);
  const isCourseEnrolled = isApiCourse ? hasApiEnrollment : isEnrolled;
  // While an authenticated student's enrollment is still being checked, avoid
  // flashing the locked state. Logged-out or non-student visitors see it at once.
  const curriculumGated =
    isApiCourse && !hasApiEnrollment && !(isStudent && !enrollmentChecked);
  let apiEnrollControl = null;
  if (isApiCourse) {
    if (!user) {
      apiEnrollControl = (
        <>
          <Link className="cdBtn cdBtn--primary" to="/login" state={{ role: 'stud' }}>
            Enroll now <IconArrowRight width={17} height={17} />
          </Link>
          <p className="enrollHint">Sign in as a student to enroll in this course.</p>
        </>
      );
    } else if (!isStudent) {
      apiEnrollControl = (
        <>
          <button type="button" disabled className="cdBtn cdBtn--primary">Enroll now</button>
          <p className="enrollHint">Only student accounts can enroll in courses.</p>
        </>
      );
    } else if (enrollmentLoading || !enrollmentChecked) {
      apiEnrollControl = <p className="enrollHint">Checking enrollment...</p>;
    } else if (enrollment) {
      apiEnrollControl = (
        <>
          <Link className="cdBtn cdBtn--primary" to={`/courseplayer?course=${encodeURIComponent(source.id)}`}>
            Go to course <IconArrowRight width={17} height={17} />
          </Link>
          {enrollment.status === 'completed' ? (
            <p className="enrollHint enrollHint--success">
              <IconCheck width={15} height={15} /> Course completed
            </p>
          ) : enrollmentProgress ? (
            <div className="enrollProgress">
              <div className="enrollProgress__meta">
                <span>Your progress</span>
                <strong>{enrollmentPercent}% complete</strong>
              </div>
              <div
                className="enrollProgress__track"
                role="progressbar"
                aria-label="Course progress"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={enrollmentPercent}
              >
                <span style={{ width: `${enrollmentPercent}%` }} />
              </div>
            </div>
          ) : (
            <p className="enrollHint">Enrolled</p>
          )}
        </>
      );
    } else if (source.priceCents > 0) {
      apiEnrollControl = (
        <>
          <Link className="cdBtn cdBtn--primary" to={`/checkout?course=${encodeURIComponent(source.id)}`}>
            Buy now <IconArrowRight width={17} height={17} />
          </Link>
          <p className="enrollHint">Secure checkout. Course access is granted after payment is verified.</p>
        </>
      );
    } else {
      apiEnrollControl = (
        <button
          type="button"
          className="cdBtn cdBtn--primary"
          onClick={handleEnroll}
          disabled={enrollBusy}
        >
          {enrollBusy ? 'Enrolling...' : 'Enroll now'}
        </button>
      );
    }

    if (enrollError) {
      apiEnrollControl = (
        <>
          {apiEnrollControl}
          <p className="enrollError" role="alert">{enrollError}</p>
        </>
      );
    }
  }

  const curriculumCountLabel = totalLessons;
  const reviewCountLabel = isApiCourse ? reviewsCount : reviews.length;

  return (
    <>
    <Navbar />
    <main className='courseDetail courseDetail--studio'>
      <nav className="courseBreadcrumb" aria-label="Breadcrumb">
        <Link to="/">Home</Link>
        <IconChevronRight width={14} height={14} aria-hidden="true" />
        <Link to="/courses">Courses</Link>
        <IconChevronRight width={14} height={14} aria-hidden="true" />
        <span aria-current="page">{title}</span>
      </nav>

      <div className="left courseMain">
        <header className="courseHero">
          <div className="courseHero__eyebrow">
            <span className="courseHero__category">
              {isApiCourse && source.category && source.category.name
                ? source.category.name
                : 'University course'}
            </span>
            {isApiCourse && source.level ? <span className="courseHero__level">{source.level}</span> : null}
          </div>

          <h1 className="courseHero__title">{title}</h1>

          <div className="courseHero__meta">
            <span className="courseHero__author">
              <span className="courseHero__avatar" aria-hidden="true">{authorInitials}</span>
              <span>by <strong>{author}</strong></span>
            </span>
            {isApiCourse ? (
              <span
                className="courseHero__rating"
                aria-label={`Rated ${ratingAverage.toFixed(1)} out of 5 from ${reviewsCount} ${reviewsCount === 1 ? 'review' : 'reviews'}`}
              >
                <IconStar width={16} height={16} aria-hidden="true" />
                <strong>{ratingAverage.toFixed(1)}</strong>
                <span>({reviewsCount} {reviewsCount === 1 ? 'review' : 'reviews'})</span>
              </span>
            ) : (
              <span className="courseHero__rating">
                <IconLayers width={16} height={16} aria-hidden="true" />
                <span>{enrolled.length} students</span>
              </span>
            )}
            <span className="courseHero__metaItem">
              <IconBook width={16} height={16} aria-hidden="true" />
              <span>{totalLessons} {totalLessons === 1 ? 'lesson' : 'lessons'}</span>
            </span>
            <span className="courseHero__metaItem">
              <IconLayers width={16} height={16} aria-hidden="true" />
              <span>{modules.length} {modules.length === 1 ? 'module' : 'modules'}</span>
            </span>
          </div>

          {thumbnail ? (
            <figure className="courseHero__media">
              <img src={thumbnail} alt={title} />
            </figure>
          ) : null}
        </header>

        <div className="courseTabs" role="tablist" aria-label="Course sections">
          {TABS.map((t, index) => {
            const isActive = activeTab === t.id;
            let count = null;
            if (t.id === 'curriculum' && curriculumCountLabel > 0) count = curriculumCountLabel;
            if (t.id === 'reviews' && reviewCountLabel > 0) count = reviewCountLabel;
            if (t.id === 'qa' && !isApiCourse && qas.length > 0) count = qas.length;
            return (
              <button
                key={t.id}
                type="button"
                role="tab"
                id={`course-tab-${t.id}`}
                aria-selected={isActive}
                aria-controls="course-panel"
                tabIndex={isActive ? 0 : -1}
                className={`courseTab ${isActive ? 'is-active' : ''}`}
                onClick={() => selectTab(t.id)}
                onKeyDown={(event) => handleTabKeyDown(event, index)}
              >
                <span>{t.label}</span>
                {count !== null ? <span className="courseTab__count">{count}</span> : null}
              </button>
            );
          })}
        </div>

        <div
          className="coursePanel"
          id="course-panel"
          role="tabpanel"
          aria-labelledby={`course-tab-${activeTab}`}
          tabIndex={0}
        >
          {activeTab === "overview" ? (
            <section className="overviewPanel">
              <div className="panelHead">
                <p className="panelEyebrow">Course overview</p>
                <h2>About this course</h2>
              </div>
              <p className="overviewPanel__lede">{description}</p>
              {courseFacts.length > 0 ? (
                <div className="courseFacts">
                  <h3 className="courseFacts__title">Course details</h3>
                  <dl className="courseFacts__grid">
                    {courseFacts.map((fact) => (
                      <div className="courseFact" key={fact.label}>
                        <dt>{fact.label}</dt>
                        <dd>{fact.value}</dd>
                      </div>
                    ))}
                  </dl>
                </div>
              ) : null}
            </section>
          ) : null}

          {activeTab === "curriculum" ? (
            <section className="curriculum">
              <div className="panelHead">
                <p className="panelEyebrow">Course curriculum</p>
                <h2>Modules &amp; lessons</h2>
              </div>

              {modules.length === 0 ? (
                <p className="panelEmpty">No modules have been added yet.</p>
              ) : (
                <>
                  <div className="curriculumOverview" aria-label="Curriculum summary">
                    <div className="curriculumStat">
                      <strong>{modules.length}</strong>
                      <span>{modules.length === 1 ? 'Module' : 'Modules'}</span>
                    </div>
                    <div className="curriculumStat">
                      <strong>{totalLessons}</strong>
                      <span>{totalLessons === 1 ? 'Lesson' : 'Lessons'}</span>
                    </div>
                    {isApiCourse && source.level ? (
                      <div className="curriculumStat">
                        <strong>{source.level}</strong>
                        <span>Level</span>
                      </div>
                    ) : null}
                    {curriculumGated ? (
                      <p className="curriculumNotice">
                        <IconLock width={15} height={15} aria-hidden="true" />
                        Lesson content unlocks after enrollment.
                      </p>
                    ) : null}
                  </div>

                  <div className="curriculumList">
                    {modules.map((m, mi) => {
                      const lessons = m.lessons || [];
                      const quizCount = m.quizes ? m.quizes.length : 0;
                      const assignmentCount = m.assignments ? m.assignments.length : 0;
                      const moduleKey = String(m.id || mi);
                      const expanded = !collapsedModules.has(moduleKey);
                      const moduleCompleted = hasCompletionData
                        ? lessons.filter((lesson) => completedLessonIds.includes(lesson.id)).length
                        : 0;
                      const moduleDone = hasCompletionData && lessons.length > 0 && moduleCompleted === lessons.length;
                      const triggerId = `curriculum-trigger-${mi}`;
                      const panelId = `curriculum-panel-${mi}`;
                      return (
                        <article className={`curriculumModule ${expanded ? 'is-open' : ''}`} key={m.id || mi}>
                          <h3 className="curriculumModule__heading">
                            <button
                              type="button"
                              className="curriculumModule__trigger"
                              id={triggerId}
                              aria-expanded={expanded}
                              aria-controls={panelId}
                              onClick={() => toggleModule(moduleKey)}
                            >
                              <span className="curriculumModule__number" aria-hidden="true">{padNumber(mi + 1)}</span>
                              <span className="curriculumModule__summary">
                                <span className="curriculumModule__title">{m.title || m.heading}</span>
                                <span className="curriculumModule__meta">
                                  <span>{lessons.length} {lessons.length === 1 ? 'lesson' : 'lessons'}</span>
                                  {m.duration ? (
                                    <span className="curriculumModule__duration">
                                      <IconClock width={13} height={13} aria-hidden="true" />
                                      {m.duration}
                                    </span>
                                  ) : null}
                                  {!isApiCourse && (quizCount > 0 || assignmentCount > 0) ? (
                                    <span>
                                      {quizCount} {quizCount === 1 ? 'quiz' : 'quizzes'} &middot; {assignmentCount} {assignmentCount === 1 ? 'assignment' : 'assignments'}
                                    </span>
                                  ) : null}
                                </span>
                              </span>
                              {hasCompletionData && lessons.length > 0 ? (
                                <span className={`curriculumModule__progress ${moduleDone ? 'is-done' : ''}`}>
                                  {moduleDone ? <IconCheck width={13} height={13} aria-hidden="true" /> : null}
                                  {moduleCompleted}/{lessons.length}
                                  <span className="srOnly"> lessons completed</span>
                                </span>
                              ) : null}
                              <span className="curriculumModule__chevron" aria-hidden="true">
                                <IconChevronDown width={18} height={18} />
                              </span>
                            </button>
                          </h3>

                          <div
                            className="curriculumModule__panel"
                            id={panelId}
                            role="region"
                            aria-labelledby={triggerId}
                            aria-hidden={!expanded}
                            inert={expanded ? undefined : true}
                          >
                            <div className="curriculumModule__panelInner">
                              {m.description ? (
                                <p className="curriculumModule__description">{m.description}</p>
                              ) : null}
                              {lessons.length > 0 ? (
                                <ol className="curriculumLessonList">
                                  {lessons.map((l, li) => {
                                    const LessonIcon = lessonIconFor(l.contentType);
                                    const lessonComplete = hasCompletionData && completedLessonIds.includes(l.id);
                                    return (
                                      <li className="curriculumLesson" key={l.id || li}>
                                        <span className="curriculumLesson__icon" aria-hidden="true">
                                          <LessonIcon width={16} height={16} />
                                        </span>
                                        <span className="curriculumLesson__body">
                                          <span className="curriculumLesson__title">{l.title || l.heading}</span>
                                          {isApiCourse && l.description ? (
                                            <span className="curriculumLesson__desc">{l.description}</span>
                                          ) : null}
                                        </span>
                                        <span className="curriculumLesson__meta">
                                          {l.duration ? (
                                            <span className="curriculumLesson__duration">
                                              <IconClock width={13} height={13} aria-hidden="true" />
                                              {l.duration}
                                            </span>
                                          ) : null}
                                          {hasCompletionData && lessonComplete ? (
                                            <span className="curriculumLesson__status is-complete">
                                              <IconCheck width={13} height={13} aria-hidden="true" />
                                              <span className="srOnly">Completed</span>
                                            </span>
                                          ) : curriculumGated ? (
                                            <span
                                              className="curriculumLesson__status is-locked"
                                              title="Unlocks after enrollment"
                                            >
                                              <IconLock width={13} height={13} aria-hidden="true" />
                                              <span className="srOnly">Available after enrollment</span>
                                            </span>
                                          ) : null}
                                        </span>
                                      </li>
                                    );
                                  })}
                                </ol>
                              ) : (
                                <p className="panelEmpty">No lessons in this module yet.</p>
                              )}
                            </div>
                          </div>
                        </article>
                      );
                    })}
                  </div>
                </>
              )}
            </section>
          ) : null}

          {activeTab === "reviews" ? (
            <section className="reviewsTab">
              <div className="panelHead">
                <p className="panelEyebrow">Student feedback</p>
                <h2>Reviews</h2>
              </div>
              {isApiCourse ? (
                <CourseReviews
                  courseId={source.id}
                  token={token}
                  user={user}
                  enrollment={enrollment}
                  enrollmentLoading={enrollmentLoading}
                  enrollmentChecked={enrollmentChecked}
                  onSummaryChange={handleReviewSummary}
                />
              ) : (
                <p className="panelEmpty">
                  {reviews.length > 0
                    ? `${reviews.length} review(s)`
                    : "No reviews yet."}
                </p>
              )}
            </section>
          ) : null}

          {activeTab === "qa" ? (
            <section className="qaTab">
              <div className="panelHead">
                <p className="panelEyebrow">Community</p>
                <h2>Questions &amp; answers</h2>
              </div>
              {isApiCourse ? (
                <CourseQuestions
                  courseId={source.id}
                  token={token}
                  user={user}
                  enrollment={enrollment}
                  enrollmentLoading={enrollmentLoading}
                  enrollmentChecked={enrollmentChecked}
                />
              ) : (
                qas.length > 0
                  ? qas.map((qa, i) => <p className="panelEmpty" key={i}>{qa.q}</p>)
                  : <p className="panelEmpty">No questions yet.</p>
              )}
            </section>
          ) : null}
        </div>
      </div>

      <aside className="right courseEnrollCard" aria-label="Enrollment">
        <div className="enrollCard__head">
          <p className="enrollCard__eyebrow">
            {isApiCourse ? (enrollment ? 'Your enrollment' : 'Course enrollment') : 'Enrollment'}
          </p>
          <p className="enrollCard__price">{priceLabel}</p>
          {isApiCourse && enrollment ? (
            <span className="enrollCard__badge">
              <IconCheck width={13} height={13} aria-hidden="true" /> Enrolled
            </span>
          ) : null}
        </div>

        <div className="enrollCard__action">
          {isApiCourse ? (
            apiEnrollControl
          ) : isCourseEnrolled ? (
            <Link className="cdBtn cdBtn--primary" to="/courseplayer">
              Go to course <IconArrowRight width={17} height={17} />
            </Link>
          ) : (
            <Link className="cdBtn cdBtn--primary" to="/checkout">
              Enroll now <IconArrowRight width={17} height={17} />
            </Link>
          )}
        </div>

        <div className="enrollCard__includes">
          <h4>This course includes</h4>
          <ul>
            <li>
              <span className="includeIcon" aria-hidden="true"><IconLayers width={17} height={17} /></span>
              <span><strong>{modules.length}</strong> {modules.length === 1 ? 'module' : 'modules'}</span>
            </li>
            <li>
              <span className="includeIcon" aria-hidden="true"><IconBook width={17} height={17} /></span>
              <span><strong>{totalLessons}</strong> {totalLessons === 1 ? 'lesson' : 'lessons'}</span>
            </li>
            <li>
              <span className="includeIcon" aria-hidden="true"><IconShield width={17} height={17} /></span>
              <span>Lifetime access</span>
            </li>
          </ul>
        </div>

        {isApiCourse ? (
          <div className="enrollCard__assurance">
            <IconAward width={18} height={18} aria-hidden="true" />
            <p>Structured lessons, progress tracking and a certificate when you complete the course.</p>
          </div>
        ) : null}
      </aside>
    </main>
    {isApiCourse ? (
      <section className="relatedCourses" aria-labelledby="related-courses-title">
        <div className="relatedHead">
          <div>
            <p className="relatedEyebrow">Keep exploring</p>
            <h3 id="related-courses-title">Related courses</h3>
          </div>
          {relatedLoading ? (
            <p className="relatedState">Loading related courses...</p>
          ) : null}
        </div>

        {!relatedLoading && relatedError ? (
          <div className="relatedState relatedState--error">
            <p role="alert">{relatedError}</p>
            <button
              type="button"
              className="secondaryBtn"
              onClick={() => setRelatedReloadKey((key) => key + 1)}
            >
              Try again
            </button>
          </div>
        ) : null}

        {!relatedLoading && !relatedError && relatedCourses.length === 0 ? (
          <p className="relatedState">No related courses available yet.</p>
        ) : null}

        {!relatedLoading && !relatedError && relatedCourses.length > 0 ? (
          <div className="relatedGrid">
            {relatedCourses.map((related) => {
              const reasons = Array.isArray(related.matchReasons) ? related.matchReasons : [];
              const rating = Number(related.ratingAverage || 0);
              const relatedReviewsCount = Number(related.reviewsCount || 0);

              return (
                <Link
                  to={`/courses/${encodeURIComponent(related.id)}`}
                  className="relatedCard"
                  key={related.id}
                >
                  {related.thumbnail ? (
                    <img src={related.thumbnail} alt={related.title} />
                  ) : (
                    <div className="relatedThumb">No thumbnail</div>
                  )}
                  <div className="relatedBody">
                    <p className="relatedCategory">
                      {related.category ? related.category.name : 'Course'}
                    </p>
                    <h4>{related.title}</h4>
                    <p className="relatedInstructor">
                      by {related.instructor ? related.instructor.name : 'Instructor'}
                    </p>
                    <div className="relatedMetaRow">
                      <span
                        className="relatedRating"
                        aria-label={`Rated ${rating.toFixed(1)} out of 5 from ${relatedReviewsCount} ${relatedReviewsCount === 1 ? 'review' : 'reviews'}`}
                      >
                        <IconStar width={14} height={14} aria-hidden="true" />
                        {rating.toFixed(1)} ({relatedReviewsCount})
                      </span>
                      <span className="relatedPrice">
                        {related.priceCents === 0 ? 'Free' : formatMoney(related.priceCents, related.currency)}
                      </span>
                    </div>
                    {reasons.length > 0 ? (
                      <div className="relatedReasons">
                        {reasons.map((reason) => (
                          <span className="relatedReason" key={reason}>
                            {RELATED_REASON_LABELS[reason] || reason}
                          </span>
                        ))}
                      </div>
                    ) : null}
                  </div>
                </Link>
              );
            })}
          </div>
        ) : null}
      </section>
    ) : null}
    </>
  )
}

export default CourseDetail
