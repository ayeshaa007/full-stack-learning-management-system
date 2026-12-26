import React, { useContext, useEffect, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import './Navbar.css';
import logo from '../../assets/logo.png';
import { AuthContext } from '../../Context/AuthContext';
import NotificationBell from './NotificationBell';
import { IconClose, IconLogout, IconMenu } from '../ui/Icons';

const DASHBOARD_BY_ROLE = {
  student: { path: '/student', label: 'My learning' },
  instructor: { path: '/instructor', label: 'Teaching studio' },
  admin: { path: '/admin', label: 'Admin console' },
};

const PUBLIC_LINKS = [
  { to: '/', label: 'Home', end: true },
  { to: '/courses', label: 'Courses' },
  { to: '/QandA', label: 'Q&A' },
  { to: '/certificates/verify', label: 'Verify certificate' },
  { to: '/about', label: 'About' },
];

const initialsFor = (name = '') => {
  const parts = String(name).trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return 'U';
  return `${parts[0][0]}${parts.length > 1 ? parts[parts.length - 1][0] : ''}`.toUpperCase();
};

const Navbar = () => {
  const { user, token, logout } = useContext(AuthContext);
  const navigate = useNavigate();
  const location = useLocation();
  const [open, setOpen] = useState(false);

  const dashboard = user ? DASHBOARD_BY_ROLE[user.role] || null : null;

  useEffect(() => {
    setOpen(false);
  }, [location.pathname]);

  useEffect(() => {
    if (!open) return undefined;
    const handleKeyDown = (event) => {
      if (event.key === 'Escape') setOpen(false);
    };
    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [open]);

  const handleLogout = async () => {
    await logout();
    setOpen(false);
    navigate('/');
  };

  return (
    <header className="navbar">
      <nav className="navbar__inner ui-container" aria-label="Primary navigation">
        <Link to="/" className="navbar__brand" aria-label="Eduvia home">
          <span className="navbar__mark">
            <img src={logo} alt="" />
          </span>
          <span className="navbar__brandText">
            <strong>Eduvia</strong>
            <small>University Learning</small>
          </span>
        </Link>

        <button
          type="button"
          className="navbar__toggle"
          aria-label={open ? 'Close navigation menu' : 'Open navigation menu'}
          aria-expanded={open}
          aria-controls="primary-menu"
          onClick={() => setOpen((value) => !value)}
        >
          {open ? <IconClose /> : <IconMenu />}
        </button>

        <div id="primary-menu" className={`navbar__menu${open ? ' is-open' : ''}`}>
          <ul className="navbar__links">
            {PUBLIC_LINKS.map((link) => (
              <li key={link.to}>
                <NavLink
                  to={link.to}
                  end={link.end}
                  className={({ isActive }) => `navbar__link${isActive ? ' is-active' : ''}`}
                >
                  {link.label}
                </NavLink>
              </li>
            ))}
          </ul>

          <div className="navbar__actions">
            {dashboard ? (
              <>
                <NotificationBell token={token} user={user} onNavigate={() => setOpen(false)} />
                <Link to={dashboard.path} className="navbar__account">
                  <span className="navbar__avatar" aria-hidden="true">{initialsFor(user?.name)}</span>
                  <span className="navbar__accountText">
                    <strong>{dashboard.label}</strong>
                    <small>{user?.name}</small>
                  </span>
                </Link>
                <button
                  type="button"
                  className="navbar__iconBtn"
                  onClick={handleLogout}
                  aria-label="Log out"
                  title="Log out"
                >
                  <IconLogout />
                </button>
              </>
            ) : (
              <>
                <Link to="/login" className="ui-btn ui-btn--ghost ui-btn--sm">Log in</Link>
                <Link to="/signup" className="ui-btn ui-btn--primary ui-btn--sm">Get started</Link>
              </>
            )}
          </div>
        </div>
      </nav>
    </header>
  );
};

export default Navbar;
