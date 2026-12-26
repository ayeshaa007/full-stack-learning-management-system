import React, { useCallback, useContext, useEffect, useState } from 'react';
import './StudentDashboard.css';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { AuthContext } from '../../Context/AuthContext';
import { AcademicContext } from '../../Context/AcademicContext';
import { learningApi } from '../../services/learningApi';
import { commerceApi } from '../../services/commerceApi';
import { communityApi } from '../../services/communityApi';
import { courseApi } from '../../services/courseApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatMoney, formatDateTime } from '../../utils/money';
import CoursesList from '../CoursesList/CoursesList';
import StudentAcademics from '../Academics/StudentAcademics';
import DashboardShell from '../ui/DashboardShell';
import { MetricBar, SectionCard, StatCard, StatusPill } from '../ui/DashboardBits';
import { ProgressRing } from '../ui/Charts';
import AcademicTimeline from '../ui/AcademicTimeline';
import EmptyState from '../ui/EmptyState';
import {
  IconArrowRight,
  IconAward,
  IconBook,
  IconCalendar,
  IconCard,
  IconChart,
  IconCheck,
  IconCompass,
  IconDashboard,
  IconGraduation,
  IconMail,
  IconMessage,
  IconSparkles,
} from '../ui/Icons';

const DASHBOARD_TAB = 0;
const MY_COURSES_TAB = 1;
const QA_TAB = 2;
const CERTIFICATES_TAB = 3;
const MESSAGES_TAB = 4;
const CATALOG_TAB = 5;
const ORDER_TAB = 6;
const ACADEMICS_TAB = 7;

const orderStatusLabel = (status) => {
  if (status === 'paid') return 'Paid';
  if (status === 'pending') return 'Pending';
  if (status === 'failed') return 'Failed';
  if (status === 'cancelled') return 'Cancelled';
  return status || 'Unknown';
};

const paymentStatusLabel = (status) => {
  if (status === 'succeeded') return 'Succeeded';
  if (status === 'pending') return 'Pending';
  if (status === 'failed') return 'Failed';
  if (status === 'cancelled') return 'Cancelled';
  return status || 'Unknown';
};

const orderTone = (status) => {
  if (status === 'paid') return 'forest';
  if (status === 'pending') return 'gold';
  if (status === 'failed') return 'danger';
  return 'neutral';
};

const EMPTY_PROGRESS = {
  progressPercent: 0,
  completedLessons: 0,
  totalLessons: 0,
};

