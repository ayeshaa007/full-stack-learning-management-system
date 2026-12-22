import React, { useCallback, useEffect, useState } from 'react';
import { adminApi } from '../../services/adminApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime, formatMoney } from '../../utils/money';
import { formatStatus } from '../../utils/status';
import {
  EmptyState,
  Feedback,
  LoadingState,
  StatusBadge,
} from './AdminShared';

const AdminOverview = ({ token }) => {
  const [dashboard, setDashboard] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [refreshKey, setRefreshKey] = useState(0);

  const loadDashboard = useCallback(async () => {
    if (!token) {
      setDashboard(null);
      setError('You need to sign in as an administrator to view the dashboard.');
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');

    try {
      const data = await adminApi.getDashboard(token);
      setDashboard(data);
    } catch (err) {
      setDashboard(null);
      setError(getApiErrorMessage(err, 'Unable to load dashboard statistics.'));
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    loadDashboard();
  }, [loadDashboard, refreshKey]);

  const users = dashboard?.users || {};
  const courses = dashboard?.courses || {};
  const enrollments = dashboard?.enrollments || {};
  const orders = dashboard?.orders || {};
  const payments = dashboard?.payments || {};
  const revenue = dashboard?.revenue || {};
  const activities = Array.isArray(dashboard?.recentActivity) ? dashboard.recentActivity : [];

  return (
    <section className="adminSection">
      <div className="sectionHeader">
        <div>
          <h3>Admin overview</h3>
          <p className="sectionHint">Live platform statistics from persisted database records.</p>
        </div>
        <button
          type="button"
          className="secondaryBtn"
          onClick={() => setRefreshKey((key) => key + 1)}
          disabled={loading}
        >
          {loading ? 'Refreshing...' : 'Refresh statistics'}
        </button>
      </div>

      <Feedback error={error} />

      {loading && !dashboard ? (
        <LoadingState label="Loading dashboard statistics..." />
      ) : null}

      {!loading && dashboard ? (
        <>
          <div className="statRow">
            <div className="item">
              <p>Total users</p>
              <span>{users.total ?? 0}</span>
              <small>
                {(users.byRole?.admin ?? 0)} admins · {(users.byRole?.instructor ?? 0)} instructors ·{' '}
                {(users.byRole?.student ?? 0)} students
              </small>
              <small>{users.inactive ?? 0} deactivated accounts</small>
            </div>
            <div className="item">
              <p>Total courses</p>
              <span>{courses.total ?? 0}</span>
              <small>
                {courses.byStatus?.published ?? 0} published · {courses.byStatus?.draft ?? 0} drafts
              </small>
            </div>
            <div className="item">
              <p>Total enrollments</p>
              <span>{enrollments.total ?? 0}</span>
              <small>
                {enrollments.byStatus?.active ?? 0} active · {enrollments.byStatus?.completed ?? 0}{' '}
                completed
              </small>
            </div>
            <div className="item">
              <p>Total orders</p>
              <span>{orders.total ?? 0}</span>
              <small>
                {orders.byStatus?.paid ?? 0} paid · {orders.byStatus?.pending ?? 0} pending ·{' '}
                {orders.byStatus?.failed ?? 0} failed · {orders.byStatus?.cancelled ?? 0} cancelled
              </small>
            </div>
          </div>

          <div className="overviewGrid">
            <div className="panel">
              <h4>Verified revenue</h4>
              <div className="revenueValue">
                {formatMoney(revenue.verifiedCents ?? 0, revenue.currency || 'USD')}
              </div>
              <p className="panelHint">
                {revenue.verifiedPaymentsCount ?? 0} succeeded payment
                {(revenue.verifiedPaymentsCount ?? 0) === 1 ? '' : 's'} in {revenue.currency || 'USD'}.
                Only verified succeeded payments are counted.
              </p>
              {Array.isArray(revenue.byCurrency) && revenue.byCurrency.length > 0 ? (
                <ul className="breakdownList">
                  {revenue.byCurrency.map((entry) => (
                    <li key={entry.currency}>
                      <span>
                        {entry.currency} · {entry.paymentsCount} payment
                        {entry.paymentsCount === 1 ? '' : 's'}
                      </span>
                      <strong>{formatMoney(entry.verifiedCents, entry.currency)}</strong>
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="panelHint">No succeeded payments have been recorded yet.</p>
              )}
            </div>

            <div className="panel">
              <h4>Payments by status</h4>
              <ul className="breakdownList">
                {Object.entries(payments.byStatus || {}).map(([status, count]) => (
                  <li key={status}>
                    <StatusBadge status={status} />
                    <strong>{count}</strong>
                  </li>
                ))}
              </ul>
              <p className="panelHint">Total payment attempts recorded: {payments.total ?? 0}</p>
            </div>
          </div>

          <div className="panel">
            <h4>Recent platform activity</h4>
            {activities.length === 0 ? (
              <p className="panelHint">No platform activity has been recorded yet.</p>
            ) : (
              <ul className="activityList">
                {activities.map((activity, index) => (
                  <li className="activityItem" key={`${activity.type}-${activity.occurredAt}-${index}`}>
                    <div>
                      <p className="activityDescription">{activity.description}</p>
                      <span className="activityMeta">{formatStatus(activity.type)}</span>
                    </div>
                    <span className="activityTime">{formatDateTime(activity.occurredAt)}</span>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </>
      ) : null}

      {!loading && !dashboard && !error ? (
        <EmptyState>No dashboard data is available yet.</EmptyState>
      ) : null}
    </section>
  );
};

export default AdminOverview;
