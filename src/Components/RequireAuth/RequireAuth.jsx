import React, { useContext } from 'react'
import { Navigate } from 'react-router-dom'
import { AuthContext } from '../../Context/AuthContext'

const ROLE_BY_TAB = {
  stud: "student",
  instr: "instructor",
  admin: "admin",
};

const DASHBOARD_BY_ROLE = {
  student: "/student",
  instructor: "/instructor",
  admin: "/admin",
};

// role: "stud" | "instr" | "admin" (same values the Login tabs use).
// Sends logged-out visitors to the login page with the right tab selected.
const RequireAuth = ({ role, children }) => {
  const { user, initializing } = useContext(AuthContext);

  if (initializing) return null;

  if (!user) return <Navigate to="/login" replace state={{ role }} />;

  if (!role) return children;

  const requiredRole = ROLE_BY_TAB[role] || role;
  if (user.role !== requiredRole) {
    return <Navigate to={DASHBOARD_BY_ROLE[user.role] || "/"} replace />;
  }

  return children;
};

export default RequireAuth