const StudentDashboard = () => {
  const { user, token } = useContext(AuthContext);
  const { structure } = useContext(AcademicContext);
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();

  const [activeBar, setActiveBar] = useState(() => {
    const tab = searchParams.get('tab');
    if (tab === 'orders') return ORDER_TAB;
    if (tab === 'certificates') return CERTIFICATES_TAB;
    return DASHBOARD_TAB;
  });
  const [enrollments, setEnrollments] = useState([]);
  const [stats, setStats] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [orders, setOrders] = useState([]);
  const [ordersPagination, setOrdersPagination] = useState(null);
  const [ordersPage, setOrdersPage] = useState(1);
  const [ordersLoading, setOrdersLoading] = useState(false);
  const [ordersError, setOrdersError] = useState('');
  const [orderBusyId, setOrderBusyId] = useState(null);
  const [orderActionError, setOrderActionError] = useState('');

  const [certificates, setCertificates] = useState([]);
  const [certificatesLoading, setCertificatesLoading] = useState(false);
  const [certificatesError, setCertificatesError] = useState('');
  const [certificateSuccess, setCertificateSuccess] = useState('');
  const [certificateActionError, setCertificateActionError] = useState('');
  const [selectedCertificate, setSelectedCertificate] = useState(null);
  const [certificateViewBusyId, setCertificateViewBusyId] = useState(null);
  const [downloadingCertificateId, setDownloadingCertificateId] = useState(null);

  const [recommendations, setRecommendations] = useState(null);
  const [recommendationsLoading, setRecommendationsLoading] = useState(false);
  const [recommendationsError, setRecommendationsError] = useState('');
  const [recommendationsReloadKey, setRecommendationsReloadKey] = useState(0);

  const tabParam = searchParams.get('tab');

  useEffect(() => {
    if (tabParam === 'orders') {
      setActiveBar(ORDER_TAB);
    } else if (tabParam === 'certificates') {
      setActiveBar(CERTIFICATES_TAB);
    }
  }, [tabParam]);

  const selectTab = (index) => {
    setActiveBar(index);
    if (index === ORDER_TAB) {
      setSearchParams({ tab: 'orders' }, { replace: true });
    } else if (index === CERTIFICATES_TAB) {
      setSearchParams({ tab: 'certificates' }, { replace: true });
    } else if (searchParams.get('tab')) {
      setSearchParams({}, { replace: true });
    }
  };

  const loadDashboard = useCallback(async () => {
    if (!token) {
      setEnrollments([]);
      setStats(null);
      setError('You need to sign in as a student to view your dashboard.');
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');

    try {
      const data = await learningApi.getDashboard(token);
      setEnrollments(data && Array.isArray(data.enrollments) ? data.enrollments : []);
      setStats(data ? data.stats : null);
    } catch (err) {
      setEnrollments([]);
      setStats(null);
      setError(err && err.message ? err.message : 'Unable to load your dashboard.');
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    loadDashboard();
  }, [loadDashboard]);

  useEffect(() => {
    let cancelled = false;

    if (!token || activeBar !== DASHBOARD_TAB) {
      return undefined;
    }

    setRecommendationsLoading(true);
    setRecommendationsError('');

    courseApi
      .getStudentRecommendations(token, { limit: 4 })
      .then((data) => {
        if (cancelled) return;
        setRecommendations(data || { personalized: false, strategy: '', signals: null, items: [], total: 0 });
      })
      .catch((err) => {
        if (cancelled) return;
        setRecommendations(null);
        setRecommendationsError(getApiErrorMessage(err, 'Unable to load recommendations.'));
      })
      .finally(() => {
        if (!cancelled) setRecommendationsLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [token, activeBar, recommendationsReloadKey]);

  const loadOrders = useCallback(async (page = 1) => {
    if (!token) {
      setOrders([]);
      setOrdersPagination(null);
      setOrdersError('You need to sign in as a student to view your orders.');
      setOrdersLoading(false);
      return;
    }

    setOrdersLoading(true);
    setOrdersError('');
    setOrderActionError('');

    try {
      const data = await commerceApi.listOrders(token, { page, per_page: 20 });
      setOrders(data && Array.isArray(data.items) ? data.items : []);
      setOrdersPagination(data ? data.pagination : null);
    } catch (err) {
      setOrders([]);
      setOrdersPagination(null);
      setOrdersError(err && err.message ? err.message : 'Unable to load your orders.');
    } finally {
      setOrdersLoading(false);
    }
  }, [token]);

  useEffect(() => {
    if (activeBar === ORDER_TAB) {
      loadOrders(ordersPage);
    }
  }, [activeBar, ordersPage, loadOrders]);

  const replaceOrder = (updated) => {
    if (!updated || !updated.id) return;
    setOrders((prev) => prev.map((item) => (item.id === updated.id ? updated : item)));
  };

  const handleRefreshOrder = async (orderId) => {
    if (!token || orderBusyId) return;

    setOrderBusyId(orderId);
    setOrderActionError('');

    try {
      const updated = await commerceApi.getOrder(token, orderId);
      replaceOrder(updated);
    } catch (err) {
      setOrderActionError(err && err.message ? err.message : 'Unable to refresh order status.');
    } finally {
      setOrderBusyId(null);
    }
  };

  const handleCancelOrder = async (orderId) => {
    if (!token || orderBusyId) return;

    setOrderBusyId(orderId);
    setOrderActionError('');

    try {
      const updated = await commerceApi.cancelOrder(token, orderId);
      replaceOrder(updated);
    } catch (err) {
      setOrderActionError(err && err.message ? err.message : 'Unable to cancel this order.');
    } finally {
      setOrderBusyId(null);
    }
  };

  const loadCertificates = useCallback(async () => {
    if (!token) {
      setCertificates([]);
      setCertificatesError('You need to sign in as a student to view your certificates.');
      setCertificatesLoading(false);
      return;
    }

    setCertificatesLoading(true);
    setCertificatesError('');
    setCertificateActionError('');

    try {
      const data = await communityApi.listStudentCertificates(token);
      setCertificates(Array.isArray(data) ? data : []);
    } catch (err) {
      setCertificates([]);
      setCertificatesError(getApiErrorMessage(err, 'Unable to load your certificates.'));
    } finally {
      setCertificatesLoading(false);
    }
  }, [token]);

  useEffect(() => {
    if (activeBar === CERTIFICATES_TAB) {
      loadCertificates();
    }
  }, [activeBar, loadCertificates]);

  const handleViewCertificate = async (certificateId) => {
    if (!token || certificateViewBusyId) return;

    setCertificateViewBusyId(certificateId);
    setCertificateActionError('');
    setCertificateSuccess('');

    try {
      const data = await communityApi.getStudentCertificate(token, certificateId);
      setSelectedCertificate(data || null);
    } catch (err) {
      setCertificateActionError(getApiErrorMessage(err, 'Unable to load this certificate.'));
    } finally {
      setCertificateViewBusyId(null);
    }
  };

  const handleDownloadCertificate = async (certificate) => {
    if (!token || !certificate || downloadingCertificateId) return;

    setDownloadingCertificateId(certificate.id);
    setCertificateActionError('');
    setCertificateSuccess('');

    try {
      const blob = await communityApi.downloadStudentCertificate(token, certificate.id);
      const safeName = String(certificate.certificateNumber || certificate.id || 'certificate')
        .replace(/[^A-Za-z0-9_-]/g, '-');
      const objectUrl = URL.createObjectURL(blob);
      const anchor = document.createElement('a');
      anchor.href = objectUrl;
      anchor.download = `certificate-${safeName}.pdf`;
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
      URL.revokeObjectURL(objectUrl);
      setCertificateSuccess(`Downloaded certificate-${safeName}.pdf`);
    } catch (err) {
      setCertificateActionError(getApiErrorMessage(err, 'Unable to download this certificate.'));
    } finally {
      setDownloadingCertificateId(null);
    }
  };

  const sessions = Array.isArray(structure?.sessions) ? structure.sessions : [];
  const currentSession = structure?.currentSession || null;
  const currentSemester = currentSession && Array.isArray(currentSession.semesters)
    ? currentSession.semesters.find((semester) => semester.isCurrent) || null
    : null;

  const progressSummary = stats || {
    totalEnrollments: 0,
    activeEnrollments: 0,
    completedEnrollments: 0,
    completedLessons: 0,
    totalLessons: 0,
    overallProgressPercent: 0,
  };

  const navItems = [
    { key: DASHBOARD_TAB, label: 'Dashboard', icon: <IconDashboard /> },
    {
      key: MY_COURSES_TAB,
      label: 'My courses',
      icon: <IconBook />,
      badge: progressSummary.totalEnrollments > 0 ? progressSummary.totalEnrollments : null,
    },
    { key: QA_TAB, label: 'Q&A', icon: <IconMessage /> },
    { key: CERTIFICATES_TAB, label: 'Certificates', icon: <IconAward /> },
    { key: MESSAGES_TAB, label: 'Messages', icon: <IconMail /> },
    { key: ACADEMICS_TAB, label: 'Academics', icon: <IconGraduation /> },
    { key: CATALOG_TAB, label: 'Course catalog', icon: <IconCompass /> },
    { key: ORDER_TAB, label: 'Orders', icon: <IconCard /> },
  ];

  const headerCopy = (() => {
    if (activeBar === DASHBOARD_TAB) {
      return {
        title: `Welcome back, ${user?.name || 'Student'}`,
        description: 'Pick up where you left off, track your lesson progress, and explore recommended courses.',
      };
    }
    if (activeBar === MY_COURSES_TAB) {
      return {
        title: 'My courses',
        description: 'Every course you are enrolled in, with live progress from your completed lessons.',
      };
    }
    if (activeBar === QA_TAB) {
      return {
        title: 'Questions & answers',
        description: 'Ask and follow course questions from inside the course player.',
      };
    }
    if (activeBar === CERTIFICATES_TAB) {
      return {
        title: 'Certificates',
        description: 'View, download, and share verifiable certificates for completed courses.',
      };
    }
    if (activeBar === MESSAGES_TAB) {
      return {
        title: 'Messages',
        description: 'Announcements and platform alerts delivered to your account.',
      };
    }
    if (activeBar === ACADEMICS_TAB) {
      return {
        title: 'Academics',
        description: 'Your timetable, calendar, assignments, assessments, attendance, GPA and course resources in one workspace.',
      };
    }
    if (activeBar === CATALOG_TAB) {
      return {
        title: 'Course catalog',
        description: 'Search published courses, filter by category or level, and compare prices.',
      };
    }
    return {
      title: 'Orders',
      description: 'Track payments and checkout references for your paid course purchases.',
    };
  })();

  const renderCourseCard = (enrollment, showMeta) => {
    const course = enrollment.course || {};
    const progress = enrollment.progress || EMPTY_PROGRESS;
    const percent = Number(progress.progressPercent) || 0;
    const completed = Number(progress.completedLessons) || 0;
    const total = Number(progress.totalLessons) || 0;
    const status = enrollment.status === 'completed' || progress.status === 'completed';

    return (
      <Link
        key={enrollment.id}
        to={`/courseplayer?course=${encodeURIComponent(course.id || '')}`}
        className="courseProgressCard"
      >
        <div className="courseProgressCard__top">
          <div className="courseProgressCard__badges">
            {course.courseCode ? <span className="ui-badge ui-badge--neutral">{course.courseCode}</span> : null}
            {course.category ? <span className="ui-badge">{course.category.name}</span> : null}
            {status ? <span className="ui-badge ui-badge--gold">Completed</span> : null}
          </div>
          <span className="courseProgressCard__percent">{percent}%</span>
        </div>

        <h3>{course.title || 'Course'}</h3>
        <p className="courseProgressCard__meta">
          by {course.instructor ? course.instructor.name : 'Instructor'}
          {showMeta && course.modulesCount ? ` · ${course.modulesCount} modules` : ''}
          {showMeta && course.level ? ` · ${course.level}` : ''}
        </p>

        {showMeta && course.program ? (
          <p className="courseProgressCard__meta">
            {course.program.name}
            {course.semester ? ` · ${course.semester.name}` : ''}
          </p>
        ) : null}

        <MetricBar
          value={percent}
          tone={status ? 'forest' : 'clay'}
          label={`Progress for ${course.title || 'course'}`}
        />
        <div className="courseProgressCard__foot">
          <small>
            {completed} of {total} lessons completed
          </small>
          <span className="courseProgressCard__cta">
            {status ? 'Review course' : 'Continue learning'} <IconArrowRight />
          </span>
        </div>
      </Link>
    );
  };

  const renderOrderCard = (order) => {
    const item = order.items && order.items.length > 0 ? order.items[0] : null;
    const payment = order.payments && order.payments.length > 0 ? order.payments[0] : null;
    const busy = orderBusyId === order.id;

    return (
      <article className="studentOrderCard" key={order.id}>
        <div className="studentOrderCard__head">
          <div>
            <h3>{item ? item.courseTitle : 'Course order'}</h3>
            <p>
              Ref: {order.reference}
              {order.createdAt ? ` · ${formatDateTime(order.createdAt)}` : ''}
            </p>
          </div>
          <StatusPill status={orderTone(order.status)}>{orderStatusLabel(order.status)}</StatusPill>
        </div>

        <div className="studentOrderCard__amounts">
          <p>Subtotal: {formatMoney(order.subtotalCents, order.currency)}</p>
          {order.discountCents > 0 ? (
            <p>
              Discount{order.couponCode ? ` (${order.couponCode})` : ''}: -
              {formatMoney(order.discountCents, order.currency)}
            </p>
          ) : null}
          <p><strong>Total:</strong> {formatMoney(order.totalCents, order.currency)}</p>
          <p>
            Payment: {payment ? paymentStatusLabel(payment.status) : 'Not created'}
            {payment && payment.provider ? ` (${payment.provider})` : ''}
          </p>
          {payment && payment.failureMessage ? (
            <p className="studentOrderCard__error">{payment.failureMessage}</p>
          ) : null}
          {order.status === 'pending' ? (
            <p>Awaiting verified payment confirmation from the provider.</p>
          ) : null}
          {order.status === 'paid' ? (
            <p>
              Paid{order.paidAt ? ` on ${formatDateTime(order.paidAt)}` : ''}. Enrollment active.
            </p>
          ) : null}
          {order.status === 'failed' ? (
            <p>Payment failed. No course access was granted.</p>
          ) : null}
          {order.status === 'cancelled' ? (
            <p>Order cancelled. No course access was granted.</p>
          ) : null}
        </div>

        <div className="studentOrderCard__actions">
          {order.status === 'paid' && item && item.courseId ? (
            <button
              type="button"
              className="ui-btn ui-btn--primary ui-btn--sm"
              onClick={() => navigate(`/courseplayer?course=${encodeURIComponent(item.courseId)}`)}
            >
              Go to course
            </button>
          ) : null}
          {order.status === 'pending' ? (
            <>
              <button
                type="button"
                className="ui-btn ui-btn--secondary ui-btn--sm"
                onClick={() => handleRefreshOrder(order.id)}
                disabled={busy}
              >
                {busy ? 'Working...' : 'Refresh status'}
              </button>
              <button
                type="button"
                className="ui-btn ui-btn--ghost ui-btn--sm studentOrderCard__danger"
                onClick={() => handleCancelOrder(order.id)}
                disabled={busy}
              >
                Cancel order
              </button>
            </>
          ) : null}
        </div>
      </article>
    );
  };

  const activeEnrollments = enrollments.filter(
    (enrollment) => (enrollment.status || (enrollment.progress && enrollment.progress.status)) !== 'completed',
  );

  return (
    <DashboardShell
      brandLabel="Student workspace"
      identityName={user?.name || 'Student'}
      identityMeta={currentSemester ? `${currentSemester.name}${currentSession ? ` · ${currentSession.name}` : ''}` : 'Eduvia learner'}
      navItems={navItems}
      activeKey={activeBar}
      onSelect={selectTab}
      eyebrow="Student workspace"
      title={headerCopy.title}
      description={headerCopy.description}
      actions={activeBar === CATALOG_TAB ? (
        <Link to="/courses" className="ui-btn ui-btn--secondary ui-btn--sm">
          Open full catalog <IconArrowRight />
        </Link>
      ) : (
        <Link to="/courses" className="ui-btn ui-btn--secondary ui-btn--sm">
          <IconCompass /> Browse courses
        </Link>
      )}
      asideNote={(
        <>
          <strong>Need a hand?</strong>
          Open a course and use its Discussion tab to ask questions, or review your certificate verification page from the Certificates tab.
        </>
      )}
    >
      {loading ? (
        <div className="dashCard" role="status" aria-live="polite">
          <p className="ui-muted">Loading your dashboard...</p>
          <div className="dashSkeletonStack" aria-hidden="true">
            <span className="ui-skeleton dashSkeletonBlock" />
            <span className="ui-skeleton dashSkeletonLine" />
            <span className="ui-skeleton dashSkeletonLine" />
          </div>
        </div>
      ) : null}

      {!loading && error && activeBar !== ORDER_TAB ? (
        <div className="dashAlert" role="alert">
          <p>{error}</p>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={loadDashboard}>
            Try again
          </button>
        </div>
      ) : null}

      {!loading && !error && activeBar === DASHBOARD_TAB ? (
        <>
          <div className="dashStats">
            <StatCard
              label="Enrolled courses"
              value={progressSummary.totalEnrollments}
              hint={`${progressSummary.activeEnrollments} active · ${progressSummary.completedEnrollments} completed`}
              icon={<IconBook />}
            />
            <StatCard
              label="Lessons completed"
              value={progressSummary.completedLessons}
              hint={`of ${progressSummary.totalLessons} lessons across your courses`}
              icon={<IconCheck />}
              tone="clay"
            />
            <StatCard
              label="Overall progress"
              value={`${progressSummary.overallProgressPercent}%`}
              hint="Calculated from completed lessons in your enrollments"
              icon={<IconChart />}
              tone="gold"
            />
            <StatCard
              label="Completed courses"
              value={progressSummary.completedEnrollments}
              hint="Finish every lesson to earn a verifiable certificate"
              icon={<IconAward />}
            />
          </div>

          <div className="dashGrid dashGrid--wide">
            <SectionCard
              title="Continue learning"
              subtitle={activeEnrollments.length > 0
                ? 'Jump back into an active course. Your progress is calculated from completed lessons.'
                : 'Your active courses will appear here once you are enrolled.'}
              action={enrollments.length > 0 ? (
                <button
                  type="button"
                  className="ui-btn ui-btn--ghost ui-btn--sm"
                  onClick={() => selectTab(MY_COURSES_TAB)}
                >
                  View all <IconArrowRight />
                </button>
              ) : null}
            >
              {enrollments.length === 0 ? (
                <EmptyState
                  icon={<IconGraduation />}
                  title="You are not enrolled in any courses yet"
                  action={(
                    <Link to="/courses" className="ui-btn ui-btn--primary ui-btn--sm">
                      Browse the catalog <IconArrowRight />
                    </Link>
                  )}
                >
                  Explore published courses and enroll to see your learning progress here.
                </EmptyState>
              ) : (
                <div className="courseCardGrid">
                  {(activeEnrollments.length > 0 ? activeEnrollments : enrollments)
                    .slice(0, 4)
                    .map((enrollment) => renderCourseCard(enrollment, false))}
                </div>
              )}
            </SectionCard>

            <div className="studentAsideStack">
              <SectionCard title="Learning progress" subtitle="Across all current enrollments">
                <div className="dashRingRow">
                  <ProgressRing
                    value={progressSummary.overallProgressPercent}
                    label="Overall"
                    tone="forest"
                  />
                  <div className="dashRingRow__copy">
                    <strong>{progressSummary.completedLessons} of {progressSummary.totalLessons} lessons done</strong>
                    <p>
                      {progressSummary.completedEnrollments} completed course
                      {progressSummary.completedEnrollments === 1 ? '' : 's'} of{' '}
                      {progressSummary.totalEnrollments}.
                    </p>
                  </div>
                </div>
              </SectionCard>

              <SectionCard
                title="Academic calendar"
                subtitle={currentSession ? `Current session · ${currentSession.name}` : 'Institution sessions and semesters'}
              >
                {currentSemester ? (
                  <div className="studentSemesterSpotlight">
                    <span className="studentSemesterSpotlight__icon" aria-hidden="true"><IconCalendar /></span>
                    <div>
                      <strong>{currentSemester.name}</strong>
                      <p>{currentSession ? currentSession.name : 'Academic session'}</p>
                    </div>
                  </div>
                ) : null}
                <AcademicTimeline sessions={sessions} />
              </SectionCard>
            </div>
          </div>

          <SectionCard
            title="Recommended for you"
            subtitle="Suggestions are generated from your enrollments and completed lessons."
            action={recommendations && recommendations.personalized ? (
              <StatusPill status="clay">Based on your learning</StatusPill>
            ) : recommendations && !recommendations.personalized ? (
              <StatusPill status="neutral">General recommendations</StatusPill>
            ) : null}
          >
            {recommendations && recommendations.personalized && recommendations.signals ? (
              <p className="recommendationNote">
                Based on {Number(recommendations.signals.enrolledCourses) || 0} enrolled course(s)
                {' '}and {Number(recommendations.signals.completedLessons) || 0} completed lesson(s)
                {recommendations.signals.preferredCategories && recommendations.signals.preferredCategories.length > 0
                  ? ` in ${recommendations.signals.preferredCategories.slice(0, 2).join(', ')}`
                  : ''}.
              </p>
            ) : null}

            {recommendations && !recommendations.personalized && recommendations.strategy === 'popular' ? (
              <p className="recommendationNote">
                Popular published courses to help you get started. Enroll or complete lessons to personalize these suggestions.
              </p>
            ) : null}

            {recommendationsLoading ? (
              <p className="ui-muted" role="status">Loading recommendations...</p>
            ) : null}

            {!recommendationsLoading && recommendationsError ? (
              <div className="dashAlert" role="alert">
                <p>{recommendationsError}</p>
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  onClick={() => setRecommendationsReloadKey((key) => key + 1)}
                >
                  Try again
                </button>
              </div>
            ) : null}

            {!recommendationsLoading && !recommendationsError
              && recommendations
              && Array.isArray(recommendations.items)
              && recommendations.items.length === 0 ? (
                <EmptyState icon={<IconSparkles />} title="No recommendations available right now">
                  Browse the course catalog to find more published courses.
                </EmptyState>
              ) : null}

            {!recommendationsLoading && !recommendationsError
              && recommendations
              && Array.isArray(recommendations.items)
              && recommendations.items.length > 0 ? (
                <div className="recoGrid">
                  {recommendations.items.map((course) => {
                    const rating = Number(course.ratingAverage || 0);
                    const reviewsCount = Number(course.reviewsCount || 0);
                    return (
                      <Link
                        to={`/courses/${encodeURIComponent(course.id)}`}
                        className="recoCard"
                        key={course.id}
                      >
                        <div className="recoCard__thumb" aria-hidden="true">
                          {course.thumbnail
                            ? <img src={course.thumbnail} alt="" loading="lazy" />
                            : <IconBook />}
                        </div>
                        <div className="recoCard__body">
                          <h3>{course.title}</h3>
                          <p>by {course.instructor ? course.instructor.name : 'Instructor'}</p>
                          <p>
                            {course.category ? course.category.name : 'Course'}
                            {rating > 0 ? ` · ${rating.toFixed(1)} (${reviewsCount})` : ' · New'}
                          </p>
                          <span className="recoCard__price">
                            {course.priceCents === 0 ? 'Free' : formatMoney(course.priceCents, course.currency)}
                          </span>
                        </div>
                      </Link>
                    );
                  })}
                </div>
              ) : null}
          </SectionCard>
        </>
      ) : null}

      {!loading && !error && activeBar === MY_COURSES_TAB ? (
        <SectionCard
          title="Enrolled courses"
          subtitle="Progress updates whenever you complete a lesson in the course player."
        >
          {enrollments.length === 0 ? (
            <EmptyState
              icon={<IconBook />}
              title="No enrollments yet"
              action={(
                <Link to="/courses" className="ui-btn ui-btn--primary ui-btn--sm">
                  Browse the catalog <IconArrowRight />
                </Link>
              )}
            >
              Enroll in a published course to start tracking lessons and progress.
            </EmptyState>
          ) : (
            <div className="courseCardGrid">
              {enrollments.map((enrollment) => renderCourseCard(enrollment, true))}
            </div>
          )}
        </SectionCard>
      ) : null}

      {!loading && !error && activeBar === QA_TAB ? (
        <SectionCard title="Course questions" subtitle="Each course has its own discussion space.">
          <EmptyState
            icon={<IconMessage />}
            title="Ask questions from inside a course"
            action={(
              <Link to="/QandA" className="ui-btn ui-btn--secondary ui-btn--sm">
                Browse public Q&A <IconArrowRight />
              </Link>
            )}
          >
            Open an enrolled course and use the Q&amp;A tab on its page, or join the discussion inside the course player.
          </EmptyState>
        </SectionCard>
      ) : null}

      {!loading && !error && activeBar === CERTIFICATES_TAB ? (
        <>
          <SectionCard
            title="Your certificates"
            subtitle="Complete every lesson in a course to unlock a verifiable certificate."
            action={(
              <button
                type="button"
                className="ui-btn ui-btn--ghost ui-btn--sm"
                onClick={loadCertificates}
                disabled={certificatesLoading}
              >
                Refresh
              </button>
            )}
          >
            {certificateSuccess ? (
              <div className="dashAlert dashAlert--success" role="status">
                <p>{certificateSuccess}</p>
              </div>
            ) : null}
            {certificateActionError ? (
              <div className="dashAlert" role="alert">
                <p>{certificateActionError}</p>
              </div>
            ) : null}

            {certificatesLoading ? (
              <p className="ui-muted" role="status">Loading your certificates...</p>
            ) : null}

            {!certificatesLoading && certificatesError ? (
              <div className="dashAlert" role="alert">
                <p>{certificatesError}</p>
                <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={loadCertificates}>
                  Try again
                </button>
              </div>
            ) : null}

            {!certificatesLoading && !certificatesError && certificates.length === 0 ? (
              <EmptyState icon={<IconAward />} title="No certificates yet">
                Finish all lessons in an enrolled course and your certificate will appear here with a public verification link.
              </EmptyState>
            ) : null}

            {!certificatesLoading && !certificatesError && certificates.length > 0 ? (
              <div className="certificateGrid">
                {certificates.map((certificate, index) => (
                  <article className="certificateCard" key={certificate.id || index}>
                    <div className="certificateCard__top">
                      <span className="certificateCard__icon" aria-hidden="true"><IconAward /></span>
                      <StatusPill status="gold">Certificate</StatusPill>
                    </div>
                    <h3>Certificate of completion</h3>
                    <p className="certificateCard__course">{certificate.courseTitle}</p>
                    <p>
                      Awarded to <strong>{certificate.studentName}</strong>
                      {certificate.completionDate ? ` · Completed ${certificate.completionDate}` : ''}
                    </p>
                    <p>Instructor: {certificate.instructorName}</p>
                    <p className="certificateCard__id">Certificate ID: {certificate.certificateNumber}</p>
                    <div className="certificateCard__actions">
                      <button
                        type="button"
                        className="ui-btn ui-btn--secondary ui-btn--sm"
                        onClick={() => handleViewCertificate(certificate.id)}
                        disabled={certificateViewBusyId === certificate.id}
                      >
                        {certificateViewBusyId === certificate.id ? 'Loading...' : 'View details'}
                      </button>
                      <button
                        type="button"
                        className="ui-btn ui-btn--primary ui-btn--sm"
                        onClick={() => handleDownloadCertificate(certificate)}
                        disabled={downloadingCertificateId === certificate.id}
                      >
                        {downloadingCertificateId === certificate.id ? 'Downloading...' : 'Download PDF'}
                      </button>
                      <Link
                        className="ui-btn ui-btn--ghost ui-btn--sm"
                        to={`/certificates/verify/${encodeURIComponent(certificate.verificationCode)}`}
                      >
                        Verification page <IconArrowRight />
                      </Link>
                    </div>
                  </article>
                ))}
              </div>
            ) : null}
          </SectionCard>

          {selectedCertificate ? (
            <SectionCard
              title="Certificate details"
              subtitle={selectedCertificate.certificateNumber}
              action={(
                <button
                  type="button"
                  className="ui-btn ui-btn--ghost ui-btn--sm"
                  onClick={() => setSelectedCertificate(null)}
                >
                  Close
                </button>
              )}
            >
              <dl className="certificateDetailGrid">
                <div><dt>Student</dt><dd>{selectedCertificate.studentName}</dd></div>
                <div><dt>Course</dt><dd>{selectedCertificate.courseTitle}</dd></div>
                <div><dt>Instructor</dt><dd>{selectedCertificate.instructorName}</dd></div>
                <div><dt>Certificate ID</dt><dd>{selectedCertificate.certificateNumber}</dd></div>
                <div><dt>Completion date</dt><dd>{selectedCertificate.completionDate || '—'}</dd></div>
                <div><dt>Issued at</dt><dd>{formatDateTime(selectedCertificate.issuedAt)}</dd></div>
                <div><dt>Verification code</dt><dd>{selectedCertificate.verificationCode}</dd></div>
              </dl>
              <div className="certificateCard__actions">
                <button
                  type="button"
                  className="ui-btn ui-btn--primary ui-btn--sm"
                  onClick={() => handleDownloadCertificate(selectedCertificate)}
                  disabled={downloadingCertificateId === selectedCertificate.id}
                >
                  {downloadingCertificateId === selectedCertificate.id ? 'Downloading...' : 'Download PDF'}
                </button>
                <Link
                  to={`/certificates/verify/${encodeURIComponent(selectedCertificate.verificationCode)}`}
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                >
                  Open public verification page <IconArrowRight />
                </Link>
              </div>
            </SectionCard>
          ) : null}
        </>
      ) : null}

      {!loading && !error && activeBar === MESSAGES_TAB ? (
        <SectionCard title="Messages" subtitle="Platform notifications for your account.">
          <EmptyState
            icon={<IconMail />}
            title="No messages waiting"
            action={(
              <Link to="/notifications" className="ui-btn ui-btn--secondary ui-btn--sm">
                Open notifications <IconArrowRight />
              </Link>
            )}
          >
            Announcements, enrollment updates, and certificate notices are delivered to your notifications inbox.
          </EmptyState>
        </SectionCard>
      ) : null}

      {!loading && !error && activeBar === ACADEMICS_TAB ? (
        <StudentAcademics token={token} />
      ) : null}

      {!loading && !error && activeBar === CATALOG_TAB ? (
        <section className="dashCard dashCatalogCard" aria-label="Course catalog">
          <CoursesList />
        </section>
      ) : null}

      {activeBar === ORDER_TAB ? (
        <SectionCard
          title="Order history"
          subtitle="Only verified payments grant course access. Pending orders can be refreshed or cancelled."
        >
          {ordersLoading ? (
            <p className="ui-muted" role="status">Loading your orders...</p>
          ) : null}

          {!ordersLoading && ordersError ? (
            <div className="dashAlert" role="alert">
              <p>{ordersError}</p>
              <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={() => loadOrders(ordersPage)}>
                Try again
              </button>
            </div>
          ) : null}

          {!ordersLoading && !ordersError ? (
            <>
              {orderActionError ? (
                <div className="dashAlert" role="alert">
                  <p>{orderActionError}</p>
                </div>
              ) : null}
              {orders.length === 0 ? (
                <EmptyState icon={<IconCard />} title="No orders yet">
                  Paid courses you purchase will appear here with their payment status and receipt reference.
                </EmptyState>
              ) : (
                <div className="studentOrderList">
                  {orders.map(renderOrderCard)}
                </div>
              )}
              {ordersPagination && ordersPagination.lastPage > 1 ? (
                <div className="studentPagination">
                  <button
                    type="button"
                    className="ui-btn ui-btn--secondary ui-btn--sm"
                    disabled={ordersPage <= 1}
                    onClick={() => setOrdersPage((page) => Math.max(1, page - 1))}
                  >
                    Previous
                  </button>
                  <span>Page {ordersPagination.currentPage} of {ordersPagination.lastPage}</span>
                  <button
                    type="button"
                    className="ui-btn ui-btn--secondary ui-btn--sm"
                    disabled={ordersPage >= ordersPagination.lastPage}
                    onClick={() => setOrdersPage((page) => page + 1)}
                  >
                    Next
                  </button>
                </div>
              ) : null}
            </>
          ) : null}
        </SectionCard>
      ) : null}
    </DashboardShell>
  );
};

export default StudentDashboard;
