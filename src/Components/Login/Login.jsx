import './Login.css';
import React, { useContext, useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { UserContext } from '../../Context/UserContext';
import { StudentContext } from '../../Context/StudentContext';
import { InstructorContext } from '../../Context/InstructorContext';
import { AdminContext } from '../../Context/AdminContext';
import { AuthIllustration } from '../ui/Illustrations';
import { IconArrowRight, IconCheck, IconGraduation, IconShield, IconUsers } from '../ui/Icons';

const ROLES = [
  { value: 'stud', label: 'Student', icon: <IconGraduation /> },
  { value: 'instr', label: 'Instructor', icon: <IconUsers /> },
  { value: 'admin', label: 'Admin', icon: <IconShield /> },
];

const ROLE_HINTS = {
  stud: 'Track enrolled courses, lesson progress and certificates.',
  instr: 'Manage your courses, students, earnings and Q&A.',
  admin: 'Moderate users, courses, categories and orders.',
};

const Login = () => {
  const { clickLogin, setChoice, choice } = useContext(UserContext);
  const navigate = useNavigate();
  const location = useLocation();
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState('');

  // When RequireAuth sends someone here, pre-select the matching tab.
  useEffect(() => {
    const role = location.state && location.state.role;
    if (role) setChoice(role);
  }, [location.state, setChoice]);

  const { user: studentUser, handleChange: handleStudentChange } = useContext(StudentContext);
  const { user: instructorUser, handleChange: handleInstructorChange } = useContext(InstructorContext);
  const { user: adminUser, handleChange: handleAdminChange } = useContext(AdminContext);

  let user, handleChange;
  if (choice === 'stud') {
    user = studentUser;
    handleChange = handleStudentChange;
  } else if (choice === 'instr') {
    user = instructorUser;
    handleChange = handleInstructorChange;
  } else {
    user = adminUser;
    handleChange = handleAdminChange;
  }

  const selectRole = (role) => {
    setError('');
    setChoice(role);
  };

  const handleLoginClick = async (event) => {
    event.preventDefault();
    if (isSubmitting) return;
    setError('');
    setIsSubmitting(true);
    try {
      const result = await clickLogin();
      if (result.error) {
        setError(result.error);
        return;
      }
      if (result.redirectTo) navigate(result.redirectTo);
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div className="authPage">
      <div className="authCard">
        <aside className="authCard__art">
          <Link to="/" className="authBrand" aria-label="Eduvia home">
            <span className="authBrand__mark" aria-hidden="true">
              <IconGraduation />
            </span>
            <span className="authBrand__name">Eduvia</span>
          </Link>

          <div className="authCard__artCopy">
            <span className="ui-eyebrow">University learning platform</span>
            <h1>Return to your campus.</h1>
            <p>
              Pick up active courses, check lesson progress and keep moving along your academic
              path — all from one workspace.
            </p>
          </div>

          <AuthIllustration className="authCard__illustration" />

          <ul className="authHighlights">
            <li><IconCheck /> Real course progress from completed lessons</li>
            <li><IconCheck /> Verified certificates you can share publicly</li>
            <li><IconCheck /> Role-aware workspaces for students, faculty and admins</li>
          </ul>
        </aside>

        <section className="authCard__panel">
          <div className="authPanel__head">
            <span className="ui-eyebrow">Sign in</span>
            <h2>Welcome back</h2>
            <p>Choose your account type, then log in to continue.</p>
          </div>

          <div className="authRoles" role="group" aria-label="Account role">
            {ROLES.map((role) => {
              const active = choice === role.value;
              return (
                <button
                  key={role.value}
                  type="button"
                  className={`authRoleBtn${active ? ' is-active' : ''}`}
                  aria-pressed={active}
                  onClick={() => selectRole(role.value)}
                >
                  <span className="authRoleBtn__icon" aria-hidden="true">{role.icon}</span>
                  {role.label}
                </button>
              );
            })}
          </div>

          <p className="authRoleHint">{ROLE_HINTS[choice] || ROLE_HINTS.stud}</p>

          <form className="authForm" onSubmit={handleLoginClick} noValidate>
            <div className="ui-field">
              <label htmlFor="login-email">Email</label>
              <input
                id="login-email"
                className="ui-input"
                type="email"
                name="email"
                value={user.email}
                onChange={handleChange}
                autoComplete="email"
                placeholder="you@university.edu"
              />
            </div>

            <div className="ui-field">
              <label htmlFor="login-password">Password</label>
              <input
                id="login-password"
                className="ui-input"
                type="password"
                name="password"
                value={user.password}
                onChange={handleChange}
                autoComplete="current-password"
                placeholder="Enter your password"
              />
            </div>

            {error ? <p className="authError" role="alert">{error}</p> : null}

            <button type="submit" className="ui-btn ui-btn--primary authSubmit" disabled={isSubmitting}>
              {isSubmitting ? 'Logging in...' : 'Log in'}
              {!isSubmitting ? <IconArrowRight /> : null}
            </button>
          </form>

          <div className="authPanel__foot">
            {choice !== 'admin' ? (
              <p>
                Don&apos;t have an account?{' '}
                <Link to="/signup">Create one</Link>
              </p>
            ) : (
              <p>Administrator accounts are provisioned by the institution.</p>
            )}
            <Link to="/" className="authBackLink">Back to home</Link>
          </div>
        </section>
      </div>
    </div>
  );
};

export default Login;
