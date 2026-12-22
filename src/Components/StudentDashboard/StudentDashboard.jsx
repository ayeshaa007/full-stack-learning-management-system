import React, { useCallback, useContext, useEffect, useState } from 'react'
import './StudentDashboard.css';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { AuthContext } from '../../Context/AuthContext';
import { learningApi } from '../../services/learningApi';
import { commerceApi } from '../../services/commerceApi';
import { communityApi } from '../../services/communityApi';
import { courseApi } from '../../services/courseApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatMoney, formatDateTime } from '../../utils/money';
import CoursesList from '../CoursesList/CoursesList';
import Navbar from '../Navbar/Navbar';

const ORDER_TAB = 6;
const CERTIFICATES_TAB = 3;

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

const StudentDashboard = () => {
  const { user, token } = useContext(AuthContext);
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();

  const [activeBar, setActiveBar] = useState(() => {
    const tab = searchParams.get('tab');
    if (tab === 'orders') return ORDER_TAB;
    if (tab === 'certificates') return CERTIFICATES_TAB;
    return 0;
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

    if (!token || activeBar !== 0) {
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
    if (activeBar === 3) {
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

  const openInPlayer = (enrollment) => {
    const courseId = enrollment && enrollment.course ? enrollment.course.id : null;
    if (!courseId) return;
    navigate(`/courseplayer?course=${encodeURIComponent(courseId)}`);
  };

  const renderProgress = (enrollment) => {
    const progress = enrollment.progress || {};
    const percent = Number(progress.progressPercent) || 0;
    const completed = Number(progress.completedLessons) || 0;
    const total = Number(progress.totalLessons) || 0;

    return (
      <>
        <div className="progress-track">
          <div className="progress-fill" style={{ width: `${percent}%` }}></div>
        </div>
        <p>{completed} of {total} completed ({percent}%)</p>
      </>
    );
  };

  const renderCourseCard = (enrollment, index, showMeta) => {
    const course = enrollment.course || {};
    const author = course.instructor ? course.instructor.name : 'Instructor';
    const meta = [`by ${author}`];
    if (showMeta) {
      meta.push(`${Number(course.modulesCount) || 0} modules`);
      if (course.level) meta.push(course.level);
    }

    return (
      <div
        className="list"
        key={enrollment.id || index}
        onClick={() => openInPlayer(enrollment)}
        style={{ cursor: "pointer" }}
      >
        <h4>{course.title || 'Course'}</h4>
        <p>{meta.join(' • ')}</p>
        {renderProgress(enrollment)}
      </div>
    );
  };

  const renderOrderCard = (order) => {
    const item = order.items && order.items.length > 0 ? order.items[0] : null;
    const payment = order.payments && order.payments.length > 0 ? order.payments[0] : null;
    const busy = orderBusyId === order.id;

    return (
      <div className={`list orderCard orderCard--${order.status}`} key={order.id}>
        <div className="orderHeader">
          <div>
            <h4>{item ? item.courseTitle : 'Course order'}</h4>
            <p>
              Ref: {order.reference}
              {order.createdAt ? ` • ${formatDateTime(order.createdAt)}` : ''}
            </p>
          </div>
          <span className={`orderStatus orderStatus--${order.status}`}>
            {orderStatusLabel(order.status)}
          </span>
        </div>

        <div className="orderAmounts">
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
            <p className="orderErrorText">{payment.failureMessage}</p>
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

        <div className="orderActions">
          {order.status === 'paid' && item && item.courseId ? (
            <button
              type="button"
              className="stateBtn"
              onClick={() => navigate(`/courseplayer?course=${encodeURIComponent(item.courseId)}`)}
            >
              Go to course
            </button>
          ) : null}
          {order.status === 'pending' ? (
            <>
              <button
                type="button"
                className="stateBtn"
                onClick={() => handleRefreshOrder(order.id)}
                disabled={busy}
              >
                {busy ? 'Working...' : 'Refresh status'}
              </button>
              <button
                type="button"
                className="stateBtn dangerBtn"
                onClick={() => handleCancelOrder(order.id)}
                disabled={busy}
              >
                Cancel order
              </button>
            </>
          ) : null}
        </div>
      </div>
    );
  };

  const statsSummary = stats
    ? `${stats.completedLessons} of ${stats.totalLessons} lessons completed across ${stats.totalEnrollments} course(s) (${stats.overallProgressPercent}%)`
    : '';

  return (
    <>
    <Navbar />
    <div className='studentDashboard'>
      <div className="left">
        <ul>
          <li className={activeBar == 0 ? "activeBar" : ""} onClick={() => selectTab(0)}>■ Dashboard</li>
          <li className={activeBar == 1 ? "activeBar" : ""} onClick={() => selectTab(1)}>■ My Courses</li>
          <li className={activeBar == 2 ? "activeBar" : ""} onClick={() => selectTab(2)}>■ Q&A</li>
          <li className={activeBar == 3 ? "activeBar" : ""} onClick={() => selectTab(3)}>■ Certificates</li>
          <li className={activeBar == 4 ? "activeBar" : ""} onClick={() => selectTab(4)}>■ Messages</li>
          <li className={activeBar == 5 ? "activeBar" : ""} onClick={() => selectTab(5)}>■ Courses</li>
          <li className={activeBar == ORDER_TAB ? "activeBar" : ""} onClick={() => selectTab(ORDER_TAB)}>■ Orders</li>
        </ul>
      </div>

      <div className="right">

        {loading ? (
          <p className="dashboardState">Loading your dashboard...</p>
        ) : null}

        {!loading && error && activeBar !== ORDER_TAB ? (
          <div className="dashboardState">
            <p role="alert">{error}</p>
            <button type="button" className="stateBtn" onClick={loadDashboard}>Try again</button>
          </div>
        ) : null}

        {!loading && !error && activeBar == 0 ? <>
          <h3>Welcome Back, {user ? user.name : "Student"}</h3>
          {statsSummary ? <p className="dashboardState">{statsSummary}</p> : null}
          <label>Continue Learning</label>
          <div className="current">
            {enrollments.length === 0 ? (
              <p style={{ color: "#5B6472" }}>You're not enrolled in any courses yet. Browse the course catalog to get started.</p>
            ) : (
              enrollments.map((enrollment, i) => renderCourseCard(enrollment, i, false))
            )}
          </div>

          <div className="recommendationsSection">
            <div className="recommendationsHead">
              <h3>Recommended for you</h3>
              {recommendations && recommendations.personalized ? (
                <span className="recommendationBadge">Based on your learning</span>
              ) : recommendations && !recommendations.personalized ? (
                <span className="recommendationBadge recommendationBadge--general">General recommendations</span>
              ) : null}
            </div>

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
              <p className="dashboardState">Loading recommendations...</p>
            ) : null}

            {!recommendationsLoading && recommendationsError ? (
              <div className="dashboardState">
                <p role="alert">{recommendationsError}</p>
                <button
                  type="button"
                  className="stateBtn"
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
                <p className="dashboardState">
                  No recommendations available right now. Browse the course catalog for more published courses.
                </p>
              ) : null}

            {!recommendationsLoading && !recommendationsError
              && recommendations
              && Array.isArray(recommendations.items)
              && recommendations.items.length > 0 ? (
                <div className="recommendationsGrid">
                  {recommendations.items.map((course) => {
                    const rating = Number(course.ratingAverage || 0);
                    const reviewsCount = Number(course.reviewsCount || 0);
                    return (
                      <Link
                        to={`/courses/${encodeURIComponent(course.id)}`}
                        className="recommendationCard"
                        key={course.id}
                      >
                        {course.thumbnail ? (
                          <img src={course.thumbnail} alt={course.title} />
                        ) : (
                          <div className="recommendationThumb">No thumbnail</div>
                        )}
                        <div className="recommendationBody">
                          <h4>{course.title}</h4>
                          <p>by {course.instructor ? course.instructor.name : 'Instructor'}</p>
                          <p>
                            {course.category ? course.category.name : 'Course'}
                            {` · ${rating.toFixed(1)} (${reviewsCount})`}
                          </p>
                          <span className="recommendationPrice">
                            {course.priceCents === 0 ? 'Free' : formatMoney(course.priceCents, course.currency)}
                          </span>
                        </div>
                      </Link>
                    );
                  })}
                </div>
              ) : null}
          </div>

          <label>Upcoming live classes</label>
          <div className="liveclass">
            <p style={{ color: "#5B6472" }}>No live classes scheduled right now.</p>
          </div>
        </> : null}

        {!loading && !error && activeBar == 1 ? <>
          <h3>My Courses</h3>
          <div className="current">
            {enrollments.length === 0 ? (
              <p style={{ color: "#5B6472" }}>You're not enrolled in any courses yet. Browse the course catalog to get started.</p>
            ) : (
              enrollments.map((enrollment, i) => renderCourseCard(enrollment, i, true))
            )}
          </div>
        </> : null}

        {!loading && !error && activeBar == 2 ? <>
          <h3>Q&A</h3>
          <div className="current">
            <p style={{ color: "#5B6472" }}>No questions yet. Open a course and use its Discussion tab to ask questions.</p>
          </div>
        </> : null}

        {!loading && !error && activeBar == 3 ? <>
          <h3>Certificates</h3>
          {certificateSuccess ? <p className="dashboardSuccess" role="status">{certificateSuccess}</p> : null}
          {certificateActionError ? <p className="dashboardError" role="alert">{certificateActionError}</p> : null}

          {certificatesLoading ? (
            <p className="dashboardState">Loading your certificates...</p>
          ) : null}

          {!certificatesLoading && certificatesError ? (
            <div className="dashboardState">
              <p role="alert">{certificatesError}</p>
              <button type="button" className="stateBtn" onClick={loadCertificates}>Try again</button>
            </div>
          ) : null}

          {!certificatesLoading && !certificatesError && certificates.length === 0 ? (
            <p style={{ color: "#5B6472" }}>
              No certificates yet. Complete every lesson in a course to earn its certificate.
            </p>
          ) : null}

          {!certificatesLoading && !certificatesError && certificates.length > 0 ? (
            <>
              <div className="current">
                {certificates.map((certificate, i) => (
                  <div className="list certificate" key={certificate.id || i}>
                    <h4>Certificate of completion</h4>
                    <p>Awarded to {certificate.studentName}</p>
                    <p>for completing <b>{certificate.courseTitle}</b></p>
                    <p>Instructor: {certificate.instructorName}</p>
                    {certificate.completionDate ? (
                      <p>Completed on {certificate.completionDate}</p>
                    ) : null}
                    <p>Certificate ID: {certificate.certificateNumber}</p>
                    <div className="certificateActions">
                      <button
                        type="button"
                        className="stateBtn"
                        onClick={() => handleViewCertificate(certificate.id)}
                        disabled={certificateViewBusyId === certificate.id}
                      >
                        {certificateViewBusyId === certificate.id ? 'Loading...' : 'View'}
                      </button>
                      <button
                        type="button"
                        className="stateBtn"
                        onClick={() => handleDownloadCertificate(certificate)}
                        disabled={downloadingCertificateId === certificate.id}
                      >
                        {downloadingCertificateId === certificate.id ? 'Downloading...' : 'Download PDF'}
                      </button>
                      <Link
                        className="stateLink"
                        to={`/certificates/verify/${encodeURIComponent(certificate.verificationCode)}`}
                      >
                        Public verification page
                      </Link>
                    </div>
                  </div>
                ))}
              </div>

              {selectedCertificate ? (
                <div className="certificateDetail">
                  <div className="certificateDetailHead">
                    <h4>Certificate details</h4>
                    <button
                      type="button"
                      className="stateBtn"
                      onClick={() => setSelectedCertificate(null)}
                    >
                      Close
                    </button>
                  </div>
                  <div className="detailGrid">
                    <p><strong>Student</strong>{selectedCertificate.studentName}</p>
                    <p><strong>Course</strong>{selectedCertificate.courseTitle}</p>
                    <p><strong>Instructor</strong>{selectedCertificate.instructorName}</p>
                    <p><strong>Certificate ID</strong>{selectedCertificate.certificateNumber}</p>
                    <p><strong>Completion date</strong>{selectedCertificate.completionDate || '—'}</p>
                    <p><strong>Issued at</strong>{formatDateTime(selectedCertificate.issuedAt)}</p>
                    <p><strong>Verification code</strong>{selectedCertificate.verificationCode}</p>
                  </div>
                  <div className="certificateActions">
                    <button
                      type="button"
                      className="stateBtn"
                      onClick={() => handleDownloadCertificate(selectedCertificate)}
                      disabled={downloadingCertificateId === selectedCertificate.id}
                    >
                      {downloadingCertificateId === selectedCertificate.id ? 'Downloading...' : 'Download PDF'}
                    </button>
                    <Link
                      className="stateLink"
                      to={`/certificates/verify/${encodeURIComponent(selectedCertificate.verificationCode)}`}
                    >
                      Open public verification page
                    </Link>
                  </div>
                </div>
              ) : null}
            </>
          ) : null}
        </> : null}

        {!loading && !error && activeBar == 4 ? <>
          <h3>Messages</h3>
          <p style={{ color: "#5B6472" }}>No messages yet.</p>
        </> : null}

        {!loading && !error && activeBar == 5 ? <CoursesList /> : null}

        {activeBar == ORDER_TAB ? <>
          <h3>Orders</h3>
          {ordersLoading ? (
            <p className="dashboardState">Loading your orders...</p>
          ) : null}

          {!ordersLoading && ordersError ? (
            <div className="dashboardState">
              <p role="alert">{ordersError}</p>
              <button type="button" className="stateBtn" onClick={() => loadOrders(ordersPage)}>
                Try again
              </button>
            </div>
          ) : null}

          {!ordersLoading && !ordersError ? (
            <>
              {orderActionError ? (
                <p className="orderErrorText" role="alert">{orderActionError}</p>
              ) : null}
              {orders.length === 0 ? (
                <p style={{ color: "#5B6472" }}>
                  You have no orders yet. Paid courses you purchase will appear here.
                </p>
              ) : (
                <div className="current">
                  {orders.map(renderOrderCard)}
                </div>
              )}
              {ordersPagination && ordersPagination.lastPage > 1 ? (
                <div className="ordersPagination">
                  <button
                    type="button"
                    className="stateBtn"
                    disabled={ordersPage <= 1}
                    onClick={() => setOrdersPage((page) => Math.max(1, page - 1))}
                  >
                    Previous
                  </button>
                  <span>
                    Page {ordersPagination.currentPage} of {ordersPagination.lastPage}
                  </span>
                  <button
                    type="button"
                    className="stateBtn"
                    disabled={ordersPage >= ordersPagination.lastPage}
                    onClick={() => setOrdersPage((page) => page + 1)}
                  >
                    Next
                  </button>
                </div>
              ) : null}
            </>
          ) : null}
        </> : null}

      </div>
    </div>
    </>
  )
}

export default StudentDashboard;
