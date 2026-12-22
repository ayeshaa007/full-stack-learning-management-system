import React, { useContext, useEffect, useState } from 'react';
import './Checkout.css';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { CourseContext } from '../../Context/CourseContext';
import { AuthContext } from '../../Context/AuthContext';
import { courseApi } from '../../services/courseApi';
import { commerceApi } from '../../services/commerceApi';
import { formatMoney } from '../../utils/money';
import Navbar from '../Navbar/Navbar';

const createIdempotencyKey = () => {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  return `checkout-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
};

const orderStatusLabel = (status) => {
  if (status === 'paid') return 'Payment verified';
  if (status === 'pending') return 'Payment pending';
  if (status === 'failed') return 'Payment failed';
  if (status === 'cancelled') return 'Order cancelled';
  return status || 'Unknown status';
};

const paymentStatusLabel = (status) => {
  if (status === 'succeeded') return 'Succeeded';
  if (status === 'pending') return 'Pending';
  if (status === 'failed') return 'Failed';
  if (status === 'cancelled') return 'Cancelled';
  return status || 'Unknown';
};

const Checkout = () => {
  const { courses, viewingCourseIndex, enrollStudent } = useContext(CourseContext);
  const { token } = useContext(AuthContext);
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const courseParam = searchParams.get('course');

  const [apiCourse, setApiCourse] = useState(null);
  const [courseLoading, setCourseLoading] = useState(Boolean(courseParam));
  const [courseError, setCourseError] = useState('');
  const [courseReloadKey, setCourseReloadKey] = useState(0);

  const [couponInput, setCouponInput] = useState('');
  const [preview, setPreview] = useState(null);
  const [couponBusy, setCouponBusy] = useState(false);
  const [couponError, setCouponError] = useState('');

  const [idempotencyKey, setIdempotencyKey] = useState(() => createIdempotencyKey());
  const [order, setOrder] = useState(null);
  const [checkoutBusy, setCheckoutBusy] = useState(false);
  const [checkoutError, setCheckoutError] = useState('');
  const [orderBusy, setOrderBusy] = useState(false);
  const [orderError, setOrderError] = useState('');

  useEffect(() => {
    if (!courseParam) {
      setApiCourse(null);
      setCourseLoading(false);
      setCourseError('');
      return undefined;
    }

    let cancelled = false;
    setCourseLoading(true);
    setCourseError('');
    setApiCourse(null);
    setPreview(null);
    setCouponInput('');
    setCouponError('');
    setOrder(null);
    setCheckoutError('');
    setOrderError('');
    setOrderBusy(false);
    setIdempotencyKey(createIdempotencyKey());

    courseApi
      .getCourse(courseParam)
      .then((data) => {
        if (!cancelled) setApiCourse(data);
      })
      .catch((err) => {
        if (!cancelled) {
          setCourseError(err && err.message ? err.message : 'Unable to load checkout details for this course.');
        }
      })
      .finally(() => {
        if (!cancelled) setCourseLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [courseParam, courseReloadKey]);

  const handleCouponChange = (event) => {
    setCouponInput(event.target.value);
    setCouponError('');
    if (preview) setPreview(null);
  };

  const handleApplyCoupon = async () => {
    if (!apiCourse || !token || couponBusy) return;

    const code = couponInput.trim();
    if (!code) {
      setCouponError('Enter a coupon code.');
      return;
    }

    setCouponBusy(true);
    setCouponError('');

    try {
      const data = await commerceApi.validateCoupon(token, {
        courseId: apiCourse.id,
        couponCode: code,
      });
      setPreview(data);
      setCouponInput(data && data.coupon && data.coupon.code ? data.coupon.code : code);
    } catch (err) {
      setPreview(null);
      setCouponError(err && err.message ? err.message : 'Unable to validate this coupon.');
    } finally {
      setCouponBusy(false);
    }
  };

  const handleRemoveCoupon = () => {
    setPreview(null);
    setCouponInput('');
    setCouponError('');
  };

  const handleCheckout = async () => {
    if (!apiCourse || !token || checkoutBusy) return;

    const typedCode = couponInput.trim();
    if (typedCode && !preview) {
      setCouponError('Apply the coupon code or remove it before continuing.');
      return;
    }

    setCheckoutBusy(true);
    setCheckoutError('');
    setOrderError('');

    try {
      const data = await commerceApi.checkout(token, {
        courseId: apiCourse.id,
        couponCode: preview && preview.coupon ? preview.coupon.code : undefined,
        idempotencyKey,
      });
      setOrder(data);
    } catch (err) {
      setCheckoutError(err && err.message ? err.message : 'Unable to start checkout. Please try again.');
    } finally {
      setCheckoutBusy(false);
    }
  };

  const handleRefreshOrder = async () => {
    if (!order || !token || orderBusy) return;

    setOrderBusy(true);
    setOrderError('');

    try {
      const latest = await commerceApi.getOrder(token, order.id);
      setOrder(latest);
    } catch (err) {
      setOrderError(err && err.message ? err.message : 'Unable to refresh the order status.');
    } finally {
      setOrderBusy(false);
    }
  };

  const handleCancelOrder = async () => {
    if (!order || !token || orderBusy) return;

    setOrderBusy(true);
    setOrderError('');

    try {
      const updated = await commerceApi.cancelOrder(token, order.id);
      setOrder(updated);
    } catch (err) {
      setOrderError(err && err.message ? err.message : 'Unable to cancel this order.');
    } finally {
      setOrderBusy(false);
    }
  };

  const handleNewCheckout = () => {
    setOrder(null);
    setPreview(null);
    setCouponInput('');
    setCouponError('');
    setCheckoutError('');
    setOrderError('');
    setIdempotencyKey(createIdempotencyKey());
  };

  if (courseParam) {
    if (courseLoading) {
      return (
        <>
          <Navbar />
          <div className='checkout'>
            <p>Loading checkout...</p>
          </div>
        </>
      );
    }

    if (courseError) {
      return (
        <>
          <Navbar />
          <div className='checkout'>
            <div className="checkoutMessage">
              <p role="alert">{courseError}</p>
              <button type="button" className="stateBtn" onClick={() => setCourseReloadKey((key) => key + 1)}>
                Try again
              </button>
              <Link to="/courses">Back to courses</Link>
            </div>
          </div>
        </>
      );
    }

    if (!apiCourse) {
      return (
        <>
          <Navbar />
          <div className='checkout'>
            <p>No course selected. Please go back to the course catalog and pick a course.</p>
          </div>
        </>
      );
    }

    if (apiCourse.priceCents <= 0) {
      return (
        <>
          <Navbar />
          <div className='checkout'>
            <div className="left">
              <h4>Order summary</h4>
              <div className="nameRow">
                <p>{apiCourse.title}</p>
                <span>{formatMoney(0, apiCourse.currency)}</span>
              </div>
              <div className="total">
                <p>Total:</p>
                <span>Free</span>
              </div>
            </div>
            <div className="right">
              <h4>Free course</h4>
              <p className="paymentNote">This course is free. Enroll from the course page; no payment is required.</p>
              <Link to={`/courses/${encodeURIComponent(apiCourse.id)}`}>
                <button type="button">Go to course page</button>
              </Link>
            </div>
          </div>
        </>
      );
    }

    const payment = order && Array.isArray(order.payments) && order.payments.length > 0
      ? order.payments[0]
      : null;
    const currency = (order && order.currency) || (preview && preview.currency) || apiCourse.currency || 'USD';
    const subtotalCents = order
      ? order.subtotalCents
      : preview
        ? preview.subtotalCents
        : apiCourse.priceCents;
    const discountCents = order
      ? order.discountCents
      : preview
        ? preview.discountCents
        : 0;
    const totalCents = order
      ? order.totalCents
      : preview
        ? preview.totalCents
        : apiCourse.priceCents;
    const couponCode = order ? order.couponCode : preview && preview.coupon ? preview.coupon.code : null;
    const couponDescription = preview && preview.coupon ? preview.coupon.description : null;
    const hasUnappliedCoupon = Boolean(couponInput.trim()) && !preview;

    return (
      <>
        <Navbar />
        <div className='checkout'>
          <div className="left">
            <h4>Order summary</h4>
            <div className="nameRow">
              <p>{apiCourse.title}</p>
              <span>{formatMoney(subtotalCents, currency)}</span>
            </div>

            {discountCents > 0 ? (
              <div className="summaryRow discountRow">
                <p>Discount{couponCode ? ` (${couponCode})` : ''}</p>
                <span>-{formatMoney(discountCents, currency)}</span>
              </div>
            ) : null}

            {!order ? (
              <>
                <label htmlFor="checkout-coupon">Coupon code</label>
                <div className="couponRow">
                  <input
                    id="checkout-coupon"
                    type="text"
                    placeholder="Enter coupon code"
                    value={couponInput}
                    onChange={handleCouponChange}
                    disabled={couponBusy || checkoutBusy}
                    autoComplete="off"
                  />
                  {preview ? (
                    <button
                      type="button"
                      className="couponBtn secondaryBtn"
                      onClick={handleRemoveCoupon}
                      disabled={couponBusy || checkoutBusy}
                    >
                      Remove
                    </button>
                  ) : (
                    <button
                      type="button"
                      className="couponBtn"
                      onClick={handleApplyCoupon}
                      disabled={couponBusy || checkoutBusy}
                    >
                      {couponBusy ? 'Checking...' : 'Apply'}
                    </button>
                  )}
                </div>
                {couponError ? <p className="errorText" role="alert">{couponError}</p> : null}
                {couponDescription ? <p className="hintText">{couponDescription}</p> : null}
              </>
            ) : null}

            <div className="total">
              <p>Total:</p>
              <span>{formatMoney(totalCents, currency)}</span>
            </div>

            {order ? (
              <p className="hintText">Order reference: {order.reference}</p>
            ) : (
              <p className="hintText">Final prices and discounts are calculated securely on the server.</p>
            )}
          </div>

          <div className="right">
            <h4>Payment details</h4>

            {checkoutError ? <p className="errorText" role="alert">{checkoutError}</p> : null}

            {!order ? (
              <>
                <p className="paymentNote">
                  Checkout is created on the server and payment is completed with the configured
                  payment provider. No card numbers or security codes are collected or stored in this browser.
                </p>
                <p className="paymentNote">
                  Course access is granted only after the provider confirms a verified successful payment.
                </p>
                <button
                  type="button"
                  onClick={handleCheckout}
                  disabled={checkoutBusy || couponBusy || hasUnappliedCoupon}
                >
                  {checkoutBusy ? 'Starting checkout...' : `Continue to payment · ${formatMoney(totalCents, currency)}`}
                </button>
                <Link to="/student?tab=orders" className="checkoutLink">View order history</Link>
              </>
            ) : (
              <>
                <div className={`statusPanel statusPanel--${order.status}`}>
                  <p className="statusBadge">{orderStatusLabel(order.status)}</p>
                  {order.status === 'pending' ? (
                    <p>Your order is awaiting verified payment confirmation. You can safely leave this page and check its status in your order history.</p>
                  ) : null}
                  {order.status === 'paid' ? (
                    <p>Payment verified. Your enrollment is active and you can start learning.</p>
                  ) : null}
                  {order.status === 'failed' ? (
                    <p>Payment did not complete. No enrollment was created and any coupon usage was released.</p>
                  ) : null}
                  {order.status === 'cancelled' ? (
                    <p>This order was cancelled. No enrollment was created.</p>
                  ) : null}
                </div>

                <div className="orderMeta">
                  <p><strong>Amount:</strong> {formatMoney(order.totalCents, order.currency)}</p>
                  <p><strong>Payment status:</strong> {payment ? paymentStatusLabel(payment.status) : 'Not created'}</p>
                  {payment && payment.provider ? <p><strong>Provider:</strong> {payment.provider}</p> : null}
                  {payment && payment.failureMessage ? <p className="errorText">{payment.failureMessage}</p> : null}
                </div>

                {order.status === 'pending' && payment && payment.checkoutUrl ? (
                  <a href={payment.checkoutUrl} target="_blank" rel="noreferrer">
                    <button type="button">Continue to payment</button>
                  </a>
                ) : null}

                {order.status === 'pending' && payment && !payment.checkoutUrl && payment.provider === 'sandbox' ? (
                  <p className="paymentNote">
                    Sandbox/test payment provider: no live charge is made. This order stays pending until a
                    verified signed sandbox webhook event is processed by the API.
                  </p>
                ) : null}

                {orderError ? <p className="errorText" role="alert">{orderError}</p> : null}

                <div className="actions">
                  {order.status === 'paid' ? (
                    <Link to={`/courseplayer?course=${encodeURIComponent(apiCourse.id)}`}>
                      <button type="button">Start learning</button>
                    </Link>
                  ) : null}
                  {order.status === 'pending' ? (
                    <>
                      <button type="button" onClick={handleRefreshOrder} disabled={orderBusy}>
                        {orderBusy ? 'Refreshing...' : 'Refresh status'}
                      </button>
                      <button
                        type="button"
                        className="secondaryBtn"
                        onClick={handleCancelOrder}
                        disabled={orderBusy}
                      >
                        Cancel order
                      </button>
                    </>
                  ) : null}
                  {order.status === 'failed' || order.status === 'cancelled' ? (
                    <button type="button" onClick={handleNewCheckout} disabled={orderBusy}>
                      Try checkout again
                    </button>
                  ) : null}
                </div>

                <Link to="/student?tab=orders" className="checkoutLink">View order history</Link>
              </>
            )}
          </div>
        </div>
      </>
    );
  }

  const legacyCourse = viewingCourseIndex !== null ? courses[viewingCourseIndex] : null;

  if (!legacyCourse) {
    return (
      <>
        <Navbar />
        <div className='checkout'>
          <p>No course selected. Please go back to the course catalog and pick a course.</p>
        </div>
      </>
    );
  }

  const legacyIsPaid = legacyCourse.pricing && legacyCourse.pricing.price === 'paid';
  const legacyPrice = legacyIsPaid
    ? (parseFloat(legacyCourse.pricing.dollars) || 0).toFixed(2)
    : null;

  const handleLegacyFreeEnroll = () => {
    if (viewingCourseIndex === null) return;
    if (enrollStudent(viewingCourseIndex)) {
      navigate('/courseplayer');
    }
  };

  return (
    <>
      <Navbar />
      <div className='checkout'>
        <div className="left">
          <h4>Order summary</h4>
          <div className="nameRow">
            <p>{legacyCourse.basics.title}</p>
            <span>{legacyIsPaid ? `$${legacyPrice}` : 'Free'}</span>
          </div>
          <div className="total">
            <p>Total:</p>
            <span>{legacyIsPaid ? `$${legacyPrice}` : 'Free'}</span>
          </div>
        </div>

        <div className="right">
          <h4>{legacyIsPaid ? 'Legacy paid course' : 'Free enrollment'}</h4>
          {legacyIsPaid ? (
            <>
              <p className="paymentNote">
                This course exists only in this browser's legacy catalog and cannot be purchased through
                secure checkout. No payment was taken.
              </p>
              <p className="paymentNote">
                Publish paid courses through the instructor dashboard so checkout can process payment securely.
              </p>
              <Link to="/courses"><button type="button">Back to courses</button></Link>
            </>
          ) : (
            <>
              <p className="paymentNote">
                Enroll for free in this legacy browser course. No payment details are required.
              </p>
              <button type="button" onClick={handleLegacyFreeEnroll}>Enroll for free</button>
            </>
          )}
        </div>
      </div>
    </>
  );
};

export default Checkout;
