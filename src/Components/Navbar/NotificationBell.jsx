import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import {
  notificationApi,
  notifyNotificationsChanged,
  isSafeNotificationUrl,
  NOTIFICATIONS_CHANGED_EVENT,
} from '../../services/notificationApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime } from '../../utils/money';

const POLL_INTERVAL_MS = 30000;

const BellIcon = () => (
  <svg
    width="21"
    height="21"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="2"
    strokeLinecap="round"
    strokeLinejoin="round"
    aria-hidden="true"
  >
    <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
    <path d="M13.73 21a2 2 0 0 1-3.46 0" />
  </svg>
);

const NotificationBell = ({ token, user, onNavigate }) => {
  const navigate = useNavigate();
  const wrapperRef = useRef(null);
  const [panelOpen, setPanelOpen] = useState(false);
  const [unreadCount, setUnreadCount] = useState(0);
  const [recent, setRecent] = useState([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [markAllBusy, setMarkAllBusy] = useState(false);

  const refreshUnreadCount = useCallback(async () => {
    if (!token || !user) return;

    try {
      const data = await notificationApi.getUnreadCount(token);
      setUnreadCount(Math.max(0, Number(data?.unreadCount) || 0));
    } catch {
      // Background polling must not surface noisy errors in the navbar.
    }
  }, [token, user]);

  const loadRecent = useCallback(async () => {
    if (!token || !user) return;

    setLoading(true);
    setError('');

    try {
      const data = await notificationApi.list(token, { per_page: 6, page: 1 });
      setRecent(Array.isArray(data?.items) ? data.items : []);
      setUnreadCount(Math.max(0, Number(data?.unreadCount) || 0));
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to load notifications.'));
    } finally {
      setLoading(false);
    }
  }, [token, user]);

  useEffect(() => {
    if (!token || !user) {
      setUnreadCount(0);
      setRecent([]);
      setPanelOpen(false);
      return undefined;
    }

    refreshUnreadCount();
    const intervalId = window.setInterval(refreshUnreadCount, POLL_INTERVAL_MS);
    const handleChanged = () => refreshUnreadCount();
    window.addEventListener(NOTIFICATIONS_CHANGED_EVENT, handleChanged);

    return () => {
      window.clearInterval(intervalId);
      window.removeEventListener(NOTIFICATIONS_CHANGED_EVENT, handleChanged);
    };
  }, [token, user, refreshUnreadCount]);

  useEffect(() => {
    if (!panelOpen) return undefined;

    loadRecent();

    const handlePointerDown = (event) => {
      if (wrapperRef.current && !wrapperRef.current.contains(event.target)) {
        setPanelOpen(false);
      }
    };
    const handleKeyDown = (event) => {
      if (event.key === 'Escape') setPanelOpen(false);
    };

    document.addEventListener('mousedown', handlePointerDown);
    document.addEventListener('keydown', handleKeyDown);

    return () => {
      document.removeEventListener('mousedown', handlePointerDown);
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [panelOpen, loadRecent]);

  if (!user || !token) return null;

  const togglePanel = () => {
    setPanelOpen((open) => !open);
  };

  const markLocalRead = (notificationId) => {
    setRecent((items) =>
      items.map((item) =>
        item.id === notificationId && !item.read
          ? { ...item, read: true, readAt: new Date().toISOString() }
          : item,
      ),
    );
    setUnreadCount((count) => Math.max(0, count - 1));
  };

  const handleMarkRead = async (notification) => {
    if (!notification || notification.read || busyId) return;
    setBusyId(notification.id);
    setError('');
    try {
      await notificationApi.markRead(token, notification.id);
      markLocalRead(notification.id);
      notifyNotificationsChanged();
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to mark this notification as read.'));
    } finally {
      setBusyId(null);
    }
  };

  const handleOpenRecent = async (notification) => {
    if (!notification || busyId) return;
    setError('');

    if (!notification.read) {
      setBusyId(notification.id);
      try {
        await notificationApi.markRead(token, notification.id);
        markLocalRead(notification.id);
        notifyNotificationsChanged();
      } catch (err) {
        setError(getApiErrorMessage(err, 'Unable to mark this notification as read.'));
        setBusyId(null);
        return;
      } finally {
        setBusyId(null);
      }
    }

    if (isSafeNotificationUrl(notification.actionUrl)) {
      setPanelOpen(false);
      onNavigate?.();
      navigate(notification.actionUrl);
    }
  };

  const handleMarkAllRead = async () => {
    if (!token || markAllBusy || unreadCount === 0) return;
    setMarkAllBusy(true);
    setError('');
    try {
      await notificationApi.markAllRead(token);
      setRecent((items) => items.map((item) => (
        item.read ? item : { ...item, read: true, readAt: new Date().toISOString() }
      )));
      setUnreadCount(0);
      notifyNotificationsChanged();
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to mark all notifications as read.'));
    } finally {
      setMarkAllBusy(false);
    }
  };

  const badgeText = unreadCount > 99 ? '99+' : String(unreadCount);

  return (
    <div
      className="navbarNotifications"
      ref={wrapperRef}
      onClick={(event) => event.stopPropagation()}
    >
      <button
        type="button"
        className="navbarNotificationBell"
        aria-label={unreadCount > 0 ? `Notifications, ${unreadCount} unread` : 'Notifications'}
        aria-haspopup="true"
        aria-expanded={panelOpen}
        onClick={togglePanel}
      >
        <BellIcon />
        {unreadCount > 0 ? (
          <span className="navbarNotificationBadge" aria-hidden="true">{badgeText}</span>
        ) : null}
      </button>

      {panelOpen ? (
        <div className="navbarNotificationPanel" role="region" aria-label="Recent notifications">
          <div className="navbarNotificationHead">
            <div>
              <p className="navbarNotificationTitle">Notifications</p>
              <p className="navbarNotificationSubtitle">
                {unreadCount > 0 ? `${unreadCount} unread` : 'You are all caught up'}
              </p>
            </div>
            <button
              type="button"
              className="navbarNotificationTextBtn"
              disabled={unreadCount === 0 || markAllBusy}
              onClick={handleMarkAllRead}
            >
              {markAllBusy ? 'Saving...' : 'Mark all read'}
            </button>
          </div>

          <div className="navbarNotificationBody">
            {loading ? (
              <p className="navbarNotificationState">Loading notifications...</p>
            ) : null}

            {!loading && error ? (
              <div className="navbarNotificationState">
                <p role="alert">{error}</p>
                <button type="button" className="navbarNotificationTextBtn" onClick={loadRecent}>
                  Try again
                </button>
              </div>
            ) : null}

            {!loading && !error && recent.length === 0 ? (
              <p className="navbarNotificationState">No notifications yet.</p>
            ) : null}

            {!loading && !error && recent.length > 0 ? (
              <div className="navbarNotificationList">
                {recent.map((notification) => (
                  <div
                    className={`navbarNotificationItem ${notification.read ? '' : 'is-unread'}`}
                    key={notification.id}
                  >
                    <button
                      type="button"
                      className="navbarNotificationItemMain"
                      onClick={() => handleOpenRecent(notification)}
                      disabled={busyId === notification.id}
                    >
                      <div className="navbarNotificationItemTop">
                        {!notification.read ? (
                          <span className="navbarNotificationUnreadDot" aria-hidden="true" />
                        ) : null}
                        <p className="navbarNotificationItemTitle">{notification.title || 'Notification'}</p>
                      </div>
                      <p className="navbarNotificationItemMessage">{notification.message}</p>
                      <p className="navbarNotificationItemMeta">
                        {formatDateTime(notification.createdAt)}
                        {notification.read ? '' : ' • Unread'}
                      </p>
                    </button>
                    {!notification.read ? (
                      <button
                        type="button"
                        className="navbarNotificationReadBtn"
                        onClick={() => handleMarkRead(notification)}
                        disabled={busyId === notification.id}
                        aria-label={`Mark "${notification.title || 'notification'}" as read`}
                      >
                        {busyId === notification.id ? '...' : 'Mark read'}
                      </button>
                    ) : null}
                  </div>
                ))}
              </div>
            ) : null}
          </div>

          <div className="navbarNotificationFoot">
            <Link
              to="/notifications"
              className="navbarNotificationViewAll"
              onClick={() => {
                setPanelOpen(false);
                onNavigate?.();
              }}
            >
              View all notifications
            </Link>
          </div>
        </div>
      ) : null}
    </div>
  );
};

export default NotificationBell;
