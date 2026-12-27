/**
 * Decide how a route transition should affect the document scroll position.
 *
 * - Same pathname changes (filters, tabs, hashes) keep the current scroll.
 * - Back/forward restores the saved position for that history entry when known.
 * - A new pathname scrolls to its hash target when present, otherwise to the top.
 */
export const getRouteScrollPlan = ({
  previous,
  current,
  navigationType,
  savedPosition,
}) => {
  if (previous && previous.pathname === current.pathname) {
    return { type: 'none' };
  }

  if (navigationType === 'POP' && Number.isFinite(savedPosition)) {
    return { type: 'restore', top: Math.max(0, savedPosition) };
  }

  if (current.hash) {
    return { type: 'anchor', hash: current.hash };
  }

  return { type: 'top' };
};
