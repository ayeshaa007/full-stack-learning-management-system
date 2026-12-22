import './Login.css'
import React, { useContext, useEffect, useState } from 'react'
import login from '../../assets/login.jpg'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { UserContext } from '../../Context/UserContext'
import { StudentContext } from '../../Context/StudentContext'
import { InstructorContext } from '../../Context/InstructorContext'
import { AdminContext } from '../../Context/AdminContext'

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
  if (choice === "stud") {
    user = studentUser;
    handleChange = handleStudentChange;
  } else if (choice === "instr") {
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
    <div className='login'>
      <div className="left">
        <img src={login} alt="" />
      </div>
      <div className="right">
        <h3>Welcome back</h3>
        <p>Login to continue Learning</p>
        <div className="btns" role="group" aria-label="Account role">
          <button type="button" className={choice === "stud" ? "active" : "inactive"} aria-pressed={choice === "stud"} onClick={() => selectRole("stud")}>Student</button>
          <button type="button" className={choice === "instr" ? "active" : "inactive"} aria-pressed={choice === "instr"} onClick={() => selectRole("instr")}>Instructor</button>
          <button type="button" className={choice === "admin" ? "active" : "inactive"} aria-pressed={choice === "admin"} onClick={() => selectRole("admin")}>Admin</button>
        </div>

        <form onSubmit={handleLoginClick} noValidate>
          <label htmlFor="login-email">Email</label>
          <input id="login-email" type="email" name="email" value={user.email} onChange={handleChange} autoComplete="email" />
          <label htmlFor="login-password">Password</label>
          <input id="login-password" type="password" name="password" value={user.password} onChange={handleChange} autoComplete="current-password" />
          {error ? <p className="authError" role="alert">{error}</p> : null}
          <button type="submit" disabled={isSubmitting}>{isSubmitting ? 'Logging in...' : 'Login'}</button>
        </form>

        {choice !== "admin" ? (
          <p>Don't have an account? <Link to="/signup"><span>Sign up</span></Link></p>
        ) : null}
      </div>
    </div>
  )
}

export default Login
