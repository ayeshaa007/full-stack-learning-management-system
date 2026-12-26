import { useEffect, useState } from 'react';
import { academicApi } from '../../services/academicApi';

/**
 * Instructor course options for academic editors. Prefers the courses already
 * loaded by the dashboard and falls back to the real analytics endpoint.
 */
export const useCourseOptions = (token, provided = []) => {
  const [courses, setCourses] = useState(Array.isArray(provided) ? provided : []);
  const hasProvided = Array.isArray(provided) && provided.length > 0;

  useEffect(() => {
    if (Array.isArray(provided) && provided.length > 0) {
      setCourses(provided);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [provided]);

  useEffect(() => {
    if (hasProvided || !token) return undefined;
    let cancelled = false;
    academicApi
      .getInstructorAnalytics(token)
      .then((data) => {
        if (!cancelled) setCourses(Array.isArray(data?.courses) ? data.courses : []);
      })
      .catch(() => {
        if (!cancelled) setCourses([]);
      });
    return () => {
      cancelled = true;
    };
  }, [token, hasProvided]);

  return courses;
};

export default useCourseOptions;
