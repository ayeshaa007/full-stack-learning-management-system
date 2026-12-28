import React from 'react';

const baseProps = {
  width: 20,
  height: 20,
  viewBox: '0 0 24 24',
  fill: 'none',
  stroke: 'currentColor',
  strokeWidth: 1.8,
  strokeLinecap: 'round',
  strokeLinejoin: 'round',
  'aria-hidden': true,
  focusable: false,
};

export const IconArrowRight = (props) => (
  <svg {...baseProps} {...props}><path d="M5 12h14" /><path d="m13 6 6 6-6 6" /></svg>
);
export const IconBook = (props) => (
  <svg {...baseProps} {...props}><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5z" /><path d="M4 5.5v16" /><path d="M8 7h8M8 11h6" /></svg>
);
export const IconGraduation = (props) => (
  <svg {...baseProps} {...props}><path d="m2 9 10-5 10 5-10 5z" /><path d="M6 11.5V16c3 2.5 9 2.5 12 0v-4.5" /><path d="M22 9v6" /></svg>
);
export const IconCompass = (props) => (
  <svg {...baseProps} {...props}><circle cx="12" cy="12" r="9" /><path d="m15.5 8.5-2 5-5 2 2-5z" /></svg>
);
export const IconLayers = (props) => (
  <svg {...baseProps} {...props}><path d="m12 3 9 5-9 5-9-5z" /><path d="m3 13 9 5 9-5" /><path d="m3 17 9 5 9-5" /></svg>
);
export const IconUsers = (props) => (
  <svg {...baseProps} {...props}><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M22 21v-2a4 4 0 0 0-3-3.87" /><path d="M16 3.13a4 4 0 0 1 0 7.75" /></svg>
);
export const IconChart = (props) => (
  <svg {...baseProps} {...props}><path d="M3 3v18h18" /><path d="M7 16v-4M12 16V8M17 16v-6" /></svg>
);
export const IconSparkles = (props) => (
  <svg {...baseProps} {...props}><path d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z" /><path d="m19 15 .8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z" /></svg>
);
export const IconCheck = (props) => (
  <svg {...baseProps} {...props}><circle cx="12" cy="12" r="9" /><path d="m8.5 12.5 2.5 2.5 4.5-5" /></svg>
);
export const IconPlay = (props) => (
  <svg {...baseProps} {...props}><circle cx="12" cy="12" r="9" /><path d="m10 8.5 6 3.5-6 3.5z" /></svg>
);
export const IconCalendar = (props) => (
  <svg {...baseProps} {...props}><rect x="3" y="5" width="18" height="16" rx="3" /><path d="M8 3v4M16 3v4M3 10h18" /></svg>
);
export const IconBuilding = (props) => (
  <svg {...baseProps} {...props}><path d="M4 21V8l8-5 8 5v13" /><path d="M9 21v-5h6v5M9 11h.01M15 11h.01M9 7.5h.01M15 7.5h.01" /></svg>
);
export const IconShield = (props) => (
  <svg {...baseProps} {...props}><path d="M12 3 4.5 6v5.5c0 4.4 3.1 8.3 7.5 9.5 4.4-1.2 7.5-5.1 7.5-9.5V6z" /><path d="m9 12 2 2 4-4" /></svg>
);
export const IconClock = (props) => (
  <svg {...baseProps} {...props}><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
);
export const IconAward = (props) => (
  <svg {...baseProps} {...props}><circle cx="12" cy="9" r="5.5" /><path d="m8.5 13.5-1 7 4.5-2.5 4.5 2.5-1-7" /></svg>
);
export const IconMessage = (props) => (
  <svg {...baseProps} {...props}><path d="M21 12a8 8 0 0 1-8 8H4l2.2-3.3A8 8 0 1 1 21 12z" /><path d="M8.5 11h7M8.5 14.5h4" /></svg>
);
export const IconCard = (props) => (
  <svg {...baseProps} {...props}><rect x="2.5" y="5" width="19" height="14" rx="3" /><path d="M2.5 10h19M6.5 15h4" /></svg>
);
export const IconDashboard = (props) => (
  <svg {...baseProps} {...props}><rect x="3" y="3" width="7.5" height="9" rx="2" /><rect x="13.5" y="3" width="7.5" height="5.5" rx="2" /><rect x="3" y="15" width="7.5" height="6" rx="2" /><rect x="13.5" y="11.5" width="7.5" height="9.5" rx="2" /></svg>
);
export const IconFolderTree = (props) => (
  <svg {...baseProps} {...props}><path d="M3 6h6l2 2h10v11H3z" /><path d="M12 11v3M8 14h8" /></svg>
);
export const IconPlus = (props) => (
  <svg {...baseProps} {...props}><path d="M12 5v14M5 12h14" /></svg>
);
export const IconLogout = (props) => (
  <svg {...baseProps} {...props}><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /><path d="m16 17 5-5-5-5M21 12H9" /></svg>
);
export const IconChevronRight = (props) => (
  <svg {...baseProps} {...props}><path d="m9 6 6 6-6 6" /></svg>
);
export const IconChevronDown = (props) => (
  <svg {...baseProps} {...props}><path d="m6 9 6 6 6-6" /></svg>
);
export const IconLock = (props) => (
  <svg {...baseProps} {...props}><rect x="4.5" y="10.5" width="15" height="10" rx="2.5" /><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5" /><path d="M12 14.5v2.5" /></svg>
);
export const IconFileText = (props) => (
  <svg {...baseProps} {...props}><path d="M6 3h8l4 4v14H6z" /><path d="M14 3v5h5" /><path d="M9 13h6M9 17h4" /></svg>
);
export const IconLink = (props) => (
  <svg {...baseProps} {...props}><path d="M10 13a5 5 0 0 0 7.1 0l2-2A5 5 0 0 0 12 4l-1.1 1.1" /><path d="M14 11a5 5 0 0 0-7.1 0l-2 2A5 5 0 0 0 12 20l1.1-1.1" /></svg>
);
export const IconVideo = (props) => (
  <svg {...baseProps} {...props}><rect x="3" y="5" width="14" height="14" rx="3" /><path d="m17 10 4-2v8l-4-2z" /></svg>
);
export const IconSearch = (props) => (
  <svg {...baseProps} {...props}><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
);
export const IconMenu = (props) => (
  <svg {...baseProps} {...props}><path d="M4 7h16M4 12h16M4 17h16" /></svg>
);
export const IconClose = (props) => (
  <svg {...baseProps} {...props}><path d="m6 6 12 12M18 6 6 18" /></svg>
);
export const IconStar = (props) => (
  <svg {...baseProps} {...props}><path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z" /></svg>
);
export const IconMapPin = (props) => (
  <svg {...baseProps} {...props}><path d="M12 21s7-5.5 7-11a7 7 0 1 0-14 0c0 5.5 7 11 7 11z" /><circle cx="12" cy="10" r="2.5" /></svg>
);
export const IconTrending = (props) => (
  <svg {...baseProps} {...props}><path d="m3 17 6-6 4 4 8-8" /><path d="M15 7h6v6" /></svg>
);
export const IconMail = (props) => (
  <svg {...baseProps} {...props}><rect x="3" y="5" width="18" height="14" rx="3" /><path d="m4 7 8 6 8-6" /></svg>
);
