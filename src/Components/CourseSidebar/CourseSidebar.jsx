import React, { useContext } from 'react'
import './CourseSidebar.css'
import { CatalogContext } from '../../Context/CatalogContext';

const LEVELS = ["Beginner", "Intermediate", "Advanced"];
const RATING_OPTIONS = [
  { value: "", label: "Any rating" },
  { value: "4.5", label: "4.5 & up" },
  { value: "4", label: "4.0 & up" },
  { value: "3", label: "3.0 & up" },
  { value: "2", label: "2.0 & up" },
  { value: "1", label: "1.0 & up" },
];

const CourseSidebar = () => {
  const {
    categories,
    categoriesLoading,
    categoriesError,
    sidebarFilter,
    handleFilterChange,
    handleRatingChange,
    handlePriceRangeChange,
    clearFilters,
    hasActiveFilters,
  } = useContext(CatalogContext);

  return (
    <div className='courseSidebar'>
      <div className="sidebarHead">
        <h2>Filters</h2>
        {hasActiveFilters ? (
          <button type="button" className="clearFiltersBtn" onClick={clearFilters}>
            Clear
          </button>
        ) : null}
      </div>

      <div className="category">
        <h3>Category</h3>
        {categoriesLoading ? (
          <p style={{ color: "#5B6472" }}>Loading categories...</p>
        ) : categoriesError ? (
          <p style={{ color: "#A5301F" }}>{categoriesError}</p>
        ) : categories.length === 0 ? (
          <p style={{ color: "#5B6472" }}>No categories available.</p>
        ) : (
          categories.map((category) => (
            <label key={category.slug}>
              <input
                type="checkbox"
                checked={sidebarFilter.categories.includes(category.slug)}
                onChange={() => handleFilterChange("category", category.slug)}
              />
              {category.name}
            </label>
          ))
        )}
      </div>

      <div className="level">
        <h3>Level</h3>
        {LEVELS.map((level) => (
          <label key={level}>
            <input
              type="checkbox"
              checked={sidebarFilter.levels.includes(level)}
              onChange={() => handleFilterChange("level", level)}
            />
            {level}
          </label>
        ))}
      </div>

      <div className="price">
        <h3>Price</h3>
        <label>
          <input
            type="checkbox"
            checked={sidebarFilter.price.includes("free")}
            onChange={() => handleFilterChange("price", "free")}
          />
          Free
        </label>
        <label>
          <input
            type="checkbox"
            checked={sidebarFilter.price.includes("paid")}
            onChange={() => handleFilterChange("price", "paid")}
          />
          Paid
        </label>
        <div className="priceRange">
          <label>
            Min ($)
            <input
              type="number"
              min="0"
              step="1"
              value={sidebarFilter.minPrice}
              onChange={(event) => handlePriceRangeChange("minPrice", event.target.value)}
              placeholder="0"
            />
          </label>
          <label>
            Max ($)
            <input
              type="number"
              min="0"
              step="1"
              value={sidebarFilter.maxPrice}
              onChange={(event) => handlePriceRangeChange("maxPrice", event.target.value)}
              placeholder="Any"
            />
          </label>
        </div>
      </div>

      <div className="rating">
        <h3>Rating</h3>
        <select
          aria-label="Minimum rating"
          value={sidebarFilter.minRating}
          onChange={handleRatingChange}
        >
          {RATING_OPTIONS.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
      </div>
    </div>
  )
}

export default CourseSidebar
