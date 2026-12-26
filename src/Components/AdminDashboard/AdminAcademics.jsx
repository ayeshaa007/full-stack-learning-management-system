import React, { useState } from 'react';
import { SubTabs } from '../Academics/academicUi';
import { useAcademicLoad } from '../Academics/useAcademicLoad';
import { academicApi } from '../../services/academicApi';
import AdminAnalyticsOverview from './academics/AdminAnalyticsOverview';
import AdminAcademicStructure from './academics/AdminAcademicStructure';
import AdminCourseAllocation from './academics/AdminCourseAllocation';
import AdminUserAcademic from './academics/AdminUserAcademic';
import AdminEnrollmentApprovals from './academics/AdminEnrollmentApprovals';
import AdminCalendarEvents from './academics/AdminCalendarEvents';
import AdminPermissions from './academics/AdminPermissions';
import AdminReports from './academics/AdminReports';
import AdminActivityLogs from './academics/AdminActivityLogs';

const SECTIONS = [
  { key: 'overview', label: 'Overview' },
  { key: 'structure', label: 'Structure' },
  { key: 'allocation', label: 'Course allocation' },
  { key: 'users', label: 'User placement' },
  { key: 'enrollments', label: 'Enrollment approvals' },
  { key: 'calendar', label: 'Calendar events' },
  { key: 'permissions', label: 'Permissions' },
  { key: 'reports', label: 'Reports' },
  { key: 'activity', label: 'Activity logs' },
];

const AdminAcademics = ({ token }) => {
  const [activeSection, setActiveSection] = useState('overview');

  const pendingState = useAcademicLoad(
    () => academicApi.listEnrollments(token, { approval_status: 'pending', per_page: 1, page: 1 }),
    [token],
    { initial: null },
  );

  const pendingCount = Number(pendingState.data?.counts?.pending) || 0;

  const tabs = SECTIONS.map((section) => (
    section.key === 'enrollments' && pendingCount > 0
      ? { ...section, badge: pendingCount }
      : section
  ));

  return (
    <section className="adminSection">
      <SubTabs
        tabs={tabs}
        active={activeSection}
        onSelect={setActiveSection}
        label="Academic administration sections"
      />

      {activeSection === 'overview' ? <AdminAnalyticsOverview token={token} /> : null}
      {activeSection === 'structure' ? <AdminAcademicStructure token={token} /> : null}
      {activeSection === 'allocation' ? <AdminCourseAllocation token={token} /> : null}
      {activeSection === 'users' ? <AdminUserAcademic token={token} /> : null}
      {activeSection === 'enrollments' ? (
        <AdminEnrollmentApprovals token={token} onPendingRefresh={pendingState.reload} />
      ) : null}
      {activeSection === 'calendar' ? <AdminCalendarEvents token={token} /> : null}
      {activeSection === 'permissions' ? <AdminPermissions token={token} /> : null}
      {activeSection === 'reports' ? <AdminReports token={token} /> : null}
      {activeSection === 'activity' ? <AdminActivityLogs token={token} /> : null}
    </section>
  );
};

export default AdminAcademics;
