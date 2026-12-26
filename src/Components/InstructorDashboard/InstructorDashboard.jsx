import React, { useCallback, useContext, useEffect, useState } from 'react';
import './InstructorDashboard.css';
import { useNavigate, useSearchParams } from 'react-router-dom';
import NewCourse from '../NewCourse/NewCourse';
import InstructorAcademics from '../Academics/InstructorAcademics';
import { AuthContext } from '../../Context/AuthContext';
import { courseApi } from '../../services/courseApi';
import { communityApi } from '../../services/communityApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime, formatMoney } from '../../utils/money';
import DashboardShell from '../ui/DashboardShell';
import { MetricBar, SectionCard, StatCard, StatusPill } from '../ui/DashboardBits';
import { BarChart } from '../ui/Charts';
import EmptyState from '../ui/EmptyState';
import {
  IconArrowRight,
  IconAward,
  IconBook,
  IconCard,
  IconChart,
  IconCheck,
  IconDashboard,
  IconGraduation,
  IconLayers,
  IconMessage,
  IconPlus,
  IconTrending,
  IconUsers,
} from '../ui/Icons';

const OVERVIEW_TAB = 0;
const COURSES_TAB = 1;
const STUDENTS_TAB = 2;
const EARNINGS_TAB = 3;
const NEW_COURSE_TAB = 4;
const QA_TAB = 5;
const ACADEMICS_TAB = 6;

const EMPTY_ANALYTICS = {
  stats: {
    totalCourses: 0,
    publishedCourses: 0,
    draftCourses: 0,
    totalModules: 0,
    totalLessons: 0,
    totalEnrollments: 0,
    uniqueStudents: 0,
    completedEnrollments: 0,
    totalRevenueCents: 0,
    currency: 'USD',
  },
  courses: [],
  students: [],
  recentStudents: [],
};

const formatPrice = (cents, currency = 'USD') => {
  const value = Number(cents) || 0;
  return value === 0 ? 'Free' : formatMoney(value, currency);
};

const statusLabel = (status) => {
  if (status === 'published') return 'Published';
  if (status === 'draft') return 'Draft';
  if (status === 'completed') return 'Completed';
  if (status === 'active') return 'Active';
  return status ? String(status) : 'Unknown';
};

const statusTone = (status) => {
  if (status === 'published' || status === 'completed') return 'forest';
  if (status === 'draft' || status === 'active') return 'gold';
  return 'neutral';
};

