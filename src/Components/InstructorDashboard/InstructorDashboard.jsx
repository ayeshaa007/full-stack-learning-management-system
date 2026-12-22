import React, { useCallback, useContext, useEffect, useState } from 'react'
import './InstructorDashboard.css'
import { useNavigate, useSearchParams } from 'react-router-dom';
import NewCourse from '../NewCourse/NewCourse';
import { CourseContext } from '../../Context/CourseContext';
import { InstructorContext } from '../../Context/InstructorContext';
import { AuthContext } from '../../Context/AuthContext';
import { courseApi } from '../../services/courseApi';
import { communityApi } from '../../services/communityApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime } from '../../utils/money';
import Navbar from '../Navbar/Navbar';

const formatPrice = (cents) => {
  const value = Number(cents) || 0;
  return value === 0 ? 'Free' : `$${(value / 100).toFixed(2)}`;
};

const InstructorDashboard = () => {
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const { token } = useContext(AuthContext);
  const { courses: legacyCourses } = useContext(CourseContext);
  const { currentUser } = useContext(InstructorContext);

  const [activeBar, setActiveBar] = useState(() => (
    searchParams.get('tab') === 'qa' ? 5 : 0
  ));
  const [apiCourses, setApiCourses] = useState([]);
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
    if (activeBar === 5) {
      loadQuestions(questionsPage);
    }
  }, [activeBar, questionsPage, loadQuestions]);

  const tabParam = searchParams.get('tab');

  useEffect(() => {
    if (tabParam === 'qa') {
      setActiveBar(5);
    }
  }, [tabParam]);

  const selectTab = (index) => {
    setActiveBar(index);
    if (index === 5) {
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
      setError('You need to sign in as an instructor to manage courses.');
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');
    try {
      const data = await courseApi.listInstructorCourses(token, {
        per_page: 50,
        sort: 'latest',
      });
      setApiCourses(Array.isArray(data.items) ? data.items : []);
    } catch (err) {
      setApiCourses([]);
      setError(err && err.message ? err.message : 'Unable to load your courses.');
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    loadCourses();
  }, [loadCourses]);

  const clickAdd = () => {
    setActionError('');
    selectTab(4);
  };

  const publishedCount = apiCourses.filter((course) => course.status === 'published').length;
  const draftCount = apiCourses.filter((course) => course.status === 'draft').length;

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

  // Legacy localStorage courses remain untouched for the student/player flows,
  // but the instructor tabs now read and manage courses from the API.
  const legacyMyCourses = currentUser
    ? legacyCourses.filter((c) => c.author === currentUser.name)
    : [];

  const totalStudents = legacyMyCourses.reduce(
    (sum, c) => sum + (c.enrolled ? c.enrolled.length : 0),
    0
  );

  const totalRevenue = legacyMyCourses.reduce((sum, c) => {
    const isPaid = c.pricing && c.pricing.price === "paid";
    const price = isPaid ? parseFloat(c.pricing.dollars) || 0 : 0;
    const enrolledCount = c.enrolled ? c.enrolled.length : 0;
    return sum + price * enrolledCount;
  }, 0);

  const overviewStats = [
    { id: 1, h: "Total courses", v: apiCourses.length },
    { id: 2, h: "Published courses", v: publishedCount },
    { id: 3, h: "Draft courses", v: draftCount },
  ];

  const renderCourseList = (compact = false) => {
    if (loading) {
      return <p style={{ color: "#5B6472" }}>Loading your courses...</p>;
    }

    if (error) {
      return (
        <div className="listState">
          <p style={{ color: "#A5301F" }}>{error}</p>
          <button type="button" className="stateBtn" onClick={loadCourses}>Try again</button>
        </div>
      );
    }

    if (apiCourses.length === 0) {
      return (
        <p style={{ color: "#5B6472" }}>
          You haven't created any courses yet. Click "+ New course" to get started.
        </p>
      );
    }

    if (compact) {
      return apiCourses.slice(0, 5).map((course) => (
        <div className="item" key={course.id}>
          <h4>{course.title}</h4>
          <p>
            {course.status === 'published' ? 'Published' : 'Draft'}
            {' • '}
            {course.modulesCount ?? 0} modules • {course.lessonsCount ?? 0} lessons
          </p>
        </div>
      ));
    }

    return apiCourses.map((course) => (
      <div className="item courseRow" key={course.id}>
        <div className="courseInfo">
          <h4>{course.title}</h4>
          <p>
            {course.category ? course.category.name : 'No category'} • {course.level || 'No level'}
            {' • '}
            {course.modulesCount ?? 0} modules • {course.lessonsCount ?? 0} lessons
          </p>
          <p>
            {formatPrice(course.priceCents)}
            <span className={`statusBadge ${course.status === 'published' ? 'published' : 'draft'}`}>
              {course.status === 'published' ? 'Published' : 'Draft'}
            </span>
          </p>
        </div>
        <div className="courseActions">
          <button
            type="button"
            onClick={() => navigate(`/instructor/courses/${course.id}/edit`)}
          >
            Edit
          </button>
          <button
            type="button"
            disabled={actionBusyId === course.id}
            onClick={() => togglePublish(course)}
          >
            {course.status === 'published' ? 'Unpublish' : 'Publish'}
          </button>
          <button
            type="button"
            className="danger"
            disabled={actionBusyId === course.id}
            onClick={() => handleDelete(course)}
          >
            Delete
          </button>
        </div>
      </div>
    ));
  };

  const renderQuestions = () => {
    if (questionsLoading) {
      return <p style={{ color: "#5B6472" }}>Loading questions...</p>;
    }

    if (questionsError) {
      return (
        <div className="listState">
          <p style={{ color: "#A5301F" }}>{questionsError}</p>
          <button type="button" className="stateBtn" onClick={() => loadQuestions(questionsPage)}>
            Try again
          </button>
        </div>
      );
    }

    if (questions.length === 0) {
      return <p style={{ color: "#5B6472" }}>No questions from your courses yet.</p>;
    }

    return (
      <>
        <div className="qaList">
          {questions.map((question) => {
            const course = apiCourses.find((item) => item.id === question.courseId);
            return (
              <div className="qaCard" key={question.id}>
                <div className="qaMeta">
                  <span>{course ? course.title : (question.courseId || 'Course')}</span>
                  <span>
                    {question.author?.name || 'Student'}
                    {' • '}
                    {formatDateTime(question.createdAt)}
                  </span>
                </div>
                {question.title ? <h4>{question.title}</h4> : null}
                <p className="qaQuestionContent">{question.content}</p>

                <div className="qaAnswers">
                  <p className="qaAnswersTitle">
                    {Number(question.answersCount) || 0} {Number(question.answersCount) === 1 ? 'answer' : 'answers'}
                  </p>
                  {Array.isArray(question.answers) && question.answers.length > 0 ? (
                    question.answers.map((answer) => (
                      <div className="qaAnswer" key={answer.id}>
                        {editingAnswerId === answer.id ? (
                          <form
                            className="qaAnswerForm"
                            onSubmit={(event) => handleAnswerUpdate(event, answer.id)}
                          >
                            <textarea
                              rows={3}
                              maxLength={5000}
                              required
                              aria-label="Edit answer"
                              value={editAnswerContent}
                              onChange={(event) => setEditAnswerContent(event.target.value)}
                            />
                            {editAnswerError ? (
                              <p className="actionError" role="alert">{editAnswerError}</p>
                            ) : null}
                            <div className="qaButtonRow">
                              <button
                                type="submit"
                                disabled={qaBusyId === `edit-${answer.id}`}
                              >
                                {qaBusyId === `edit-${answer.id}` ? 'Saving...' : 'Save answer'}
                              </button>
                              <button type="button" onClick={cancelAnswerEdit}>
                                Cancel
                              </button>
                            </div>
                          </form>
                        ) : (
                          <>
                            <p className="qaAnswerMeta">
                              <strong>{answer.author?.name || 'Instructor'}</strong>
                              {' • '}
                              {formatDateTime(answer.updatedAt || answer.createdAt)}
                            </p>
                            <p className="qaAnswerContent">{answer.content}</p>
                            {answer.canEdit || answer.canDelete ? (
                              <div className="courseActions">
                                {answer.canEdit ? (
                                  <button
                                    type="button"
                                    onClick={() => startAnswerEdit(answer)}
                                    disabled={qaBusyId === `delete-${answer.id}`}
                                  >
                                    Edit
                                  </button>
                                ) : null}
                                {answer.canDelete ? (
                                  <button
                                    type="button"
                                    className="danger"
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
                    <p className="qaMuted">No answers yet.</p>
                  )}
                </div>

                <form
                  className="qaAnswerForm"
                  onSubmit={(event) => handleAnswerSubmit(event, question)}
                >
                  <textarea
                    rows={3}
                    maxLength={5000}
                    required
                    placeholder="Write an answer..."
                    aria-label={`Answer question: ${question.title || question.content}`}
                    value={answerDrafts[question.id] || ''}
                    onChange={(event) => setAnswerDrafts((previous) => ({
                      ...previous,
                      [question.id]: event.target.value,
                    }))}
                  />
                  <div className="qaButtonRow">
                    <button
                      type="submit"
                      disabled={qaBusyId === `answer-${question.id}`}
                    >
                      {qaBusyId === `answer-${question.id}` ? 'Posting...' : 'Post answer'}
                    </button>
                  </div>
                </form>
              </div>
            );
          })}
        </div>

        {questionsPagination && questionsPagination.lastPage > 1 ? (
          <div className="qaPagination">
            <button
              type="button"
              className="stateBtn"
              disabled={questionsPage <= 1 || questionsLoading}
              onClick={() => setQuestionsPage((page) => Math.max(1, page - 1))}
            >
              Previous
            </button>
            <span>Page {questionsPagination.currentPage} of {questionsPagination.lastPage}</span>
            <button
              type="button"
              className="stateBtn"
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
    <>
    <Navbar />
    <div className='instructorDashboard'>
      <div className="left">
        <ul>
          <li className={activeBar == 0 ? "activeBar" : ""} onClick={() => selectTab(0)}>■ Overview</li>
          <li className={activeBar == 1 || activeBar == 4 ? "activeBar" : ""} onClick={() => selectTab(1)}>■ My courses</li>
          <li className={activeBar == 2 ? "activeBar" : ""} onClick={() => selectTab(2)}>■ Students</li>
          <li className={activeBar == 3 ? "activeBar" : ""} onClick={() => selectTab(3)}>■ Earnings </li>
          <li className={activeBar == 5 ? "activeBar" : ""} onClick={() => selectTab(5)}>
            ■ Q&amp;A
          </li>
        </ul>
      </div>


      <div className="right">

        {activeBar == 0 ? <>
          <div className="instrHead">
            <h3>Instructor overview</h3>
            <button onClick={clickAdd}>+ New course</button>
          </div>
          <div className="instRow">
            {overviewStats.map((item) => (
              <div className="item" key={item.id}>
                <p>{item.h}</p>
                <span>{item.v}</span>
              </div>
            ))}
          </div>

          <div className="instCourses">
            <h3>My Courses</h3>
            {renderCourseList(true)}
          </div>
        </> : null}

        {activeBar == 1 ? <>
          <div className="instrHead">
            <h3>My courses</h3>
            <button onClick={clickAdd}>+ New course</button>
          </div>
          {actionError ? <p className="actionError">{actionError}</p> : null}
          <div className="instCourses">
            {renderCourseList(false)}
          </div>
        </> : null}

        {activeBar == 2 ? <>
          <h3>Students</h3>
          <div className="instCourses">
            {totalStudents === 0 ? (
              <p style={{ color: "#5B6472" }}>No students enrolled in your courses yet.</p>
            ) : (
              legacyMyCourses.map((c, i) =>
                c.enrolled.length > 0 ? (
                  <div className="item" key={i}>
                    <h4>{c.basics.title}</h4>
                    {c.enrolled.map((s, j) => (
                      <p key={j}>{s.name} • {s.email}</p>
                    ))}
                  </div>
                ) : null
              )
            )}
          </div>
        </> : null}

        {activeBar == 3 ? <>
          <h3>Earnings</h3>
          <div className="instRow">
            <div className="item">
              <p>Estimated revenue</p>
              <span>${totalRevenue.toFixed(2)}</span>
            </div>
            <div className="item">
              <p>Enrolled students</p>
              <span>{totalStudents}</span>
            </div>
          </div>
          <div className="instCourses">
            {legacyMyCourses.length === 0 ? (
              <p style={{ color: "#5B6472" }}>Publish a course to start earning.</p>
            ) : (
              legacyMyCourses.map((c, i) => {
                const isPaid = c.pricing && c.pricing.price === "paid";
                const dollars = parseFloat(c.pricing.dollars) || 0;
                const earned = isPaid ? dollars * c.enrolled.length : 0;
                return (
                  <div className="item" key={i}>
                    <h4>{c.basics.title}</h4>
                    <p>{isPaid ? `$${dollars} × ${c.enrolled.length} students = $${earned.toFixed(2)}` : "Free course"}</p>
                  </div>
                );
              })
            )}
          </div>
        </> : null}

        {activeBar == 4 ? <NewCourse/> : null}

        {activeBar == 5 ? <>
          <div className="instrHead">
            <h3>Q&amp;A</h3>
          </div>
          {qaSuccess ? <p className="actionSuccess" role="status">{qaSuccess}</p> : null}
          {qaActionError ? <p className="actionError" role="alert">{qaActionError}</p> : null}
          <div className="instCourses qaWrapper">
            {renderQuestions()}
          </div>
        </> : null}

      </div>

    </div>
    </>
  )
}

export default InstructorDashboard
