import { useEffect, useLayoutEffect, useRef } from 'react';
import { useLocation, useNavigationType } from 'react-router-dom';
import { getRouteScrollPlan } from '../../utils/scroll';

const INSTANT = 'instant';
const RESTORE_TIMEOUT_MS = 1500;

const maxScrollTop = () => Math.max(0, document.documentElement.scrollHeight - window.innerHeight);

const scrollWindowTo = (top) => {
  window.scrollTo({ top: Math.max(0, top), left: 0, behavior: INSTANT });
};

const ScrollToTop = () => {
  const location = useLocation();
  const navigationType = useNavigationType();
  const previousRef = useRef(null);
  const positionsRef = useRef(new Map());
  const activeKeyRef = useRef(location.key);

  useEffect(() => {
    if (typeof window === 'undefined') return undefined;
    const previousRestoration = window.history.scrollRestoration;
    window.history.scrollRestoration = 'manual';

    return () => {
      window.history.scrollRestoration = previousRestoration;
    };
  }, []);

  // Track every scroll position for the active history entry. Recording it as
  // the user scrolls prevents the browser's scroll clamping during the next
  // route's DOM update from erasing the saved back/forward position.
  useEffect(() => {
    if (typeof window === 'undefined') return undefined;
    const savePosition = () => {
      const key = activeKeyRef.current;
      if (key !== null && key !== undefined) {
        positionsRef.current.set(key, window.scrollY);
      }
    };
    window.addEventListener('scroll', savePosition, { passive: true });
    return () => window.removeEventListener('scroll', savePosition);
  }, []);

  useLayoutEffect(() => {
    if (typeof window === 'undefined') return undefined;

    const previous = previousRef.current;
    previousRef.current = location;
    activeKeyRef.current = location.key;

    const savedPosition = positionsRef.current.get(location.key);
    const plan = getRouteScrollPlan({
      previous,
      current: location,
      navigationType,
      savedPosition,
    });

    if (plan.type === 'none') return undefined;

    let cancelled = false;
    let frame = 0;
    let observer = null;
    let timeoutId = 0;
    let removeInputListeners = null;

    const stopRestore = () => {
      cancelled = true;
      if (frame) {
        window.cancelAnimationFrame(frame);
        frame = 0;
      }
      if (observer) {
        observer.disconnect();
        observer = null;
      }
      if (timeoutId) {
        window.clearTimeout(timeoutId);
        timeoutId = 0;
      }
      if (removeInputListeners) {
        removeInputListeners();
        removeInputListeners = null;
      }
    };

    frame = window.requestAnimationFrame(() => {
      if (cancelled) return;

      if (plan.type === 'top') {
        scrollWindowTo(0);
        return;
      }

      if (plan.type === 'anchor') {
        let targetId = plan.hash.slice(1);
        try {
          targetId = decodeURIComponent(targetId);
        } catch {
          // Keep the raw fragment if it is not valid percent-encoding.
        }
        const target = targetId ? document.getElementById(targetId) : null;
        if (target) {
          target.scrollIntoView({ behavior: INSTANT, block: 'start' });
          return;
        }
        scrollWindowTo(0);
        return;
      }

      // Restore a saved back/forward position. Route content may still be
      // loading, so wait briefly for the document to grow tall enough instead
      // of restoring to a clamped position on a short loading page.
      const target = Math.max(0, plan.top);
      if (maxScrollTop() >= target) {
        scrollWindowTo(target);
        return;
      }

      scrollWindowTo(maxScrollTop());

      const finish = () => {
        if (cancelled) return;
        stopRestore();
        scrollWindowTo(target);
      };

      const maybeFinish = () => {
        if (!cancelled && maxScrollTop() >= target) finish();
      };

      // Manual input during the short wait should keep the user's position.
      const onUserInput = () => stopRestore();
      window.addEventListener('wheel', onUserInput, { passive: true });
      window.addEventListener('touchstart', onUserInput, { passive: true });
      window.addEventListener('mousedown', onUserInput);
      window.addEventListener('keydown', onUserInput);
      removeInputListeners = () => {
        window.removeEventListener('wheel', onUserInput);
        window.removeEventListener('touchstart', onUserInput);
        window.removeEventListener('mousedown', onUserInput);
        window.removeEventListener('keydown', onUserInput);
      };

      if (typeof ResizeObserver !== 'undefined') {
        observer = new ResizeObserver(maybeFinish);
        observer.observe(document.body);
        observer.observe(document.documentElement);
      }

      timeoutId = window.setTimeout(finish, RESTORE_TIMEOUT_MS);
    });

    return () => stopRestore();
  }, [location, navigationType]);

  return null;
};

export default ScrollToTop;
