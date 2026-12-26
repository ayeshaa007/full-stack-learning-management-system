import React, { useContext } from 'react';
import './BlueBar.css';
import { Link } from 'react-router-dom';
import { AuthContext } from '../../Context/AuthContext';
import { IconArrowRight } from '../ui/Icons';

const DASHBOARD_BY_ROLE = {
  student: '/student',
  instructor: '/instructor',
  admin: '/admin',
};

const BlueBar = () => {
  const { user } = useContext(AuthContext);
  const dashboardPath = user ? DASHBOARD_BY_ROLE[user.role] : null;

  return (
    <section className="blueBar">
      <div className="blueBar__inner ui-container">
        <div className="blueBar__content">
          <span className="ui-eyebrow blueBar__eyebrow">Your next chapter</span>
          <h2>Start learning with a clear academic path.</h2>
          <p>
            Join as a student or share your expertise as an instructor. Every course,
            lesson, and certificate stays organized in one place.
          </p>
        </div>
        <div className="blueBar__actions">
          {dashboardPath ? (
            <Link to={dashboardPath} className="ui-btn ui-btn--light ui-btn--lg">
              Open dashboard <IconArrowRight />
            </Link>
          ) : (
            <>
              <Link to="/signup" className="ui-btn ui-btn--light ui-btn--lg">
                Create free account <IconArrowRight />
              </Link>
              <Link to="/courses" className="ui-btn ui-btn--outlineLight ui-btn--lg">
                Browse courses
              </Link>
            </>
          )}
        </div>
      </div>
    </section>
  );
};

export default BlueBar;
