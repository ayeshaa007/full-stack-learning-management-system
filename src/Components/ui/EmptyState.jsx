import React from 'react';

const EmptyState = ({ icon, title, children, action = null }) => (
  <div className="ui-state ui-empty">
    {icon ? <span className="ui-empty__icon" aria-hidden="true">{icon}</span> : null}
    {title ? <strong className="ui-empty__title">{title}</strong> : null}
    {children ? <p>{children}</p> : null}
    {action}
  </div>
);

export default EmptyState;
