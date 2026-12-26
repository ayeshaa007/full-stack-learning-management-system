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

  const activeTabDef = TABS.find((tab) => tab.key === activeTab) || TABS[0];

  return (
    <DashboardShell
      brandLabel="Admin workspace"
      identityName={user?.name || 'Administrator'}
      identityMeta="Eduvia administration"
      navItems={TABS}
      activeKey={activeTab}
      onSelect={setActiveTab}
      eyebrow="Admin workspace"
      title="Institution administration"
      description={TAB_COPY[activeTab]}
      actions={(
        <span className="ui-badge ui-badge--neutral">
          {activeTabDef.label} section
        </span>
      )}
      asideNote={(
        <>
          <strong>Administrative scope</strong>
          Account moderation, course review, category management, order inspection and the full academic
          operations workspace are separated into focused areas.
        </>
      )}
    >
      {activeTab === 'overview' ? (
        <AdminOverview token={token} onOpenTab={setActiveTab} />
      ) : null}
      {activeTab === 'users' ? <AdminUsers token={token} /> : null}
      {activeTab === 'courses' ? <AdminCourses token={token} /> : null}
      {activeTab === 'categories' ? <AdminCategories token={token} /> : null}
      {activeTab === 'orders' ? <AdminOrders token={token} /> : null}
      {activeTab === 'academic' ? <AdminAcademics token={token} /> : null}
    </DashboardShell>
  );
};

export default AdminDashboard;