const InstructorDashboard = () => {
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const { token, user } = useContext(AuthContext);

  const [activeBar, setActiveBar] = useState(() => (
    searchParams.get('tab') === 'qa' ? QA_TAB : OVERVIEW_TAB
  ));
  const [apiCourses, setApiCourses] = useState([]);
  const [analytics, setAnalytics] = useState(EMPTY_ANALYTICS);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [actionError, setActionError] = useState('');
  const [actionBusyId, setActionBusyId] = useState(null);

  const [questions, setQuestions] = useState([]);
  const [questionsPagination, setQuestionsPagination] = useState(null);
  const [questionsPage, setQuestionsPage] = useState(1);
  const [questionsLoading, setQuestionsLoading] = useState(false);
  const [questionsError, setQuestionsError] = useState('');
  const [qaActionError, setQaActionError] = useState('');
  const [qaSuccess, setQaSuccess] = useState('');
  const [answerDrafts, setAnswerDrafts] = useState({});
  const [qaBusyId, setQaBusyId] = useState(null);
  const [editingAnswerId, setEditingAnswerId] = useState(null);
  const [editAnswerContent, setEditAnswerContent] = useState('');
  const [editAnswerError, setEditAnswerError] = useState('');

  const loadQuestions = useCallback(async (page = 1) => {
    if (!token) {
      setQuestions([]);
      setQuestionsPagination(null);
      setQuestionsError('You need to sign in as an instructor to manage questions.');
      setQuestionsLoading(false);
      return;
    }

    setQuestionsLoading(true);
    setQuestionsError('');

    try {
      const data = await communityApi.listInstructorQuestions(token, {
        page,
        per_page: 10,
      });
      setQuestions(data && Array.isArray(data.items) ? data.items : []);
      setQuestionsPagination(data && data.pagination ? data.pagination : null);
    } catch (err) {
      setQuestions([]);
      setQuestionsPagination(null);
      setQuestionsError(getApiErrorMessage(err, 'Unable to load student questions.'));
    } finally {
      setQuestionsLoading(false);
    }
  }, [token]);

  useEffect(() => {
    if (activeBar === QA_TAB) {
      loadQuestions(questionsPage);
    }
  }, [activeBar, questionsPage, loadQuestions]);

  const tabParam = searchParams.get('tab');

  useEffect(() => {
    if (tabParam === 'qa') {
      setActiveBar(QA_TAB);
    }
  }, [tabParam]);

  const selectTab = (index) => {
    setActiveBar(index);
    if (index === QA_TAB) {
      setQuestionsPage(1);
      setSearchParams({ tab: 'qa' }, { replace: true });
    } else if (searchParams.get('tab')) {
      setSearchParams({}, { replace: true });
    }
  };

  const handleAnswerSubmit = async (event, question) => {
    event.preventDefault();
    if (!token || qaBusyId) return;

    const content = String(answerDrafts[question.id] || '').trim();
    setQaActionError('');
    setQaSuccess('');

    if (!content) {
      setQaActionError('Answer content is required.');
      return;
    }

    setQaBusyId(`answer-${question.id}`);

    try {
      await communityApi.createInstructorAnswer(token, question.id, content);
      setAnswerDrafts((previous) => ({ ...previous, [question.id]: '' }));
      setQaSuccess('Answer posted successfully.');
      await loadQuestions(questionsPage);
    } catch (err) {
      setQaActionError(getApiErrorMessage(err, 'Unable to post answer.'));
    } finally {
      setQaBusyId(null);
    }
  };

  const startAnswerEdit = (answer) => {
    setEditingAnswerId(answer.id);
    setEditAnswerContent(answer.content || '');
    setEditAnswerError('');
    setQaActionError('');
    setQaSuccess('');
  };

  const cancelAnswerEdit = () => {
    setEditingAnswerId(null);
    setEditAnswerContent('');
    setEditAnswerError('');
  };

  const handleAnswerUpdate = async (event, answerId) => {
    event.preventDefault();
    if (!token || qaBusyId) return;

    const content = String(editAnswerContent || '').trim();
    setEditAnswerError('');
    setQaActionError('');
    setQaSuccess('');

    if (!content) {
      setEditAnswerError('Answer content is required.');
      return;
    }

    setQaBusyId(`edit-${answerId}`);

    try {
      await communityApi.updateInstructorAnswer(token, answerId, content);
      setEditingAnswerId(null);
      setEditAnswerContent('');
      setQaSuccess('Answer updated successfully.');
      await loadQuestions(questionsPage);
    } catch (err) {
      setEditAnswerError(getApiErrorMessage(err, 'Unable to update answer.'));
    } finally {
      setQaBusyId(null);
    }
  };

  const handleAnswerDelete = async (answer) => {
    if (!token || qaBusyId) return;
    if (!window.confirm('Delete this answer?')) return;

    setQaBusyId(`delete-${answer.id}`);
    setQaActionError('');
    setQaSuccess('');

    try {
      await communityApi.deleteInstructorAnswer(token, answer.id);
      if (editingAnswerId === answer.id) cancelAnswerEdit();
      setQaSuccess('Answer deleted successfully.');
      await loadQuestions(questionsPage);
    } catch (err) {
      setQaActionError(getApiErrorMessage(err, 'Unable to delete answer.'));
    } finally {
      setQaBusyId(null);
    }
  };

  const loadCourses = useCallback(async () => {
    if (!token) {
      setApiCourses([]);
      setAnalytics(EMPTY_ANALYTICS);
      setError('You need to sign in as an instructor to manage courses.');
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');
    try {
      const data = await courseApi.getInstructorAnalytics(token);
      const safe = {
        stats: { ...EMPTY_ANALYTICS.stats, ...(data && data.stats ? data.stats : {}) },
        courses: data && Array.isArray(data.courses) ? data.courses : [],
        students: data && Array.isArray(data.students) ? data.students : [],
        recentStudents: data && Array.isArray(data.recentStudents) ? data.recentStudents : [],
      };
      setAnalytics(safe);
      setApiCourses(safe.courses);
    } catch (err) {
      setApiCourses([]);
      setAnalytics(EMPTY_ANALYTICS);
      setError(getApiErrorMessage(err, 'Unable to load your instructor analytics.'));
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    loadCourses();
  }, [loadCourses]);

  const clickAdd = () => {
    setActionError('');
    selectTab(NEW_COURSE_TAB);
  };

  const togglePublish = async (course) => {
    if (actionBusyId) return;
    setActionError('');
    setActionBusyId(course.id);
    try {
      await courseApi.updateInstructorCourse(token, course.id, {
        status: course.status === 'published' ? 'draft' : 'published',
      });
      await loadCourses();
    } catch (err) {
      setActionError(err && err.message ? err.message : 'Unable to update the course status.');
    } finally {
      setActionBusyId(null);
    }
  };

  const handleDelete = async (course) => {
    if (actionBusyId) return;
    if (!window.confirm(`Delete course "${course.title}"? This cannot be undone.`)) return;
    setActionError('');
    setActionBusyId(course.id);
    try {
      await courseApi.deleteInstructorCourse(token, course.id);
      await loadCourses();
    } catch (err) {
      setActionError(err && err.message ? err.message : 'Unable to delete this course.');
    } finally {
      setActionBusyId(null);
    }
  };

  const stats = analytics.stats;
  const currency = stats.currency || 'USD';
  const courses = apiCourses;

  const enrollmentChartData = analytics.courses
    .slice()
    .sort((a, b) => (Number(b.enrollmentsCount) || 0) - (Number(a.enrollmentsCount) || 0))
    .slice(0, 6)
    .map((course) => ({
      label: course.title ? course.title.slice(0, 18) : 'Course',
      value: Number(course.enrollmentsCount) || 0,
    }));

  const revenueChartData = analytics.courses
    .filter((course) => Number(course.revenueCents) > 0)
    .slice()
    .sort((a, b) => Number(b.revenueCents) - Number(a.revenueCents))
    .slice(0, 6)
    .map((course) => ({
      label: course.title ? course.title.slice(0, 18) : 'Course',
      value: Math.round((Number(course.revenueCents) || 0) / 100),
    }));

  const navItems = [
    { key: OVERVIEW_TAB, label: 'Overview', icon: <IconDashboard /> },
    {
      key: COURSES_TAB,
      label: 'My courses',
      icon: <IconBook />,
      badge: stats.totalCourses > 0 ? stats.totalCourses : null,
    },
    {
      key: STUDENTS_TAB,
      label: 'Students',
      icon: <IconUsers />,
      badge: stats.uniqueStudents > 0 ? stats.uniqueStudents : null,
    },
    { key: EARNINGS_TAB, label: 'Earnings', icon: <IconCard /> },
    {
      key: QA_TAB,
      label: 'Q&A',
      icon: <IconMessage />,
      badge: Number(questionsPagination?.total) > 0 && activeBar === QA_TAB
        ? questionsPagination.total
        : null,
    },
    { key: ACADEMICS_TAB, label: 'Academics', icon: <IconGraduation /> },
  ];

  const headerCopy = (() => {
    if (activeBar === OVERVIEW_TAB) {
      return {
        title: `Welcome back, ${user?.name || 'Instructor'}`,
        description: 'Track enrollment, learner progress and verified revenue across the courses you teach.',
      };
    }
    if (activeBar === COURSES_TAB) {
      return {
        title: 'My courses',
        description: 'Manage the courses you own — publish, edit content, or remove drafts.',
      };
    }
    if (activeBar === STUDENTS_TAB) {
      return {
        title: 'Students',
        description: 'Every enrollment across your courses, with lesson progress from real completions.',
      };
    }
    if (activeBar === EARNINGS_TAB) {
      return {
        title: 'Earnings',
        description: 'Verified revenue only counts succeeded payments tied to your course orders.',
      };
    }
    if (activeBar === NEW_COURSE_TAB) {
      return {
        title: 'New course',
        description: 'Build a course outline and publish it when your lessons are ready.',
      };
    }
    if (activeBar === ACADEMICS_TAB) {
      return {
        title: 'Academics',
        description: 'Assignments, assessments, question banks, attendance, gradebook, resources, schedules, announcements and prerequisites.',
      };
    }
    return {
      title: 'Questions & answers',
      description: 'Respond to student questions from the courses you teach.',
    };
  })();

  const renderCourseRows = (compact = false) => {
    if (loading) {
      return (
        <div className="dashSkeletonStack" aria-hidden="true">
          <span className="ui-skeleton dashSkeletonLine" />
          <span className="ui-skeleton dashSkeletonLine" />
          <span className="ui-skeleton dashSkeletonLine" />
        </div>
      );
    }

    if (error) {
      return (
        <div className="dashAlert" role="alert">
          <p>{error}</p>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={loadCourses}>
            Try again
          </button>
        </div>
      );
    }

    if (courses.length === 0) {
      return (
        <EmptyState
          icon={<IconBook />}
          title="You haven't created any courses yet"
          action={(
            <button type="button" className="ui-btn ui-btn--primary ui-btn--sm" onClick={clickAdd}>
              <IconPlus /> Create your first course
            </button>
          )}
        >
          Courses you create will appear here with enrollment, rating and revenue insights.
        </EmptyState>
      );
    }

    if (compact) {
      return (
        <ul className="dashList">
          {courses.slice(0, 5).map((course) => (
            <li className="dashListRow" key={course.id}>
              <div className="dashListRow__main">
                <strong>{course.title}</strong>
                <span>
                  {course.modulesCount ?? 0} modules · {course.lessonsCount ?? 0} lessons
                  {course.courseCode ? ` · ${course.courseCode}` : ''}
                </span>
              </div>
              <div className="dashListRow__meta">
                <StatusPill status={course.status === 'published' ? 'forest' : 'gold'}>
                  {statusLabel(course.status)}
                </StatusPill>
                <div>{Number(course.enrollmentsCount) || 0} enrolled</div>
              </div>
            </li>
          ))}
        </ul>
      );
    }

    return (
      <div className="instrCourseList">
        {courses.map((course) => {
          const busy = actionBusyId === course.id;
          const progress = Number(course.averageProgressPercent) || 0;
          return (
            <article className="instrCourseCard" key={course.id}>
              <div className="instrCourseCard__main">
                <div className="instrCourseCard__badges">
                  <StatusPill status={course.status === 'published' ? 'forest' : 'gold'}>
                    {statusLabel(course.status)}
                  </StatusPill>
                  {course.category ? <span className="ui-badge ui-badge--neutral">{course.category.name}</span> : null}
                  {course.courseCode ? <span className="ui-badge ui-badge--neutral">{course.courseCode}</span> : null}
                </div>
                <h3>{course.title}</h3>
                <p className="instrCourseCard__meta">
                  {formatPrice(course.priceCents, course.currency)} · {course.modulesCount ?? 0} modules ·{' '}
                  {course.lessonsCount ?? 0} lessons
                  {Number(course.averageRating) > 0
                    ? ` · ${Number(course.averageRating).toFixed(1)} (${Number(course.reviewsCount) || 0} reviews)`
                    : ' · No reviews yet'}
                </p>
                {course.program || course.semester ? (
                  <p className="instrCourseCard__meta">
                    {course.program ? course.program.name : ''}
                    {course.semester ? ` · ${course.semester.name}` : ''}
                  </p>
                ) : null}
              </div>

              <div className="instrCourseCard__stats">
                <div>
                  <strong>{Number(course.enrollmentsCount) || 0}</strong>
                  <span>Enrolled</span>
                </div>
                <div>
                  <strong>{formatMoney(Number(course.revenueCents) || 0, course.currency || currency)}</strong>
                  <span>Revenue</span>
                </div>
                <div className="instrCourseCard__progress">
                  <div>
                    <strong>{progress}%</strong>
                    <span>Avg. progress</span>
                  </div>
                  <MetricBar value={progress} tone="clay" label={`Average progress for ${course.title}`} />
                </div>
              </div>

              <div className="instrCourseCard__actions">
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  onClick={() => navigate(`/instructor/courses/${course.id}/edit`)}
                >
                  Edit
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  disabled={busy}
                  onClick={() => togglePublish(course)}
                >
                  {course.status === 'published' ? 'Unpublish' : 'Publish'}
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--ghost ui-btn--sm instrDanger"
                  disabled={busy}
                  onClick={() => handleDelete(course)}
                >
                  Delete
                </button>
              </div>
            </article>
          );
        })}
      </div>
    );
  };

  const renderStudents = (list, showCourse = true) => {
    if (!list || list.length === 0) {
      return (
        <EmptyState icon={<IconUsers />} title="No students enrolled yet">
          Once learners enroll in one of your published courses, they will show up here with their
          progress.
        </EmptyState>
      );
    }

    return (
      <ul className="instrStudentList">
        {list.map((student) => (
          <li className="instrStudentRow" key={student.enrollmentId}>
            <span className="instrStudentRow__avatar" aria-hidden="true">
              {(student.studentName || 'S').slice(0, 1).toUpperCase()}
            </span>
            <div className="instrStudentRow__main">
              <strong>{student.studentName}</strong>
              <span>{student.studentEmail}</span>
              {showCourse ? <span className="instrStudentRow__course">{student.courseTitle}</span> : null}
            </div>
            <div className="instrStudentRow__side">
              <StatusPill status={statusTone(student.status)}>{statusLabel(student.status)}</StatusPill>
              <span className="instrStudentRow__progress">
                {Number(student.completedLessons) || 0}/{Number(student.totalLessons) || 0} lessons ·{' '}
                {Number(student.progressPercent) || 0}%
              </span>
              {student.enrolledAt ? (
                <small>Enrolled {formatDateTime(student.enrolledAt)}</small>
              ) : null}
            </div>
          </li>
        ))}
      </ul>
    );
  };

  const renderQuestions = () => {
    if (questionsLoading) {
      return <p className="ui-muted" role="status">Loading questions...</p>;
    }

    if (questionsError) {
      return (
        <div className="dashAlert" role="alert">
          <p>{questionsError}</p>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => loadQuestions(questionsPage)}>
            Try again
          </button>
        </div>
      );
    }

    if (questions.length === 0) {
      return (
        <EmptyState icon={<IconMessage />} title="No questions from your courses yet">
          Student questions from your published courses will appear here for you to answer.
        </EmptyState>
      );
    }

    return (
      <>
        <div className="instrQaList">
          {questions.map((question) => {
            const course = courses.find((item) => item.id === question.courseId);
            return (
              <article className="instrQaCard" key={question.id}>
                <div className="instrQaCard__meta">
                  <span className="ui-badge ui-badge--neutral">
                    {course ? course.title : (question.courseId || 'Course')}
                  </span>
                  <span>
                    {question.author?.name || 'Student'}
                    {' · '}
                    {formatDateTime(question.createdAt)}
                  </span>
                </div>
                {question.title ? <h4>{question.title}</h4> : null}
                <p className="instrQaCard__question">{question.content}</p>

                <div className="instrQaAnswers">
                  <p className="instrQaAnswers__title">
                    {Number(question.answersCount) || 0} {Number(question.answersCount) === 1 ? 'answer' : 'answers'}
                  </p>
                  {Array.isArray(question.answers) && question.answers.length > 0 ? (
                    question.answers.map((answer) => (
                      <div className="instrQaAnswer" key={answer.id}>
                        {editingAnswerId === answer.id ? (
                          <form
                            className="instrQaAnswerForm"
                            onSubmit={(event) => handleAnswerUpdate(event, answer.id)}
                          >
                            <label className="ui-sr-only" htmlFor={`edit-answer-${answer.id}`}>Edit answer</label>
                            <textarea
                              id={`edit-answer-${answer.id}`}
                              className="ui-textarea"
                              rows={3}
                              maxLength={5000}
                              required
                              value={editAnswerContent}
                              onChange={(event) => setEditAnswerContent(event.target.value)}
                            />
                            {editAnswerError ? (
                              <p className="instrInlineError" role="alert">{editAnswerError}</p>
                            ) : null}
                            <div className="instrQaButtons">
                              <button
                                type="submit"
                                className="ui-btn ui-btn--primary ui-btn--sm"
                                disabled={qaBusyId === `edit-${answer.id}`}
                              >
                                {qaBusyId === `edit-${answer.id}` ? 'Saving...' : 'Save answer'}
                              </button>
                              <button
                                type="button"
                                className="ui-btn ui-btn--ghost ui-btn--sm"
                                onClick={cancelAnswerEdit}
                              >
                                Cancel
                              </button>
                            </div>
                          </form>
                        ) : (
                          <>
                            <p className="instrQaAnswer__meta">
                              <strong>{answer.author?.name || 'Instructor'}</strong>
                              {' · '}
                              {formatDateTime(answer.updatedAt || answer.createdAt)}
                            </p>
                            <p className="instrQaAnswer__content">{answer.content}</p>
                            {answer.canEdit || answer.canDelete ? (
                              <div className="instrQaButtons">
                                {answer.canEdit ? (
                                  <button
                                    type="button"
                                    className="ui-btn ui-btn--secondary ui-btn--sm"
                                    onClick={() => startAnswerEdit(answer)}
                                    disabled={qaBusyId === `delete-${answer.id}`}
                                  >
                                    Edit
                                  </button>
                                ) : null}
                                {answer.canDelete ? (
                                  <button
                                    type="button"
                                    className="ui-btn ui-btn--ghost ui-btn--sm instrDanger"
                                    onClick={() => handleAnswerDelete(answer)}
                                    disabled={qaBusyId === `delete-${answer.id}`}
                                  >
                                    {qaBusyId === `delete-${answer.id}` ? 'Deleting...' : 'Delete'}
                                  </button>
                                ) : null}
                              </div>
                            ) : null}
                          </>
                        )}
                      </div>
                    ))
                  ) : (
                    <p className="ui-muted">No answers yet.</p>
                  )}
                </div>

                <form
                  className="instrQaAnswerForm"
                  onSubmit={(event) => handleAnswerSubmit(event, question)}
                >
                  <label className="ui-sr-only" htmlFor={`answer-${question.id}`}>
                    Answer question: {question.title || question.content}
                  </label>
                  <textarea
                    id={`answer-${question.id}`}
                    className="ui-textarea"
                    rows={3}
                    maxLength={5000}
                    required
                    placeholder="Write an answer..."
                    value={answerDrafts[question.id] || ''}
                    onChange={(event) => setAnswerDrafts((previous) => ({
                      ...previous,
                      [question.id]: event.target.value,
                    }))}
                  />
                  <div className="instrQaButtons">
                    <button
                      type="submit"
                      className="ui-btn ui-btn--primary ui-btn--sm"
                      disabled={qaBusyId === `answer-${question.id}`}
                    >
                      {qaBusyId === `answer-${question.id}` ? 'Posting...' : 'Post answer'}
                    </button>
                  </div>
                </form>
              </article>
            );
          })}
        </div>

        {questionsPagination && questionsPagination.lastPage > 1 ? (
          <div className="instrPagination">
            <button
              type="button"
              className="ui-btn ui-btn--secondary ui-btn--sm"
              disabled={questionsPage <= 1 || questionsLoading}
              onClick={() => setQuestionsPage((page) => Math.max(1, page - 1))}
            >
              Previous
            </button>
            <span>Page {questionsPagination.currentPage} of {questionsPagination.lastPage}</span>
            <button
              type="button"
              className="ui-btn ui-btn--secondary ui-btn--sm"
              disabled={questionsPage >= questionsPagination.lastPage || questionsLoading}
              onClick={() => setQuestionsPage((page) => page + 1)}
            >
              Next
            </button>
          </div>
        ) : null}
      </>
    );
  };

  return (
    <DashboardShell
      brandLabel="Instructor workspace"
      identityName={user?.name || 'Instructor'}
      identityMeta="Eduvia faculty"
      navItems={navItems}
      activeKey={activeBar === NEW_COURSE_TAB ? COURSES_TAB : activeBar}
      onSelect={selectTab}
      eyebrow="Instructor workspace"
      title={headerCopy.title}
      description={headerCopy.description}
      actions={activeBar === NEW_COURSE_TAB ? (
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => selectTab(COURSES_TAB)}>
          Back to my courses
        </button>
      ) : activeBar === ACADEMICS_TAB ? (
        <span className="ui-badge ui-badge--neutral">Academic workspace</span>
      ) : (
        <button type="button" className="ui-btn ui-btn--primary ui-btn--sm" onClick={clickAdd}>
          <IconPlus /> New course
        </button>
      )}
      asideNote={(
        <>
          <strong>How earnings are counted</strong>
          Revenue only includes succeeded payments in the platform currency joined to orders for
          your courses.
        </>
      )}
    >
      {error && activeBar !== QA_TAB && activeBar !== NEW_COURSE_TAB && activeBar !== ACADEMICS_TAB ? (
        <div className="dashAlert" role="alert">
          <p>{error}</p>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={loadCourses}>
            Try again
          </button>
        </div>
      ) : null}

      {actionError && activeBar !== QA_TAB && activeBar !== ACADEMICS_TAB ? (
        <div className="dashAlert" role="alert">
          <p>{actionError}</p>
        </div>
      ) : null}

      {activeBar === OVERVIEW_TAB ? (
        <>
          <div className="dashStats">
            <StatCard
              label="Total courses"
              value={stats.totalCourses}
              hint={`${stats.publishedCourses} published · ${stats.draftCourses} in draft`}
              icon={<IconBook />}
            />
            <StatCard
              label="Students"
              value={stats.uniqueStudents}
              hint={`${stats.totalEnrollments} enrollments · ${stats.completedEnrollments} completed`}
              icon={<IconUsers />}
              tone="clay"
            />
            <StatCard
              label="Verified revenue"
              value={formatMoney(stats.totalRevenueCents, currency)}
              hint="From succeeded payments in USD"
              icon={<IconCard />}
              tone="gold"
            />
            <StatCard
              label="Course content"
              value={`${stats.totalModules} / ${stats.totalLessons}`}
              hint="Modules / lessons across all your courses"
              icon={<IconLayers />}
            />
          </div>

          <div className="dashGrid dashGrid--wide">
            <SectionCard
              title="Enrollment by course"
              subtitle="Total enrollments per course, most popular first."
              action={(
                <button type="button" className="ui-btn ui-btn--ghost ui-btn--sm" onClick={() => selectTab(STUDENTS_TAB)}>
                  All students <IconArrowRight />
                </button>
              )}
            >
              {loading ? (
                <div className="dashSkeletonStack" aria-hidden="true">
                  <span className="ui-skeleton dashSkeletonBlock" />
                </div>
              ) : enrollmentChartData.length === 0 ? (
                <EmptyState icon={<IconChart />} title="No course data yet">
                  Publish a course and share it to start collecting enrollments.
                </EmptyState>
              ) : (
                <BarChart data={enrollmentChartData} tone="forest" />
              )}
            </SectionCard>

            <SectionCard
              title="Top courses"
              subtitle="Your most recently created courses."
              action={(
                <button type="button" className="ui-btn ui-btn--ghost ui-btn--sm" onClick={() => selectTab(COURSES_TAB)}>
                  Manage <IconArrowRight />
                </button>
              )}
            >
              {renderCourseRows(true)}
            </SectionCard>
          </div>

          <SectionCard
            title="Recent enrollments"
            subtitle="Latest students to join your courses."
            action={(
              <button type="button" className="ui-btn ui-btn--ghost ui-btn--sm" onClick={() => selectTab(STUDENTS_TAB)}>
                View all <IconArrowRight />
              </button>
            )}
          >
            {loading ? (
              <div className="dashSkeletonStack" aria-hidden="true">
                <span className="ui-skeleton dashSkeletonLine" />
                <span className="ui-skeleton dashSkeletonLine" />
              </div>
            ) : (
              renderStudents(analytics.recentStudents)
            )}
          </SectionCard>
        </>
      ) : null}

      {activeBar === COURSES_TAB ? (
        <SectionCard
          title="Your courses"
          subtitle="Course status, pricing, content volume and average learner progress."
        >
          {renderCourseRows(false)}
        </SectionCard>
      ) : null}

      {activeBar === STUDENTS_TAB ? (
        <SectionCard
          title="Enrolled students"
          subtitle="Progress is calculated from completed lessons over total lessons in each course."
          action={(
            <StatusPill status="neutral">
              {stats.uniqueStudents} {stats.uniqueStudents === 1 ? 'student' : 'students'}
            </StatusPill>
          )}
        >
          {loading ? (
            <div className="dashSkeletonStack" aria-hidden="true">
              <span className="ui-skeleton dashSkeletonLine" />
              <span className="ui-skeleton dashSkeletonLine" />
              <span className="ui-skeleton dashSkeletonLine" />
            </div>
          ) : (
            renderStudents(analytics.students)
          )}
        </SectionCard>
      ) : null}

      {activeBar === EARNINGS_TAB ? (
        <>
          <div className="dashStats dashStats--three">
            <StatCard
              label="Verified revenue"
              value={formatMoney(stats.totalRevenueCents, currency)}
              hint="Succeeded payments for your course orders"
              icon={<IconCard />}
              tone="gold"
            />
            <StatCard
              label="Paid enrollments"
              value={stats.totalEnrollments}
              hint="All enrollments across your courses"
              icon={<IconUsers />}
            />
            <StatCard
              label="Completed learners"
              value={stats.completedEnrollments}
              hint="Students who finished every lesson"
              icon={<IconAward />}
              tone="clay"
            />
          </div>

          <div className="dashGrid dashGrid--wide">
            <SectionCard
              title="Revenue by course"
              subtitle={`Verified succeeded payments in ${currency}.`}
            >
              {revenueChartData.length === 0 ? (
                <EmptyState icon={<IconTrending />} title="No verified revenue yet">
                  Publish a paid course — revenue appears after a payment succeeds.
                </EmptyState>
              ) : (
                <BarChart
                  data={revenueChartData}
                  tone="clay"
                  valueFormatter={(value) => formatMoney(Math.round(value * 100), currency)}
                />
              )}
            </SectionCard>

            <SectionCard title="Course breakdown" subtitle="Enrollment, completion and revenue per course.">
              {courses.length === 0 ? (
                <p className="ui-muted">No courses to break down yet.</p>
              ) : (
                <ul className="dashList">
                  {courses.map((course) => (
                    <li className="dashListRow" key={course.id}>
                      <div className="dashListRow__main">
                        <strong>{course.title}</strong>
                        <span>
                          {Number(course.enrollmentsCount) || 0} enrolled ·{' '}
                          {Number(course.completedEnrollments) || 0} completed
                        </span>
                      </div>
                      <div className="dashListRow__meta">
                        <strong>{formatMoney(Number(course.revenueCents) || 0, course.currency || currency)}</strong>
                        <div>
                          {formatPrice(course.priceCents, course.currency || currency)} list
                        </div>
                      </div>
                    </li>
                  ))}
                </ul>
              )}
            </SectionCard>
          </div>

          <SectionCard
            title="Payout readiness"
            subtitle="Earnings are based on persisted payment records, not estimates."
          >
            <div className="instrCallout">
              <span className="instrCallout__icon" aria-hidden="true"><IconCheck /></span>
              <div>
                <strong>Transparent accounting</strong>
                <p>
                  Only payments with a succeeded status in {currency} are counted. Failed, pending
                  and cancelled payments never appear in revenue totals.
                </p>
              </div>
            </div>
          </SectionCard>
        </>
      ) : null}

      {activeBar === NEW_COURSE_TAB ? (
        <div className="instrNewCourseWrap dashCard">
          <NewCourse />
        </div>
      ) : null}

      {activeBar === ACADEMICS_TAB ? (
        <InstructorAcademics token={token} courses={apiCourses} />
      ) : null}

      {activeBar === QA_TAB ? (
        <>
          {qaSuccess ? (
            <div className="dashAlert dashAlert--success" role="status">
              <p>{qaSuccess}</p>
            </div>
          ) : null}
          {qaActionError ? (
            <div className="dashAlert" role="alert">
              <p>{qaActionError}</p>
            </div>
          ) : null}
          <SectionCard
            title="Student questions"
            subtitle="Answer questions posted on your courses. You can edit or remove your own answers."
            action={(
              <button
                type="button"
                className="ui-btn ui-btn--secondary ui-btn--sm"
                onClick={() => loadQuestions(questionsPage)}
                disabled={questionsLoading}
              >
                Refresh
              </button>
            )}
          >
            {renderQuestions()}
          </SectionCard>
        </>
      ) : null}
    </DashboardShell>
  );
};

export default InstructorDashboard;
