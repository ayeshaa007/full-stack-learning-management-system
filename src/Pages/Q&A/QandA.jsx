import React, { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom';
import './QandA.css'
import Navbar from '../../Components/Navbar/Navbar';
import { courseApi } from '../../services/courseApi';
import { communityApi } from '../../services/communityApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime } from '../../utils/money';

const QandA = () => {
  const [courses, setCourses] = useState([]);
  const [coursesLoading, setCoursesLoading] = useState(true);
  const [coursesError, setCoursesError] = useState('');
  const [selectedCourseId, setSelectedCourseId] = useState('');
  const [questions, setQuestions] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [page, setPage] = useState(1);
  const [questionsRefreshKey, setQuestionsRefreshKey] = useState(0);
  const [questionsLoading, setQuestionsLoading] = useState(false);
  const [questionsError, setQuestionsError] = useState('');
  const [clickId, setClickId] = useState(null);
  const [searchVal, setSearchVal] = useState('');

  const loadCourses = useCallback(async () => {
    setCoursesLoading(true);
    setCoursesError('');

    try {
      const data = await courseApi.getCourses({ per_page: 50, sort: 'latest' });
      const items = data && Array.isArray(data.items) ? data.items : [];
      setCourses(items);
      setSelectedCourseId((current) => {
        if (current && items.some((course) => course.id === current)) return current;
        return items.length > 0 ? items[0].id : '';
      });
    } catch (err) {
      setCourses([]);
      setCoursesError(getApiErrorMessage(err, 'Unable to load published courses.'));
    } finally {
      setCoursesLoading(false);
    }
  }, []);

  useEffect(() => {
    loadCourses();
  }, [loadCourses]);

  useEffect(() => {
    let cancelled = false;

    if (!selectedCourseId) {
      setQuestions([]);
      setPagination(null);
      setQuestionsLoading(false);
      return undefined;
    }

    setQuestionsLoading(true);
    setQuestionsError('');
    setClickId(null);

    communityApi
      .listCourseQuestions(selectedCourseId, { page, per_page: 20 })
      .then((data) => {
        if (cancelled) return;
        setQuestions(data && Array.isArray(data.items) ? data.items : []);
        setPagination(data && data.pagination ? data.pagination : null);
      })
      .catch((err) => {
        if (cancelled) return;
        setQuestions([]);
        setPagination(null);
        setQuestionsError(getApiErrorMessage(err, 'Unable to load course questions.'));
      })
      .finally(() => {
        if (!cancelled) setQuestionsLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [selectedCourseId, page, questionsRefreshKey]);

  const handleCourseChange = (value) => {
    setSelectedCourseId(value);
    setPage(1);
    setSearchVal('');
  };

  const term = searchVal.trim().toLowerCase();
  const filteredQuestions = term
    ? questions.filter((item) => {
      const fields = [item.title, item.content, item.author ? item.author.name : ''];
      return fields.some((value) => String(value || '').toLowerCase().includes(term));
    })
    : questions;

  const selectedCourse = courses.find((course) => course.id === selectedCourseId);
  const searchLabel = selectedCourse ? selectedCourse.title.replace(/^Search\s+/i, '') : '';

  const aClick = (itemId) => {
    setClickId((current) => (current === itemId ? null : itemId));
  };

  return (
    <div className='qAndA'>
      <Navbar />
      <div className="qaHeader">
        <h2>Course Q&amp;A</h2>
        <p>Browse public questions and answers from published courses.</p>
      </div>

      {coursesLoading ? (
        <p className="qaState">Loading courses...</p>
      ) : coursesError ? (
        <div className="qaState">
          <p className="qaStateError" role="alert">{coursesError}</p>
          <button type="button" className="stateBtn" onClick={loadCourses}>Try again</button>
        </div>
      ) : courses.length === 0 ? (
        <p className="qaState">No published courses are available yet.</p>
      ) : (
        <>
          <div className="search">
            <select
              value={selectedCourseId}
              onChange={(event) => handleCourseChange(event.target.value)}
              aria-label="Select a course"
            >
              {courses.map((course) => (
                <option key={course.id} value={course.id}>{course.title}</option>
              ))}
            </select>
            <form onSubmit={(event) => event.preventDefault()}>
              <input
                type="text"
                placeholder={`Search questions${searchLabel ? ` in ${searchLabel}` : ''}...`}
                value={searchVal}
                onChange={(event) => setSearchVal(event.target.value)}
                aria-label="Search questions in the selected course"
              />
              <button type="submit">Search</button>
            </form>
          </div>

          {questionsLoading ? (
            <p className="qaState">Loading questions...</p>
          ) : questionsError ? (
            <div className="qaState">
              <p className="qaStateError" role="alert">{questionsError}</p>
              <button
                type="button"
                className="stateBtn"
                onClick={() => setQuestionsRefreshKey((key) => key + 1)}
              >
                Try again
              </button>
            </div>
          ) : filteredQuestions.length === 0 ? (
            <p className="qaState">
              {questions.length === 0
                ? 'No questions yet for this course. Open the course page to ask a question.'
                : 'No questions match your search.'}
            </p>
          ) : (
            <div className="qList">
              {filteredQuestions.map((item) => (
                <div className="qItem" key={item.id}>
                  <h4>
                    {item.title || (item.content
                      ? `${item.content.slice(0, 90)}${item.content.length > 90 ? '...' : ''}`
                      : 'Question')}
                  </h4>
                  {item.title ? <p>{item.content}</p> : null}
                  <p>
                    {item.author?.name || 'Student'} • {formatDateTime(item.createdAt)} —{' '}
                    <span onClick={() => aClick(item.id)}>
                      {Number(item.answersCount) || 0} {(Number(item.answersCount) || 0) === 1 ? 'answer' : 'answers'}
                    </span>
                  </p>

                  {clickId === item.id ? (
                    <div className="alist">
                      <h4>Answers</h4>
                      {Array.isArray(item.answers) && item.answers.length > 0 ? (
                        item.answers.map((answer, index) => (
                          <p key={answer.id || index}>
                            <b>{answer.author?.name || 'Instructor'}:</b> {answer.content}
                          </p>
                        ))
                      ) : (
                        <p>No answers yet.</p>
                      )}
                    </div>
                  ) : null}
                </div>
              ))}
            </div>
          )}

          {!questionsLoading && !questionsError && pagination && pagination.lastPage > 1 ? (
            <div className="qaPagination">
              <button
                type="button"
                disabled={page <= 1}
                onClick={() => setPage((current) => Math.max(1, current - 1))}
              >
                Previous
              </button>
              <span>Page {pagination.currentPage} of {pagination.lastPage}</span>
              <button
                type="button"
                disabled={page >= pagination.lastPage}
                onClick={() => setPage((current) => current + 1)}
              >
                Next
              </button>
            </div>
          ) : null}

          {selectedCourseId ? (
            <p className="qaCourseLink">
              <Link to={`/courses/${selectedCourseId}`}>
                Open this course to ask a question or read its reviews
              </Link>
            </p>
          ) : null}
        </>
      )}
    </div>
  )
}

export default QandA
