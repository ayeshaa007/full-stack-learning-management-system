import React, { useContext, useState } from 'react';
import './Signup.css';
import { Link, useNavigate } from 'react-router-dom';
import { UserContext } from '../../Context/UserContext';
import { StudentContext } from '../../Context/StudentContext';
import { InstructorContext } from '../../Context/InstructorContext';
import { AuthIllustration } from '../ui/Illustrations';
import { IconArrowRight, IconCheck, IconGraduation, IconUsers } from '../ui/Icons';

const Signup = () => {
  const { clickSignup, setChoice, choice } = useContext(UserContext);
  const navigate = useNavigate();
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState('');

  // Bind to whichever context matches the active tab, instead of always
  // reading/writing StudentContext regardless of choice.
  const { user: studentUser, handleChange: handleStudentChange } = useContext(StudentContext);
  const { user: instructorUser, handleChange: handleInstructorChange } = useContext(InstructorContext);

  const user = choice === 'stud' ? studentUser : instructorUser;
  const handleChange = choice === 'stud' ? handleStudentChange : handleInstructorChange;

  const selectRole = (role) => {
    setError('');
    setChoice(role);
  };

  // clickSignup returns the route to send this user to on success (or
  // an error message on failure) - Signup.jsx navigates there itself,
  // since it's the one actually rendered inside the Router.
  const handleSignupClick = async (event) => {
    event.preventDefault();
    if (isSubmitting) return;
    setError('');
    setIsSubmitting(true);
    try {
      const result = await clickSignup();
      if (result.error) {
        setError(result.error);
        return;
      }
      if (result.redirectTo) navigate(result.redirectTo);
    } finally {
      setIsSubmitting(false);
    }
  };

  const isStudent = choice !== 'instr';

  return (
    <div className="authPage signup">
      <div className="authCard">
        <aside className="authCard__art authCard__art--signup">
          <Link to="/" className="authBrand" aria-label="Eduvia home">
            <span className="authBrand__mark" aria-hidden="true"><IconGraduation /></span>
            <span className="authBrand__name">Eduvia</span>
          </Link>

          <div className="authCard__artCopy">
            <span className="ui-eyebrow">Join the campus</span>
            <h1>Create your account.</h1>
            <p>
              {isStudent
                ? 'Enroll in courses, follow your learning path and earn verifiable certificates.'
                : 'Publish your courses, guide students and follow verified earnings from one workspace.'}
            </p>
          </div>

          <AuthIllustration className="authCard__illustration" />

          <ul className="authHighlights">
            <li><IconCheck /> A single account for your learning or teaching journey</li>
            <li><IconCheck /> Transparent course progress based on real lesson completions</li>
            <li><IconCheck /> Certificates with public verification links</li>
          </ul>
        </aside>

        <section className="authCard__panel">
          <div className="authPanel__head">
            <span className="ui-eyebrow">Get started</span>
            <h2>Create your account</h2>
            <p>
              {isStudent
                ? "Start learning in minutes — it's free to join."
                : 'Start teaching in minutes — create your instructor profile.'}
            </p>
          </div>

          <div className="authRoles authRoles--two" role="group" aria-label="Account role">
            <button
              type="button"
              className={`authRoleBtn${isStudent ? ' is-active' : ''}`}
              aria-pressed={isStudent}
              onClick={() => selectRole('stud')}
            >
              <span className="authRoleBtn__icon" aria-hidden="true"><IconGraduation /></span>
              Student
            </button>
            <button
              type="button"
              className={`authRoleBtn${!isStudent ? ' is-active' : ''}`}
              aria-pressed={!isStudent}
              onClick={() => selectRole('instr')}
            >
              <span className="authRoleBtn__icon" aria-hidden="true"><IconUsers /></span>
              Instructor
            </button>
          </div>

          <form className="authForm" onSubmit={handleSignupClick} noValidate>
            <div className="ui-field">
              <label htmlFor="signup-name">Name</label>
              <input
                id="signup-name"
                className="ui-input"
                type="text"
                placeholder="Your full name"
                name="name"
                value={user.name}
                onChange={handleChange}
                autoComplete="name"
              />
            </div>

            <div className="ui-field">
              <label htmlFor="signup-email">Email</label>
              <input
                id="signup-email"
                className="ui-input"
                type="email"
                placeholder="you@university.edu"
                name="email"
                value={user.email}
                onChange={handleChange}
                autoComplete="email"
              />
            </div>

            <div className="ui-field">
              <label htmlFor="signup-password">Password</label>
              <input
                id="signup-password"
                className="ui-input"
                type="password"
                placeholder="Create a strong password"
                name="password"
                value={user.password}
                onChange={handleChange}
                autoComplete="new-password"
              />
            </div>

            {error ? <p className="authError" role="alert">{error}</p> : null}

            <button type="submit" className="ui-btn ui-btn--primary authSubmit" disabled={isSubmitting}>
              {isSubmitting ? 'Creating account...' : 'Create account'}
              {!isSubmitting ? <IconArrowRight /> : null}
            </button>
          </form>

          <div className="authPanel__foot">
            <p>
              Already have an account? <Link to="/login">Log in</Link>
            </p>
            <Link to="/" className="authBackLink">Back to home</Link>
          </div>
        </section>
      </div>
    </div>
  );
};

export default Signup;
