import React from 'react';
import { academicApi } from '../../../services/academicApi';
import { SectionCard, StatCard } from '../../ui/DashboardBits';
import { BarChart } from '../../ui/Charts';
import {
  IconAward,
  IconBook,
  IconCalendar,
  IconChart,
  IconCheck,
  IconGraduation,
  IconLayers,
  IconUsers,
} from '../../ui/Icons';
import { AcAlert, AcBadge, AcLoading } from '../../Academics/academicUi';
import { formatGpa, formatPercent, humanize } from '../../Academics/academicHelpers';
import { useAcademicLoad } from '../../Academics/useAcademicLoad';

const dash = (value, fallback = '-') =>
  value === null || value === undefined || value === '' ? fallback : value;

const AdminAnalyticsOverview = ({ token }) => {
  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.getAnalyticsOverview(token),
    [token],
    { initial: null },
  );

  if (loading && !data) return <AcLoading label="Loading academic analytics..." />;

  if (error && !data) {
    return <AcAlert onRetry={reload}>{error}</AcAlert>;
  }

  if (!data) return null;

  const structure = data.structure || {};
  const users = data.users || {};
  const courses = data.courses || {};
  const enrollments = data.enrollments || {};
  const grades = data.grades || {};
  const attendance = data.attendance || {};
  const assignments = data.assignments || {};
  const assessments = data.assessments || {};
  const enrollmentByProgram = Array.isArray(data.enrollmentByProgram) ? data.enrollmentByProgram : [];
  const coursePerformance = Array.isArray(data.coursePerformance) ? data.coursePerformance : [];
  const distribution = Array.isArray(grades.distribution) ? grades.distribution : [];

  const enrollmentChart = enrollmentByProgram
    .filter((row) => Number(row.approved) > 0 || Number(row.pending) > 0 || Number(row.rejected) > 0)
    .map((row) => ({
      label: row.code || row.program || 'Program',
      value: Number(row.approved) || 0,
    }));

  const gradeChart = distribution.map((row) => ({
    label: row.letter || 'Grade',
    value: Number(row.count) || 0,
  }));

  return (
    <div className="acadSection">
      <div className="acadToolbar">
        <div style={{ flex: 1, minWidth: 200 }}>
          <strong>Institution analytics overview</strong>
          <p className="acadItem__sub" style={{ margin: '2px 0 0' }}>
            Live figures computed from enrollments, finalized grades, attendance records, assignments and
            assessment attempts.
          </p>
        </div>
        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--secondary ui-btn--sm"
            onClick={reload}
            disabled={loading}
          >
            {loading ? 'Refreshing...' : 'Refresh'}
          </button>
        </div>
      </div>

      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      <div className="dashStats">
        <StatCard
          label="Students"
          value={Number(users.students) || 0}
          hint={`${Number(users.instructors) || 0} instructors Â· ${Number(users.admins) || 0} admins`}
          icon={<IconUsers />}
        />
        <StatCard
          label="Course catalog"
          value={Number(courses.total) || 0}
          hint={`${Number(courses.published) || 0} published Â· ${Number(courses.allocatedToProgram) || 0} allocated`}
          icon={<IconBook />}
          tone="clay"
        />
        <StatCard
          label="Approved enrollments"
          value={Number(enrollments.approved) || 0}
          hint={`${Number(enrollments.pending) || 0} pending Â· ${Number(enrollments.rejected) || 0} rejected`}
          icon={<IconGraduation />}
          tone="gold"
        />
        <StatCard
          label="Average GPA"
          value={formatGpa(grades.averageGpa)}
          hint={`${Number(grades.finalized) || 0} finalized Â· ${Number(grades.draft) || 0} draft grades`}
          icon={<IconAward />}
        />
        <StatCard
          label="Average finalized score"
          value={grades.averageScore !== null && grades.averageScore !== undefined
            ? formatPercent(grades.averageScore)
            : '-'}
          hint="Across finalized course grades"
          icon={<IconChart />}
          tone="clay"
        />
        <StatCard
          label="Attendance"
          value={formatPercent(attendance.percentage)}
          hint={`${Number(attendance.warningStudents) || 0} students below ${Number(attendance.warningThreshold) || 75}%`}
          icon={<IconCalendar />}
          tone="gold"
        />
        <StatCard
          label="Assignments"
          value={Number(assignments.published) || 0}
          hint={`${Number(assignments.submissions) || 0} submissions Â· ${Number(assignments.pendingGrading) || 0} awaiting grading`}
          icon={<IconCheck />}
        />
        <StatCard
          label="Assessments"
          value={Number(assessments.published) || 0}
          hint={`${Number(assessments.attempts) || 0} submitted attempts Â· ${Number(assessments.pendingManualGrading) || 0} awaiting manual grading`}
          icon={<IconAward />}
          tone="clay"
        />
      </div>

      <div className="acadTwoCol">
        <SectionCard
          title="Enrollment by program"
          subtitle="Approved enrollments per academic program."
        >
          {enrollmentChart.length === 0 ? (
            <p className="acadItem__sub">No enrollment activity has been recorded for programs yet.</p>
          ) : (
            <>
              <BarChart data={enrollmentChart} valueFormatter={(value) => String(value)} />
              <div className="acadStack" style={{ marginTop: 12 }}>
                {enrollmentByProgram.map((row) => (
                  <div className="acadMeterRow" key={row.programId || row.program}>
                    <div className="acadMeterRow__head">
                      <strong>{row.program || 'Program'}</strong>
                      <span className="acadItem__sub">
                        {[row.code, row.department].filter(Boolean).join(' Â· ')}
                      </span>
                    </div>
                    <div className="acadFormActions">
                      <AcBadge tone="forest">{Number(row.approved) || 0} approved</AcBadge>
                      <AcBadge tone="gold">{Number(row.pending) || 0} pending</AcBadge>
                      {Number(row.rejected) > 0 ? (
                        <AcBadge tone="danger">{Number(row.rejected)} rejected</AcBadge>
                      ) : null}
                    </div>
                  </div>
                ))}
              </div>
            </>
          )}
        </SectionCard>

        <SectionCard
          title="Grade distribution"
          subtitle="Finalized course grades by letter."
          action={(
            <AcBadge tone="neutral">
              Avg score {grades.averageScore !== null && grades.averageScore !== undefined
                ? formatPercent(grades.averageScore)
                : '-'}
            </AcBadge>
          )}
        >
          {gradeChart.length === 0 ? (
            <p className="acadItem__sub">No finalized course grades have been recorded yet.</p>
          ) : (
            <BarChart data={gradeChart} tone="clay" valueFormatter={(value) => String(value)} />
          )}

          <div className="acadBreakdown" style={{ marginTop: 14 }}>
            <div className="acadBreakdown__cell">
              <span>Faculties</span>
              <strong>{Number(structure.faculties) || 0}</strong>
            </div>
            <div className="acadBreakdown__cell">
              <span>Departments</span>
              <strong>{Number(structure.departments) || 0}</strong>
            </div>
            <div className="acadBreakdown__cell">
              <span>Programs</span>
              <strong>{Number(structure.programs) || 0}</strong>
            </div>
            <div className="acadBreakdown__cell">
              <span>Semesters</span>
              <strong>{Number(structure.semesters) || 0}</strong>
            </div>
          </div>
        </SectionCard>
      </div>

      <SectionCard
        title="Course performance"
        subtitle="Approved enrollments, finalized grades, attendance, assignment completion and assessment outcomes."
      >
        {coursePerformance.length === 0 ? (
          <p className="acadItem__sub">No courses exist yet.</p>
        ) : (
          <div className="acadTableWrap">
            <table className="acadTable">
              <thead>
                <tr>
                  <th>Course</th>
                  <th>Program / semester</th>
                  <th>Approved</th>
                  <th>Finalized grades</th>
                  <th>Avg score</th>
                  <th>Avg GPA pts</th>
                  <th>Attendance</th>
                  <th>Assignment completion</th>
                  <th>Assessment avg</th>
                  <th>Pass rate</th>
                </tr>
              </thead>
              <tbody>
                {coursePerformance.map((row) => (
                  <tr key={row.courseId || row.course}>
                    <td>
                      <strong>{row.course || 'Course'}</strong>
                      <div className="acadItem__sub">{row.courseCode || humanize(row.status) || '-'}</div>
                    </td>
                    <td>
                      {row.program || 'Unallocated'}
                      <div className="acadItem__sub">{row.semester || '-'}</div>
                    </td>
                    <td>{Number(row.approvedEnrollments) || 0}</td>
                    <td>{Number(row.gradedCount) || 0}</td>
                    <td>
                      {row.averageScore !== null && row.averageScore !== undefined
                        ? formatPercent(row.averageScore)
                        : '-'}
                    </td>
                    <td>{dash(row.averageGpaPoints !== null && row.averageGpaPoints !== undefined ? Number(row.averageGpaPoints).toFixed(2) : null)}</td>
                    <td>{formatPercent(row.attendancePercent)}</td>
                    <td>{formatPercent(row.assignmentCompletionPercent)}</td>
                    <td>{formatPercent(row.assessmentAveragePercent)}</td>
                    <td>{formatPercent(row.assessmentPassRate)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        <p className="acadItem__sub" style={{ marginTop: 10 }}>
          <IconLayers style={{ verticalAlign: 'middle' }} /> Figures update as enrollments are approved, grades are
          finalized, attendance is marked and assessments are graded.
        </p>
      </SectionCard>
    </div>
  );
};

export default AdminAnalyticsOverview;
