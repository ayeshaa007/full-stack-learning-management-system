import React, { useContext, useState } from 'react'
import './Signup.css'
import signup from '../../assets/signup.jpg'
import { Link, useNavigate } from 'react-router-dom'
import { UserContext } from '../../Context/UserContext'
import { StudentContext } from '../../Context/StudentContext'
import { InstructorContext } from '../../Context/InstructorContext'

const Signup = () => {
  const { clickSignup, setChoice, choice } = useContext(UserContext);
  const navigate = useNavigate();
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState('');

  // Same fix as Login.jsx: bind to whichever context matches the active
  // tab, instead of always reading/writing StudentContext regardless of
  // choice - otherwise instructor signup silently fills the student's
  // form fields and handleInstSignup sees empty ones.
  const { user: studentUser, handleChange: handleStudentChange } = useContext(StudentContext);
  const { user: instructorUser, handleChange: handleInstructorChange } = useContext(InstructorContext);

  const user = choice === "stud" ? studentUser : instructorUser;
  const handleChange = choice === "stud" ? handleStudentChange : handleInstructorChange;

  const child1 = choice === "stud" ? "active" : "inactive";
  const child2 = choice === "instr" ? "active" : "inactive";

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

  return (
    <div className='signup'>

      <div className="left">
        <h3>Create your account</h3>
        {choice === "stud" ? <p>Start learning in minutes.</p> : <p>Start teaching in minutes</p>}
        <div className="btns" role="group" aria-label="Account role">
          <button type="button" className={child1} aria-pressed={choice === "stud"} onClick={() => selectRole("stud")}>Student</button>
          <button type="button" className={child2} aria-pressed={choice === "instr"} onClick={() => selectRole("instr")}>Instructor</button>
        </div>
        <form onSubmit={handleSignupClick} noValidate>
          <label htmlFor="signup-name">Name</label>
          <input id="signup-name" type="text" placeholder='Your name..' name="name" value={user.name} onChange={handleChange} autoComplete="name" />
          <label htmlFor="signup-email">Email</label>
          <input id="signup-email" type="email" placeholder='Your email..' name="email" value={user.email} onChange={handleChange} autoComplete="email" />
          <label htmlFor="signup-password">Password</label>
          <input id="signup-password" type="password" placeholder='Password..' name="password" value={user.password} onChange={handleChange} autoComplete="new-password" />
          {error ? <p className="authError" role="alert">{error}</p> : null}
          <button type="submit" disabled={isSubmitting}>{isSubmitting ? 'Creating account...' : 'Create account'}</button>
        </form>
        <p>Already have an account? <Link to="/login"><span>Log in</span></Link></p>
      </div>
      <div className="right">
        <img src={signup} alt="" />
      </div>
    </div>
  )
}

export default Signup
