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
import { StatCard, SectionCard, StatusPill } from '../ui/DashboardBits';
import { BarChart } from '../ui/Charts';
import {
  IconAward,
  IconBook,
  IconCalendar,
  IconCard,
  IconMessage,
  IconUsers,
} from '../ui/Icons';

const titleCase = (value) => {
  const text = String(value || '').trim();
  if (!text) return '';
  return text.charAt(0).toUpperCase() + text.slice(1);
};

const activityIcon = (type) => {
  if (type === 'user_registered') return <IconUsers />;
  if (type === 'course_created') return <IconBook />;
  if (type === 'enrollment_created') return <IconAward />;
  if (type === 'order_created' || type === 'payment_recorded') return <IconCard />;
  if (type === 'certificate_issued') return <IconAward />;
  if (type === 'question_created') return <IconMessage />;
  return <IconCalendar />;
};

const AdminOverview = ({ token, onOpenTab, readOnly = false }) => {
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

  const roleData = [
    { label: 'Students', value: Number(users.byRole?.student) || 0 },
    { label: 'Instructors', value: Number(users.byRole?.instructor) || 0 },
    { label: 'Admins', value: Number(users.byRole?.admin) || 0 },
  ];

  const courseStatusData = [
    { label: 'Published', value: Number(courses.byStatus?.published) || 0 },
    { label: 'Draft', value: Number(courses.byStatus?.draft) || 0 },
  ];

  const enrollmentStatusData = [
    { label: 'Active', value: Number(enrollments.byStatus?.active) || 0 },
    { label: 'Completed', value: Number(enrollments.byStatus?.completed) || 0 },
  ];

  const orderStatusLabels = {
    paid: 'Paid',
    pending: 'Pending',
    failed: 'Failed',
    cancelled: 'Cancelled',
    refunded: 'Refunded',
  };

  return (
    <section className="adminSection adminOverview">
      <div className="sectionHeader">
        <div>
          <span className="ui-eyebrow">Platform overview</span>
          <h3>Institution at a glance</h3>
          <p className="sectionHint">
            {readOnly
              ? 'Live statistics for shared demonstration records. Real accounts and commerce data are hidden.'
              : 'Live statistics from persisted records — users, catalog, learning activity and verified payments.'}
          </p>
        </div>
        <button
          type="button"
          className="ui-btn ui-btn--secondary ui-btn--sm"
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
          <div className="dashStats">
            <StatCard
              label="Total users"
              value={Number(users.total) || 0}
              hint={`${Number(users.active) || 0} active · ${Number(users.inactive) || 0} deactivated`}
              icon={<IconUsers />}
            />
            <StatCard
              label="Courses"
              value={Number(courses.total) || 0}
              hint={`${Number(courses.byStatus?.published) || 0} published · ${Number(courses.byStatus?.draft) || 0} drafts`}
              icon={<IconBook />}
              tone="clay"
            />
            <StatCard
              label="Enrollments"
              value={Number(enrollments.total) || 0}
              hint={`${Number(enrollments.byStatus?.active) || 0} active · ${Number(enrollments.byStatus?.completed) || 0} completed`}
              icon={<IconAward />}
              tone="gold"
            />
            {!readOnly ? (
              <StatCard
                label="Verified revenue"
                value={formatMoney(revenue.verifiedCents ?? 0, revenue.currency || 'USD')}
                hint={`${Number(revenue.verifiedPaymentsCount) || 0} succeeded payment${Number(revenue.verifiedPaymentsCount) === 1 ? '' : 's'} in ${revenue.currency || 'USD'}`}
                icon={<IconCard />}
              />
            ) : null}
          </div>

          <div className="overviewGrid adminOverview__charts">
            <SectionCard
              title="Users by role"
              subtitle="Distribution of accounts across the platform."
            >
              <BarChart data={roleData} tone="forest" />
            </SectionCard>

            <SectionCard
              title="Catalog & learning status"
              subtitle="Course publishing state and enrollment completion."
            >
              <div className="adminOverview__splitCharts">
                <div>
                  <p className="adminOverview__chartLabel">Courses</p>
                  <BarChart data={courseStatusData} tone="clay" />
                </div>
                <div>
                  <p className="adminOverview__chartLabel">Enrollments</p>
                  <BarChart data={enrollmentStatusData} tone="forest" />
                </div>
              </div>
            </SectionCard>
          </div>

          {!readOnly ? (
          <div className="overviewGrid adminOverview__charts">
            <SectionCard
              title="Verified revenue"
              subtitle="Only succeeded payments are counted toward revenue."
              action={(
                <button
                  type="button"
                  className="ui-btn ui-btn--ghost ui-btn--sm"
                  onClick={() => onOpenTab && onOpenTab('orders')}
                >
                  View orders
                </button>
              )}
            >
              <div className="adminOverview__revenue">
                <strong className="revenueValue">
                  {formatMoney(revenue.verifiedCents ?? 0, revenue.currency || 'USD')}
                </strong>
                <p className="panelHint">
                  {Number(revenue.verifiedPaymentsCount) || 0} succeeded payment
                  {(Number(revenue.verifiedPaymentsCount) || 0) === 1 ? '' : 's'} in {revenue.currency || 'USD'}.
                </p>
              </div>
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
            </SectionCard>

            <SectionCard
              title="Commerce pipeline"
              subtitle="Orders and payment attempts by status."
            >
              <div className="adminOverview__statusBlocks">
                <div>
                  <p className="adminOverview__chartLabel">
                    Orders <span className="ui-badge ui-badge--neutral">{Number(orders.total) || 0} total</span>
                  </p>
                  <div className="adminOverview__pills">
                    {Object.entries(orders.byStatus || {}).map(([status, count]) => (
                      <span className="adminOverview__pillStat" key={status}>
                        <StatusBadge status={status} />
                        <strong>{count}</strong>
                      </span>
                    ))}
                  </div>
                  <p className="panelHint">
                    {Object.entries(orderStatusLabels)
                      .filter(([status]) => Number(orders.byStatus?.[status]) > 0)
                      .map(([status, label]) => `${orders.byStatus[status]} ${label.toLowerCase()}`)
                      .join(' · ') || 'No orders recorded yet.'}
                  </p>
                </div>
                <div>
                  <p className="adminOverview__chartLabel">
                    Payments <span className="ui-badge ui-badge--neutral">{Number(payments.total) || 0} attempts</span>
                  </p>
                  <ul className="breakdownList">
                    {Object.entries(payments.byStatus || {}).map(([status, count]) => (
                      <li key={status}>
                        <StatusBadge status={status} />
                        <strong>{count}</strong>
                      </li>
                    ))}
                  </ul>
                </div>
              </div>
            </SectionCard>
          </div>
          ) : null}

          <SectionCard
            title="Recent platform activity"
            subtitle={readOnly
              ? 'Latest changes among shared demonstration records.'
              : 'Latest accounts, courses, enrollments and commerce events.'}
            action={(
              <StatusPill status="neutral">{activities.length} recent events</StatusPill>
            )}
          >
            {activities.length === 0 ? (
              <EmptyState>No platform activity has been recorded yet.</EmptyState>
            ) : (
              <ul className="adminActivityList">
                {activities.map((activity, index) => (
                  <li className="adminActivityItem" key={`${activity.type}-${activity.occurredAt}-${index}`}>
                    <span className="adminActivityItem__icon" aria-hidden="true">
                      {activityIcon(activity.type)}
                    </span>
                    <div className="adminActivityItem__main">
                      <p className="activityDescription">{activity.description}</p>
                      <span className="activityMeta">{titleCase(formatStatus(activity.type))}</span>
                    </div>
                    <span className="activityTime">{formatDateTime(activity.occurredAt)}</span>
                  </li>
                ))}
              </ul>
            )}
          </SectionCard>
        </>
      ) : null}

      {!loading && !dashboard && !error ? (
        <EmptyState>No dashboard data is available yet.</EmptyState>
      ) : null}
    </section>
  );
};

export default AdminOverview;
