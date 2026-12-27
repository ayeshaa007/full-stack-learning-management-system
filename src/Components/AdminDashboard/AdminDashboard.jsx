import React, { useContext, useState } from 'react';
import './AdminDashboard.css';
import { AuthContext } from '../../Context/AuthContext';
import DashboardShell from '../ui/DashboardShell';
import {
  IconBook,
  IconBuilding,
  IconCard,
  IconDashboard,
  IconFolderTree,
  IconUsers,
} from '../ui/Icons';
import AdminOverview from './AdminOverview';
import AdminUsers from './AdminUsers';
import AdminCourses from './AdminCourses';
import AdminCategories from './AdminCategories';
import AdminOrders from './AdminOrders';
import AdminAcademics from './AdminAcademics';

const TABS = [
  { key: 'overview', label: 'Overview', icon: <IconDashboard /> },
  { key: 'users', label: 'Users', icon: <IconUsers /> },
  { key: 'courses', label: 'Courses', icon: <IconBook /> },
  { key: 'categories', label: 'Categories', icon: <IconFolderTree /> },
  { key: 'orders', label: 'Orders', icon: <IconCard /> },
  { key: 'academic', label: 'Academic', icon: <IconBuilding /> },
];

const TAB_COPY = {
  overview: 'Monitor users, the course catalog, learning activity and verified commerce across the institution.',
  users: 'Search, inspect and moderate student, instructor and administrator accounts.',
  courses: 'Review published and draft courses, their curriculum and moderation status.',
  categories: 'Organise the catalog with subject categories learners browse on the public site.',
  orders: 'Inspect orders, payment attempts and fulfillment references across the platform.',
  academic:
    'Manage academic structure, course allocation, user placement, enrollment approvals, calendar events, permissions, analytics and audit logs.',
};

const AdminDashboard = () => {
  const { token, user } = useContext(AuthContext);
  const [activeTab, setActiveTab] = useState('overview');
  const isDemoAdmin = Boolean(user?.isDemo && user?.role === 'admin');
  const visibleTabs = isDemoAdmin
    ? TABS.filter((tab) => tab.key !== 'orders' && tab.key !== 'academic')
    : TABS;
  const activeTabDef = visibleTabs.find((tab) => tab.key === activeTab) || visibleTabs[0];

  return (
    <DashboardShell
      brandLabel="Admin workspace"
      identityName={user?.name || 'Administrator'}
      identityMeta="Eduvia administration"
      navItems={visibleTabs}
      activeKey={activeTab}
      onSelect={setActiveTab}
      eyebrow="Admin workspace"
      title="Institution administration"
      description={
        isDemoAdmin
          ? activeTab === 'overview'
            ? 'Read-only overview of the shared portfolio demonstration accounts and sample catalog.'
            : activeTab === 'users'
              ? 'Inspect the shared demonstration accounts. Account status changes are disabled for the public demo admin.'
              : activeTab === 'courses'
                ? 'Inspect published demonstration courses and their curriculum. Moderation controls are disabled for the public demo admin.'
                : 'Inspect course categories and demonstration catalog counts. Category edits are disabled for the public demo admin.'
          : TAB_COPY[activeTab]
      }
      actions={(
        <span className="ui-badge ui-badge--neutral">
          {activeTabDef.label} section
        </span>
      )}
      asideNote={
        isDemoAdmin ? (
          <>
            <strong>Read-only demonstration access</strong>
            This shared account can inspect demo records only. Real users, commerce data, governance settings
            and write actions are restricted by server-side policies.
          </>
        ) : (
          <>
            <strong>Administrative scope</strong>
            Account moderation, course review, category management, order inspection and the full academic
            operations workspace are separated into focused areas.
          </>
        )
      }
    >
      {activeTab === 'overview' ? (
        <AdminOverview token={token} onOpenTab={setActiveTab} readOnly={isDemoAdmin} />
      ) : null}
      {activeTab === 'users' ? <AdminUsers token={token} readOnly={isDemoAdmin} /> : null}
      {activeTab === 'courses' ? <AdminCourses token={token} readOnly={isDemoAdmin} /> : null}
      {activeTab === 'categories' ? <AdminCategories token={token} readOnly={isDemoAdmin} /> : null}
      {activeTab === 'orders' && !isDemoAdmin ? <AdminOrders token={token} /> : null}
      {activeTab === 'academic' && !isDemoAdmin ? <AdminAcademics token={token} /> : null}
    </DashboardShell>
  );
};

export default AdminDashboard;
