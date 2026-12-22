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
        <div className='courseDetail'>
          <p>Loading course...</p>
        </div>
      </>
    );
  }

  if (error) {
    return (
      <>
        <Navbar />
        <div className='courseDetail'>
          <div>
            <p>{error}</p>
            <Link to="/courses">Back to courses</Link>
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
        <div className='courseDetail'>
          <p>No course selected. Please go back to the course catalog and pick a course.</p>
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

  const isStudent = user?.role === 'student';
  let apiEnrollControl = null;
  if (isApiCourse) {
    if (!user) {
      apiEnrollControl = (
        <Link to="/login" state={{ role: 'stud' }}>
          <button>Enroll now</button>
        </Link>
      );
    } else if (!isStudent) {
      apiEnrollControl = (
        <>
          <button type="button" disabled className="enrollBtn">Enroll now</button>
          <p>Only student accounts can enroll in courses.</p>
        </>
      );
    } else if (enrollmentLoading || !enrollmentChecked) {
      apiEnrollControl = <p>Checking enrollment...</p>;
    } else if (enrollment) {
      apiEnrollControl = (
        <>
          <Link to={`/courseplayer?course=${encodeURIComponent(source.id)}`}>
            <button>Go to course</button>
          </Link>
          {enrollment.status === 'completed' ? (
            <p>Course completed</p>
          ) : (
            <p>{enrollment.progress ? `${enrollment.progress.progressPercent}% complete` : 'Enrolled'}</p>
          )}
        </>
      );
    } else if (source.priceCents > 0) {
      apiEnrollControl = (
        <>
          <Link to={`/checkout?course=${encodeURIComponent(source.id)}`}>
            <button className="enrollBtn">Buy now</button>
          </Link>
          <p>Secure checkout. Course access is granted after payment is verified.</p>
        </>
      );
    } else {
      apiEnrollControl = (
        <button
          type="button"
          className="enrollBtn"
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

  return (
    <>
    <Navbar />
    <div className='courseDetail'>
      <div className="left">
        <p>Home/Courses/{title}</p>
        <h3>{title}</h3>
        <div className="row">
          <p>{isApiCourse ? "Published course" : `${enrolled.length} students`}</p>
          <p>by {author}</p>
          {isApiCourse ? (
            <p className="ratingSummary">
              ★ {Number(source.ratingAverage || 0).toFixed(1)} ({Number(source.reviewsCount || 0)} {Number(source.reviewsCount || 0) === 1 ? 'review' : 'reviews'})
            </p>
          ) : null}
        </div>
        {thumbnail ? (
          <img src={thumbnail} alt={title} />
        ) : null}
        <ul className="row">
          {TABS.map((t) => (
            <li
              key={t.id}
              className={activeTab === t.id ? "active" : ""}
              tabIndex={0}
              onClick={() => selectTab(t.id)}
              onKeyDown={(e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); selectTab(t.id); } }}
            >
              {t.label}
            </li>
          ))}
        </ul>

        {activeTab === "overview" ? (
          <p className='last'>{description}</p>
        ) : null}

        {activeTab === "curriculum" ? (
          <div className="last curriculum">
            {modules.length === 0 ? (
              <p>No modules have been added yet.</p>
            ) : (
              modules.map((m, mi) => {
                const lessons = m.lessons || [];
                const quizCount = m.quizes ? m.quizes.length : 0;
                const assignmentCount = m.assignments ? m.assignments.length : 0;
                return (
                  <div className="cModule" key={m.id || mi}>
                    <div className="cHead">
                      <h4>{m.title || m.heading}</h4>
                      <span>{m.duration}</span>
                    </div>
                    <p>
                      {lessons.length} lessons
                      {!isApiCourse ? ` \u2022 ${quizCount} quizzes \u2022 ${assignmentCount} assignments` : ""}
                    </p>
                    {lessons.map((l, li) => (
                      <div className="cLesson" key={l.id || li}>
                        <span>&#9654; {l.title || l.heading}</span>
                        <span>{l.duration}</span>
                      </div>
                    ))}
                  </div>
                );
              })
            )}
          </div>
        ) : null}

        {activeTab === "reviews" ? (
          isApiCourse ? (
            <div className='last'>
              <CourseReviews
                courseId={source.id}
                token={token}
                user={user}
                enrollment={enrollment}
                enrollmentLoading={enrollmentLoading}
                enrollmentChecked={enrollmentChecked}
                onSummaryChange={handleReviewSummary}
              />
            </div>
          ) : (
            <p className='last'>
              {reviews.length > 0
                ? `${reviews.length} review(s)`
                : "No reviews yet."}
            </p>
          )
        ) : null}

        {activeTab === "qa" ? (
          isApiCourse ? (
            <div className='last'>
              <CourseQuestions
                courseId={source.id}
                token={token}
                user={user}
                enrollment={enrollment}
                enrollmentLoading={enrollmentLoading}
                enrollmentChecked={enrollmentChecked}
              />
            </div>
          ) : (
            <div className='last'>
              {qas.length > 0
                ? qas.map((qa, i) => <p key={i}>{qa.q}</p>)
                : <p>No questions yet.</p>}
            </div>
          )
        ) : null}
      </div>
      <div className="right">
        <h3>{priceLabel}</h3>
        {isApiCourse ? (
          apiEnrollControl
        ) : isEnrolled ? (
          <Link to="/courseplayer"><button>Go to course</button></Link>
        ) : (
          <Link to="/checkout"><button>Enroll now</button></Link>
        )}
        <p>This course includes: </p>
        <p>✓ {modules.length} modules </p>
        <p>✓ {totalLessons} lessons </p>
        <p>✓ Lifetime access</p>
      </div>
    </div>
    {isApiCourse ? (
      <section className="relatedCourses">
        <div className="relatedHead">
          <h3>Related courses</h3>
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
              const reviewsCount = Number(related.reviewsCount || 0);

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
                    <h4>{related.title}</h4>
                    <p>by {related.instructor ? related.instructor.name : 'Instructor'}</p>
                    <p>
                      {related.category ? related.category.name : 'Course'}
                      {` · ${rating.toFixed(1)} (${reviewsCount} ${reviewsCount === 1 ? 'review' : 'reviews'})`}
                    </p>
                    <span className="relatedPrice">
                      {related.priceCents === 0 ? 'Free' : formatMoney(related.priceCents, related.currency)}
                    </span>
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
