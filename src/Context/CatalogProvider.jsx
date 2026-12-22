import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { CatalogContext } from './CatalogContext';
import { courseApi } from '../services/courseApi';

const DEFAULT_FILTERS = {
  search: '',
  categories: [],
  levels: [],
  price: [],
  minRating: '',
  minPrice: '',
  maxPrice: '',
};

const SEARCH_DEBOUNCE_MS = 300;

const toCents = (value) => {
  if (value === '' || value === null || value === undefined) return undefined;
  const amount = Number(value);
  if (!Number.isFinite(amount) || amount < 0) return undefined;
  return Math.round(amount * 100);
};

const CatalogProvider = ({ children }) => {
  const [categories, setCategories] = useState([]);
  const [categoriesLoading, setCategoriesLoading] = useState(true);
  const [categoriesError, setCategoriesError] = useState('');
  const [categoriesReloadKey, setCategoriesReloadKey] = useState(0);

  const [sidebarFilter, setSidebarFilter] = useState(DEFAULT_FILTERS);
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [sort, setSortState] = useState('newest');
  const [page, setPage] = useState(1);
  const [courses, setCourses] = useState([]);
  const [pagination, setPagination] = useState({
    currentPage: 1,
    lastPage: 1,
    perPage: 9,
    total: 0,
    from: null,
    to: null,
  });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);

  const [suggestions, setSuggestions] = useState([]);
  const [suggestionsLoading, setSuggestionsLoading] = useState(false);
  const [suggestionsError, setSuggestionsError] = useState('');

  const reloadCategories = useCallback(() => {
    setCategoriesReloadKey((key) => key + 1);
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    setCategoriesLoading(true);
    setCategoriesError('');

    courseApi
      .getCategories({ signal: controller.signal })
      .then((data) => {
        setCategories(Array.isArray(data) ? data : []);
      })
      .catch((err) => {
        if (err && err.name === 'AbortError') return;
        setCategoriesError(err && err.message ? err.message : 'Unable to load categories.');
      })
      .finally(() => {
        if (!controller.signal.aborted) setCategoriesLoading(false);
      });

    return () => controller.abort();
  }, [categoriesReloadKey]);

  // Debounce the search term before firing catalog or suggestion requests.
  useEffect(() => {
    if (sidebarFilter.search.trim() === '') {
      setDebouncedSearch('');
      return undefined;
    }

    const timer = setTimeout(() => {
      setDebouncedSearch(sidebarFilter.search);
    }, SEARCH_DEBOUNCE_MS);

    return () => clearTimeout(timer);
  }, [sidebarFilter.search]);

  const trimmedSearch = debouncedSearch.trim();

  useEffect(() => {
    const controller = new AbortController();

    if (!trimmedSearch) {
      setSuggestions([]);
      setSuggestionsLoading(false);
      setSuggestionsError('');
      return undefined;
    }

    setSuggestionsLoading(true);
    setSuggestionsError('');

    courseApi
      .getSearchSuggestions({ q: trimmedSearch, limit: 6 }, { signal: controller.signal })
      .then((data) => {
        if (controller.signal.aborted) return;
        setSuggestions(data && Array.isArray(data.suggestions) ? data.suggestions : []);
      })
      .catch((err) => {
        if (err && err.name === 'AbortError') return;
        setSuggestions([]);
        setSuggestionsError(err && err.message ? err.message : 'Unable to load suggestions.');
      })
      .finally(() => {
        if (!controller.signal.aborted) setSuggestionsLoading(false);
      });

    return () => controller.abort();
  }, [trimmedSearch]);

  const {
    categories: selectedCategories,
    levels: selectedLevels,
    price: selectedPrice,
    minRating,
    minPrice,
    maxPrice,
  } = sidebarFilter;

  const query = useMemo(() => {
    const params = {
      search: trimmedSearch || undefined,
      categories: selectedCategories,
      levels: selectedLevels,
      sort,
      page,
      per_page: 9,
    };

    if (selectedPrice.length === 1) {
      if (selectedPrice[0] === 'free') {
        params.price_type = 'free';
      } else if (selectedPrice[0] === 'paid') {
        params.price_type = 'paid';
      }
    }

    const minPriceCents = toCents(minPrice);
    if (minPriceCents !== undefined) params.min_price = minPriceCents;

    const maxPriceCents = toCents(maxPrice);
    if (maxPriceCents !== undefined) params.max_price = maxPriceCents;

    if (minRating !== '') params.min_rating = minRating;

    return params;
  }, [
    trimmedSearch,
    selectedCategories,
    selectedLevels,
    selectedPrice,
    minRating,
    minPrice,
    maxPrice,
    sort,
    page,
  ]);

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError('');

    courseApi
      .getCourses(query, { signal: controller.signal })
      .then((data) => {
        setCourses(Array.isArray(data.items) ? data.items : []);
        setPagination(
          data.pagination || {
            currentPage: 1,
            lastPage: 1,
            perPage: 9,
            total: 0,
            from: null,
            to: null,
          },
        );
      })
      .catch((err) => {
        if (err && err.name === 'AbortError') return;
        setCourses([]);
        setError(err && err.message ? err.message : 'Unable to load courses.');
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });

    return () => controller.abort();
  }, [query, reloadKey]);

  const retry = useCallback(() => {
    setReloadKey((key) => key + 1);
  }, []);

  const handleSearchChange = useCallback((eventOrValue) => {
    const value = typeof eventOrValue === 'string'
      ? eventOrValue
      : eventOrValue.target.value;
    setSidebarFilter((prev) => ({ ...prev, search: value }));
    setPage(1);
  }, []);

  const handleFilterChange = useCallback((type, value) => {
    setSidebarFilter((prev) => {
      const key = type === 'category' ? 'categories' : type === 'level' ? 'levels' : 'price';
      const current = prev[key] || [];
      const next = current.includes(value)
        ? current.filter((item) => item !== value)
        : [...current, value];
      return { ...prev, [key]: next };
    });
    setPage(1);
  }, []);

  const handleRatingChange = useCallback((eventOrValue) => {
    const value = typeof eventOrValue === 'string'
      ? eventOrValue
      : eventOrValue.target.value;
    setSidebarFilter((prev) => ({ ...prev, minRating: value }));
    setPage(1);
  }, []);

  const handlePriceRangeChange = useCallback((field, value) => {
    if (field !== 'minPrice' && field !== 'maxPrice') return;
    setSidebarFilter((prev) => ({ ...prev, [field]: value }));
    setPage(1);
  }, []);

  const selectCategoryFilter = useCallback((categorySlug) => {
    if (!categorySlug) return;
    setSidebarFilter({
      ...DEFAULT_FILTERS,
      categories: [categorySlug],
    });
    setDebouncedSearch('');
    setPage(1);
  }, []);

  const clearFilters = useCallback(() => {
    setSidebarFilter(DEFAULT_FILTERS);
    setDebouncedSearch('');
    setPage(1);
  }, []);

  const setSort = useCallback((value) => {
    setSortState(value);
    setPage(1);
  }, []);

  const hasActiveFilters = Boolean(
    sidebarFilter.search.trim() ||
      sidebarFilter.categories.length ||
      sidebarFilter.levels.length ||
      sidebarFilter.price.length ||
      sidebarFilter.minRating !== '' ||
      sidebarFilter.minPrice !== '' ||
      sidebarFilter.maxPrice !== '',
  );

  const value = useMemo(
    () => ({
      categories,
      categoriesLoading,
      categoriesError,
      reloadCategories,
      courses,
      pagination,
      loading,
      error,
      retry,
      sidebarFilter,
      handleSearchChange,
      handleFilterChange,
      handleRatingChange,
      handlePriceRangeChange,
      clearFilters,
      selectCategoryFilter,
      suggestions,
      suggestionsLoading,
      suggestionsError,
      sort,
      setSort,
      page,
      setPage,
      hasActiveFilters,
    }),
    [
      categories,
      categoriesLoading,
      categoriesError,
      reloadCategories,
      courses,
      pagination,
      loading,
      error,
      retry,
      sidebarFilter,
      handleSearchChange,
      handleFilterChange,
      handleRatingChange,
      handlePriceRangeChange,
      clearFilters,
      selectCategoryFilter,
      suggestions,
      suggestionsLoading,
      suggestionsError,
      sort,
      setSort,
      page,
      hasActiveFilters,
    ],
  );

  return <CatalogContext.Provider value={value}>{children}</CatalogContext.Provider>;
};

export default CatalogProvider;
