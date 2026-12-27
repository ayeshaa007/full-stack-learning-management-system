import { useEffect, useRef } from 'react';
import { useLocation, useNavigationType } from 'react-router-dom';
import { getRouteScrollPlan } from '../../utils/scroll';

const ScrollToTop = () => {
  const location = useLocation();
  const navigationType = useNavigationType();
  const previousRef = useRef(null);
  const positionsRef = useRef(new Map());

  useEffect(() => {
    if (typeof window === 'undefined') return undefined;
    const previousRestoration = window.history.scrollRestoration;
    window.history.scrollRestoration = 'manual';

    return () => {
      window.history.scrollRestoration = previousRestoration;
    };
  }, []);

  useEffect(() => {
    if (typeof window === 'undefined') return;

    const previous = previousRef.current;
    if (previous) {
      positionsRef.current.set(previous.key, window.scrollY);
    }
    previousRef.current = location;

    const savedPosition = positionsRef.current.get(location.key);
    const plan = getRouteScrollPlan({
      previous,
      current: location,
      navigationType,
      savedPosition,
    });

    if (plan.type === 'none') return;

    window.requestAnimationFrame(() => {
      if (plan.type === 'restore') {
        window.scrollTo({ top: plan.top, left: 0, behavior: 'auto' });
        return;
      }

      if (plan.type === 'anchor') {
        const targetId = decodeURIComponent(plan.hash.slice(1));
        const target = targetId ? document.getElementById(targetId) : null;
        if (target) {
          target.scrollIntoView();
          return;
        }
      }

      window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
    });
  }, [location, navigationType]);

  return null;
};

export default ScrollToTop;
