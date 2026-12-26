import { useCallback, useEffect, useRef, useState } from 'react';
import { getApiErrorMessage } from '../../utils/apiError';

/**
 * Small data-loading hook for academic panels. Runs `loader` whenever `deps`
 * change or `reload()` is called, ignoring responses from stale requests.
 */
export const useAcademicLoad = (
  loader,
  deps = [],
  { initial = null, fallbackMessage = 'Unable to load academic records.' } = {},
) => {
  const [data, setData] = useState(initial);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);
  const loaderRef = useRef(loader);
  loaderRef.current = loader;

  useEffect(() => {
    let cancelled = false;
    setLoading(true);
    setError('');

    Promise.resolve()
      .then(() => loaderRef.current())
      .then((result) => {
        if (!cancelled) setData(result);
      })
      .catch((err) => {
        if (!cancelled) setError(getApiErrorMessage(err, fallbackMessage));
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [...deps, reloadKey]);

  const reload = useCallback(() => setReloadKey((key) => key + 1), []);

  return { data, setData, loading, error, reload, setError };
};

export default useAcademicLoad;
