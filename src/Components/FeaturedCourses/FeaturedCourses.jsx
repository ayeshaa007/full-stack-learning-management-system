import React, { useContext } from 'react'
import './FeaturedCourses.css'
import { Link } from 'react-router-dom'
import { CatalogContext } from '../../Context/CatalogContext'

const FeaturedCourses = () => {
  const {
    categories,
    categoriesLoading,
    categoriesError,
    reloadCategories,
    selectCategoryFilter,
  } = useContext(CatalogContext);

  return (
    <div className='featured'>
      <h2>Browse by category</h2>
      {categoriesLoading ? (
        <p className="featuredState" style={{ color: "#5B6472", padding: "10px 18px" }}>Loading categories...</p>
      ) : categoriesError ? (
        <div className="featuredState" style={{ padding: "10px 18px" }}>
          <p style={{ color: "#A5301F" }}>{categoriesError}</p>
          <button type="button" className="featuredRetry" onClick={reloadCategories}>Try again</button>
        </div>
      ) : categories.length === 0 ? (
        <p className="featuredState" style={{ color: "#5B6472", padding: "10px 18px" }}>
          No categories are available yet.
        </p>
      ) : (
        <div className="feature_list">
          {categories.map((item) => {
            const count = Number(item.coursesCount) || 0;
            return (
              <Link
                to="/courses"
                className="list_item"
                key={item.slug}
                onClick={() => selectCategoryFilter(item.slug)}
              >
                <span className="icon" aria-hidden="true">{item.icon || "\u{1F4DA}"}</span>
                <div className="data">
                  <h3>{item.name}</h3>
                  <p>{count} {count === 1 ? "course" : "courses"}</p>
                </div>
              </Link>
            );
          })}
        </div>
      )}
    </div>
  )
}

export default FeaturedCourses
