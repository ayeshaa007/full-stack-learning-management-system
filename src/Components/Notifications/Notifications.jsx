import React, { useCallback, useContext, useEffect, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import './Notifications.css';
import Navbar from '../Navbar/Navbar';
import { AuthContext } from '../../Context/AuthContext';
import {
  notificationApi,
  notifyNotificationsChanged,
  isSafeNotificationUrl,
} from '../../services/notificationApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime } from '../../utils/money';

const FILTERS = [
  { key: 'all', label: 'All' },
  { key: 'unread', label: 'Unread' },
  { key: 'read', label: 'Read' },
];

const CATEGORY_LABELS = {
  enrollment: 'Enrollment',
  payment: 'Payment',
  order: 'Order',
  course: 'Course',
  question: 'Question',
  answer: 'Answer',
  certificate: 'Certificate',
  account: 'Account',
};

const DASHBOARD_BY_ROLE = {
  student: '/student',
  instructor: '/instructor',
  admin: '/admin',
};

const normalizeFilter = (value) => (
  FILTERS.some((filter) => filter.key === value) ? value : 'all'
);

const normalizePage = (value) => {
  const parsed = Number.parseInt(value, 10);
  return Number.isFinite(parsed) && parsed > 0 ? parsed : 1;
};

const Notifications = () => {
  const { token, user } = useContext(AuthContext);
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();

  const filter = normalizeFilter(searchParams.get('filter'));
  const page = normalizePage(searchParams.get('page'));

  const [items, setItems] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [unreadCount, setUnreadCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [actionError, setActionError] = useState('');
  const [success, setSuccess] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [busyAction, setBusyAction] = useState(null);
  const [markAllBusy, setMarkAllBusy] = useState(false);
  const [reloadKey, setReloadKey] = useState(0);

  const updateQuery = useCallback((nextFilter, nextPage) => {
    const params = new URLSearchParams();
    if (nextFilter && nextFilter !== 'all') params.set('filter', nextFilter);
    if (nextPage && nextPage > 1) params.set('page', String(nextPage));
    setSearchParams(params, { replace: true });
  }, [setSearchParams]);

  useEffect(() => {
    if (!token) {
      setItems([]);
      setPagination(null);
      setUnreadCount(0);
      setError('You need to sign in to view your notifications.');
      setLoading(false);
      return undefined;
    }

    let cancelled = false;
    setLoading(true);
    setError('');

    notificationApi
      .list(token, { filter, page, per_page: 10 })
      .then((data) => {
        if (cancelled) return;
        setItems(data && Array.isArray(data.items) ? data.items : []);
        setPagination(data && data.pagination ? data.pagination : null);
        setUnreadCount(Math.max(0, Number(data?.unreadCount) || 0));
      })
      .catch((err) => {
        if (cancelled) return;
        setItems([]);
        setPagination(null);
        setError(getApiErrorMessage(err, 'Unable to load notifications.'));
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [token, filter, page, reloadKey]);

  const reload = () => {
    setActionError('');
    setReloadKey((key) => key + 1);
  };

  const handleFilterChange = (nextFilter) => {
    setActionError('');
    setSuccess('');
    updateQuery(nextFilter, 1);
  };

  const handlePageChange = (nextPage) => {
    if (!pagination) return;
    const target = Math.min(Math.max(1, nextPage), Math.max(1, pagination.lastPage || 1));
    if (target === page) return;
    setActionError('');
    updateQuery(filter, target);
  };

  const handleMarkRead = async (notification) => {
    if (!token || busyId) return false;

    setBusyId(notification.id);
    setBusyAction('read');
    setActionError('');
    setSuccess('');

    try {
      const updated = await notificationApi.markRead(token, notification.id);
      setItems((previous) =>
        previous.map((item) =>
          item.id === notification.id
            ? { ...item, ...(updated || {}), read: true }
            : item,
        ),
      );
      if (!notification.read) {
        setUnreadCount((count) => Math.max(0, count - 1));
      }
      setSuccess('Notification marked as read.');
      notifyNotificationsChanged();
      return true;
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to mark this notification as read.'));
      return false;
    } finally {
      setBusyId(null);
      setBusyAction(null);
    }
  };

  const handleMarkAllRead = async () => {
    if (!token || markAllBusy || unreadCount === 0) return;

    setMarkAllBusy(true);
    setActionError('');
    setSuccess('');

    try {
      await notificationApi.markAllRead(token);
      setItems((previous) =>
        previous.map((item) =>
          item.read
            ? item
            : { ...item, read: true, readAt: item.readAt || new Date().toISOString() },
        ),
      );
      setUnreadCount(0);
      setSuccess('All notifications marked as read.');
      notifyNotificationsChanged();
      if (filter === 'unread') {
        setReloadKey((key) => key + 1);
      }
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to mark all notifications as read.'));
    } finally {
      setMarkAllBusy(false);
    }
  };

  const handleDelete = async (notification) => {
    if (!token || busyId) return;

    setBusyId(notification.id);
    setBusyAction('delete');
    setActionError('');
    setSuccess('');

    try {
      await notificationApi.deleteNotification(token, notification.id);
      setSuccess('Notification deleted.');
      notifyNotificationsChanged();
      if (items.length === 1 && page > 1) {
        updateQuery(filter, page - 1);
      } else {
        setReloadKey((key) => key + 1);
      }
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete this notification.'));
    } finally {
      setBusyId(null);
      setBusyAction(null);
    }
  };

  const handleOpen = async (notification) => {
    if (!notification || busyId) return;

    const canProceed = notification.read ? true : await handleMarkRead(notification);
    if (!canProceed) return;

    if (isSafeNotificationUrl(notification.actionUrl)) {
      navigate(notification.actionUrl);
    }
  };

  const dashboardPath = DASHBOARD_BY_ROLE[user?.role] || '/';
  const emptyCopy = filter === 'unread'
    ? 'You have no unread notifications.'
    : filter === 'read'
      ? 'You have no read notifications yet.'
      : 'You have no notifications yet. Activity on your courses, orders and certificates will appear here.';

  return (
    <>
      <Navbar />
      <main className="notificationsPage">
        <div className="notificationsContainer">
          <div className="notificationsHeader">
            <div>
              <p className="notificationsEyebrow">Your account</p>
              <h1>Notifications</h1>
              <p className="notificationsSummary">
                {unreadCount > 0
                  ? `You have ${unreadCount} unread ${unreadCount === 1 ? 'notification' : 'notifications'}.`
                  : 'You have no unread notifications.'}
              </p>
            </div>
            <div className="notificationsHeaderActions">
              <Link to={dashboardPath} className="notifBtn notifBtnGhost">
                Back to dashboard
              </Link>
              <button
                type="button"
                className="notifBtn notifBtnPrimary"
                onClick={handleMarkAllRead}
                disabled={unreadCount === 0 || markAllBusy || loading}
              >
                {markAllBusy ? 'Saving...' : 'Mark all as read'}
              </button>
            </div>
          </div>

          <div className="notificationsToolbar">
            <div className="notificationsFilters" role="tablist" aria-label="Filter notifications">
              {FILTERS.map((item) => (
                <button
                  key={item.key}
                  type="button"
                  role="tab"
                  aria-selected={filter === item.key}
                  className={`notificationsFilter ${filter === item.key ? 'is-active' : ''}`}
                  onClick={() => handleFilterChange(item.key)}
                >
                  {item.label}
                </button>
              ))}
            </div>
            {pagination && pagination.total > 0 ? (
              <p className="notificationsCount">
                {pagination.total} {pagination.total === 1 ? 'notification' : 'notifications'}
              </p>
            ) : null}
          </div>

          {success ? <p className="notificationsSuccess" role="status">{success}</p> : null}
          {actionError ? <p className="notificationsActionError" role="alert">{actionError}</p> : null}

          {loading ? (
            <div className="notificationsState">
              <p>Loading notifications...</p>
            </div>
          ) : null}

          {!loading && error ? (
            <div className="notificationsState">
              <p role="alert">{error}</p>
              <button type="button" className="notifBtn notifBtnGhost" onClick={reload}>
                Try again
              </button>
            </div>
          ) : null}

          {!loading && !error && items.length === 0 ? (
            <div className="notificationsState notificationsEmpty">
              <h2>Nothing here yet</h2>
              <p>{emptyCopy}</p>
            </div>
          ) : null}

          {!loading && !error && items.length > 0 ? (
            <div className="notificationsList">
              {items.map((notification) => {
                const isBusy = busyId === notification.id;
                const canNavigate = isSafeNotificationUrl(notification.actionUrl);
                return (
                  <article
                    key={notification.id}
                    className={`notificationCard ${notification.read ? 'is-read' : 'is-unread'}`}
                  >
                    <div className="notificationCardTop">
                      <div className="notificationCardMeta">
                        <span className="notificationCategory">
                          {CATEGORY_LABELS[notification.category] || 'Notification'}
                        </span>
                        <span className={`notificationStatus ${notification.read ? 'is-read' : 'is-unread'}`}>
                          {notification.read ? 'Read' : 'Unread'}
                        </span>
                      </div>
                      <time className="notificationTime" dateTime={notification.createdAt || undefined}>
                        {formatDateTime(notification.createdAt)}
                      </time>
                    </div>

                    <h2>{notification.title || 'Notification'}</h2>
                    <p className="notificationMessage">{notification.message}</p>

                    <div className="notificationActions">
                      {canNavigate ? (
                        <button
                          type="button"
                          className="notifBtn notifBtnPrimary"
                          onClick={() => handleOpen(notification)}
                          disabled={isBusy}
                        >
                          {isBusy && busyAction === 'read'
                            ? 'Working...'
                            : notification.actionLabel || 'Open'}
                        </button>
                      ) : null}
                      {!notification.read ? (
                        <button
                          type="button"
                          className="notifBtn notifBtnGhost"
                          onClick={() => handleMarkRead(notification)}
                          disabled={isBusy}
                        >
                          {isBusy && busyAction === 'read' ? 'Saving...' : 'Mark as read'}
                        </button>
                      ) : null}
                      <button
                        type="button"
                        className="notifBtn notifBtnDanger"
                        onClick={() => handleDelete(notification)}
                        disabled={isBusy}
                      >
                        {isBusy && busyAction === 'delete' ? 'Deleting...' : 'Delete'}
                      </button>
                    </div>
                  </article>
                );
              })}
            </div>
          ) : null}

          {!loading && !error && pagination && pagination.lastPage > 1 ? (
            <div className="notificationsPagination">
              <button
                type="button"
                className="notifBtn notifBtnGhost"
                onClick={() => handlePageChange(page - 1)}
                disabled={page <= 1}
              >
                Previous
              </button>
              <p>Page {pagination.currentPage} of {pagination.lastPage}</p>
              <button
                type="button"
                className="notifBtn notifBtnGhost"
                onClick={() => handlePageChange(page + 1)}
                disabled={page >= pagination.lastPage}
              >
                Next
              </button>
            </div>
          ) : null}
        </div>
      </main>
    </>
  );
};

export default Notifications;
