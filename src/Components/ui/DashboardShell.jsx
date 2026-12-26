import React from 'react';
import { motion, useReducedMotion } from 'motion/react';
import './dashboard.css';
import Navbar from '../Navbar/Navbar';

/**
 * Shared workspace shell for the student, instructor and administration
 * dashboards. It owns only presentation and keyboard semantics; each
 * dashboard keeps its own tab state and data-loading behavior.
 */
const DashboardShell = ({
  brandLabel = 'Workspace',
  identityName = '',
  identityMeta = '',
  navItems = [],
  activeKey,
  onSelect,
  title,
  description,
  eyebrow,
  actions = null,
  asideNote = null,
  children,
}) => {
  const reduceMotion = useReducedMotion();

  return (
    <>
      <Navbar />
      <div className="dashShell">
        <div className="dashShell__inner ui-container">
          <aside className="dashSidebar" aria-label="Workspace navigation">
            <div className="dashSidebar__identity">
              <span className="dashSidebar__eyebrow">{brandLabel}</span>
              <strong>{identityName}</strong>
              {identityMeta ? <small>{identityMeta}</small> : null}
            </div>

            <nav className="dashSidebar__nav">
              {navItems.map((item) => {
                const isActive = String(activeKey) === String(item.key);
                return (
                  <button
                    key={item.key}
                    type="button"
                    className={`dashNavItem${isActive ? ' is-active' : ''}`}
                    aria-current={isActive ? 'page' : undefined}
                    onClick={() => onSelect(item.key)}
                  >
                    {item.icon ? (
                      <span className="dashNavItem__icon" aria-hidden="true">{item.icon}</span>
                    ) : null}
                    <span className="dashNavItem__label">{item.label}</span>
                    {item.badge !== undefined && item.badge !== null ? (
                      <span className="dashNavItem__badge">{item.badge}</span>
                    ) : null}
                  </button>
                );
              })}
            </nav>

            {asideNote ? <div className="dashSidebar__note">{asideNote}</div> : null}
          </aside>

          <main className="dashMain">
            <header className="dashHeader">
              <div className="dashHeader__copy">
                {eyebrow ? <span className="ui-eyebrow">{eyebrow}</span> : null}
                <h1>{title}</h1>
                {description ? <p className="ui-lede">{description}</p> : null}
              </div>
              {actions ? <div className="dashHeader__actions">{actions}</div> : null}
            </header>

            <motion.div
              key={String(activeKey)}
              className="dashBody"
              initial={reduceMotion ? false : { opacity: 0, y: 10 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.32, ease: [0.22, 1, 0.36, 1] }}
            >
              {children}
            </motion.div>
          </main>
        </div>
      </div>
    </>
  );
};

export default DashboardShell;
