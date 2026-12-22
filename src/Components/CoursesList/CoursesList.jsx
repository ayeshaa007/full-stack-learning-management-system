import React, { useContext, useState } from 'react'
import './CoursesList.css'
import { Link, useNavigate } from 'react-router-dom'
import { CatalogContext } from '../../Context/CatalogContext';
import { formatMoney } from '../../utils/money';

const CoursesList = () => {
  const navigate = useNavigate();
  const [showSuggestions, setShowSuggestions] = useState(false);
  const {
    courses,
    pagination,
    loading,
    error,
    retry,
    sidebarFilter,
    handleSearchChange,
    selectCategoryFilter,
    suggestions,
    suggestionsLoading,
    suggestionsError,
    sort,
    setSort,
    page,
    setPage,
    hasActiveFilters,
  } = useContext(CatalogContext);

  const searchValue = sidebarFilter.search;
  const suggestionsOpen = showSuggestions && searchValue.trim() !== '';

  const handleSuggestionClick = (suggestion) => {
    setShowSuggestions(false);
    if (!suggestion) return;

    if (suggestion.type === 'course' && suggestion.courseId) {
      navigate(`/courses/${encodeURIComponent(suggestion.courseId)}`);
      return;
    }

    if (suggestion.type === 'category' && suggestion.slug) {
      selectCategoryFilter(suggestion.slug);
    }
  };

  return (
    <div className='coursesList'>
      <div className="head">
        <div className="searchBox">
          <input
            type="text"
            placeholder='Search courses... '
            value={searchValue}
            onChange={(event) => {
              handleSearchChange(event);
              setShowSuggestions(true);
            }}
            onFocus={() => setShowSuggestions(true)}
            onBlur={() => setShowSuggestions(false)}
            aria-label="Search courses"
            autoComplete="off"
          />
          {suggestionsOpen ? (
            <div className="suggestionsDropdown" role="listbox" aria-label="Search suggestions">
              {suggestionsLoading ? (
                <p className="suggestionState">Loading suggestions...</p>
              ) : suggestionsError ? (
                <p className="suggestionState suggestionState--error">{suggestionsError}</p>
              ) : suggestions.length === 0 ? (
                <p className="suggestionState">No suggestions found.</p>
              ) : (
                suggestions.map((item, index) => (
                  <button
                    type="button"
                    key={`${item.type}-${item.courseId || item.slug || index}`}
                    className="suggestionItem"
                    role="option"
                    aria-selected="false"
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => handleSuggestionClick(item)}
                  >
                    <span className="suggestionType">
                      {item.type === 'course' ? 'Course' : 'Category'}
                    </span>
                    <span>{item.label}</span>
                  </button>
                ))
              )}
            </div>
          ) : null}
        </div>
        <div className="sort">
          <label>Sort:
            <select value={sort} onChange={(e) => setSort(e.target.value)}>
              <option value="relevance">Relevance</option>
              <option value="newest">Newest</option>
              <option value="oldest">Oldest</option>
              <option value="rating">Top Rated</option>
              <option value="popularity">Most Popular</option>
              <option value="price_asc">Price: Low to High</option>
              <option value="price_desc">Price: High to Low</option>
              <option value="title_asc">Title: A to Z</option>
              <option value="title_desc">Title: Z to A</option>
            </select>
          </label>
        </div>
      </div>

      {loading ? (
        <p className="listState" style={{ color: "#5B6472" }}>Loading courses...</p>
      ) : error ? (
        <div className="listState">
          <p style={{ color: "#A5301F" }}>{error}</p>
          <button type="button" className="stateBtn" onClick={retry}>Try again</button>
        </div>
      ) : (
        <>
          <div className="courses_list">
            {courses.length === 0 ? (
              <p style={{ color: "#5B6472", gridColumn: "1 / -1" }}>
                {hasActiveFilters ? "No courses match your filters." : "No courses available yet."}
              </p>
            ) : (
              courses.map((item) => (
                <div className="course" key={item.id}>
                  <Link to={`/courses/${item.id}`}>
                    {item.thumbnail ? (
                      <img src={item.thumbnail} alt={item.title} />
                    ) : (
                      <div className="thumbPlaceholder">No thumbnail</div>
                    )}
                    <div className="data">
                      <h3>{item.title}</h3>
                      <p>by {item.instructor ? item.instructor.name : "Instructor"}</p>
                      <span>{item.priceCents === 0 ? "Free" : formatMoney(item.priceCents, item.currency)}</span>
                    </div>
                  </Link>
                </div>
              ))
            )}
          </div>

          {pagination && pagination.lastPage > 1 ? (
            <div className="pagination">
              <button
                type="button"
                disabled={pagination.currentPage <= 1}
                onClick={() => setPage(Math.max(1, page - 1))}
              >
                Previous
              </button>
              <span>Page {pagination.currentPage} of {pagination.lastPage}</span>
              <button
                type="button"
                disabled={pagination.currentPage >= pagination.lastPage}
                onClick={() => setPage(page + 1)}
              >
                Next
              </button>
            </div>
          ) : null}
        </>
      )}
    </div>
  )
}

export default CoursesList
