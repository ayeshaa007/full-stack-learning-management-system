import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { AcademicContext } from './AcademicContext';
import { academicApi } from '../services/academicApi';

const EMPTY_STRUCTURE = {
  institution: null,
  summary: {
    publishedCourses: 0,
    totalCourses: 0,
    instructors: 0,
    students: 0,
    enrollments: 0,
    faculties: 0,
    departments: 0,
    programs: 0,
    averageRating: 0,
  },
  currentSession: null,
  faculties: [],
  sessions: [],
};

const AcademicProvider = ({ children }) => {
  const [structure, setStructure] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);

  const reload = useCallback(() => {
    setReloadKey((key) => key + 1);
  }, []);

  useEffect(() => {
    const controller = new AbortController();

    setLoading(true);
    setError('');

    academicApi
      .getStructure({ signal: controller.signal })
      .then((data) => {
        if (controller.signal.aborted) return;
        setStructure(data || EMPTY_STRUCTURE);
      })
      .catch((err) => {
        if (controller.signal.aborted || (err && err.name === 'AbortError')) return;
        setStructure(null);
        setError(err && err.message ? err.message : 'Unable to load the academic structure.');
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });

    return () => controller.abort();
  }, [reloadKey]);

  const value = useMemo(
    () => ({
      structure: structure || EMPTY_STRUCTURE,
      loading,
      error,
      reload,
    }),
    [structure, loading, error, reload],
  );

  return <AcademicContext.Provider value={value}>{children}</AcademicContext.Provider>;
};

export default AcademicProvider;
