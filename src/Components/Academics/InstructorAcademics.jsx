import React, { useState } from 'react';
import { SubTabs } from './academicUi';
import { useCourseOptions } from './useCourseOptions';
import InstructorAssignments from './instructor/InstructorAssignments';
import InstructorAssessments from './instructor/InstructorAssessments';
import InstructorQuestionBanks from './instructor/InstructorQuestionBanks';
import InstructorAttendance from './instructor/InstructorAttendance';
import InstructorGradebook from './instructor/InstructorGradebook';
import InstructorResources from './instructor/InstructorResources';
import InstructorSchedules from './instructor/InstructorSchedules';
import InstructorAnnouncements from './instructor/InstructorAnnouncements';
import InstructorPrerequisites from './instructor/InstructorPrerequisites';

const TABS = [
  { key: 'assignments', label: 'Assignments' },
  { key: 'assessments', label: 'Assessments' },
  { key: 'question-banks', label: 'Question banks' },
  { key: 'attendance', label: 'Attendance' },
  { key: 'gradebook', label: 'Gradebook' },
  { key: 'resources', label: 'Resources' },
  { key: 'schedules', label: 'Schedules' },
  { key: 'announcements', label: 'Announcements' },
  { key: 'prerequisites', label: 'Prerequisites' },
];

const InstructorAcademics = ({ token, courses = [] }) => {
  const [tab, setTab] = useState('assignments');
  const courseOptions = useCourseOptions(token, courses);

  return (
    <div className="acadSection">
      <SubTabs
        tabs={TABS}
        active={tab}
        onSelect={setTab}
        label="Instructor academic sections"
      />

      {tab === 'assignments' ? (
        <InstructorAssignments token={token} courseOptions={courseOptions} />
      ) : null}
      {tab === 'assessments' ? (
        <InstructorAssessments token={token} courseOptions={courseOptions} />
      ) : null}
      {tab === 'question-banks' ? (
        <InstructorQuestionBanks token={token} courseOptions={courseOptions} />
      ) : null}
      {tab === 'attendance' ? (
        <InstructorAttendance token={token} courseOptions={courseOptions} />
      ) : null}
      {tab === 'gradebook' ? (
        <InstructorGradebook token={token} courseOptions={courseOptions} />
      ) : null}
      {tab === 'resources' ? (
        <InstructorResources token={token} courseOptions={courseOptions} />
      ) : null}
      {tab === 'schedules' ? (
        <InstructorSchedules token={token} courseOptions={courseOptions} />
      ) : null}
      {tab === 'announcements' ? (
        <InstructorAnnouncements token={token} courseOptions={courseOptions} />
      ) : null}
      {tab === 'prerequisites' ? (
        <InstructorPrerequisites token={token} courseOptions={courseOptions} />
      ) : null}
    </div>
  );
};

export default InstructorAcademics;
