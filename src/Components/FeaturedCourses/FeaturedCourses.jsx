import React, { useContext, useEffect, useState } from 'react';
import './FeaturedCourses.css';
import { Link } from 'react-router-dom';
import { CatalogContext } from '../../Context/CatalogContext';
import { courseApi } from '../../services/courseApi';
import { formatMoney } from '../../utils/money';
import { Reveal } from '../ui/Motion';
import EmptyState from '../ui/EmptyState';
import {
  IconArrowRight,
  IconBook,
  IconLayers,
  IconStar,
} from '../ui/Icons';

const FeaturedCourses = () => {
  const {
    categories,
    categoriesLoading,
    categoriesError,
    reloadCategories,
    selectCategoryFilter,
  } = useContext(CatalogContext);

  const [popular, setPopular] = useState([]);
  const [popularLoading, setPopularLoading] = useState(true);
  const [popularError, setPopularError] = useState('');
  const [popularReloadKey, setPopularReloadKey] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setPopularLoading(true);
    setPopularError('');

    courseApi
      .getCourses({ per_page: 3, sort: 'popularity' }, { signal: controller.signal })
      .then((data) => {
        if (controller.signal.aborted) return;
        setPopular(Array.isArray(data.items) ? data.items : []);
      })
      .catch((err) => {
        if (controller.signal.aborted || (err && err.name === 'AbortError')) return;
        setPopular([]);
        setPopularError(err && err.message ? err.message : 'Unable to load popular courses.');
      })
      .finally(() => {
        if (!controller.signal.aborted) setPopularLoading(false);
      });

    return () => controller.abort();
  }, [popularReloadKey]);

  return (
    <section className="featured ui-section" id="catalog">
      <div className="ui-container">
        <Reveal>
          <div className="ui-section-head">
            <div>
              <span className="ui-eyebrow">Academic catalog</span>
              <h2>Browse by discipline</h2>
              <p className="ui-lede">
                Start with a faculty area, then narrow down by level, rating, or price in the
                full course catalog.
              </p>
            </div>
            <Link to="/courses" className="ui-btn ui-btn--secondary">
              View all courses <IconArrowRight />
            </Link>
          </div>
        </Reveal>

        {categoriesLoading ? (
          <div className="feature_list" aria-hidden="true">
            {[0, 1, 2, 3].map((index) => (
              <div className="list_item list_item--skeleton" key={index}>
                <span className="ui-skeleton icon" />
                <div className="data">
                  <span className="ui-skeleton featured__skeletonTitle" />
                  <span className="ui-skeleton featured__skeletonMeta" />
                </div>
              </div>
            ))}
          </div>
        ) : categoriesError ? (
          <EmptyState
            icon={<IconLayers />}
            title="Categories could not be loaded"
            action={(
              <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reloadCategories}>
                Try again
              </button>
            )}
          >
            {categoriesError}
          </EmptyState>
        ) : categories.length === 0 ? (
          <EmptyState icon={<IconLayers />} title="No categories yet">
            Categories will appear here as soon as the catalog is configured.
          </EmptyState>
        ) : (
          <div className="feature_list">
            {categories.map((item, index) => {
              const count = Number(item.coursesCount) || 0;
              return (
                <Reveal key={item.slug} delay={Math.min(index * 0.04, 0.24)}>
                  <Link
                    to="/courses"
                    className={`list_item list_item--tone-${index % 4}`}
                    onClick={() => selectCategoryFilter(item.slug)}
                  >
                    <span className="icon" aria-hidden="true">{item.icon || <IconBook />}</span>
                    <div className="data">
                      <h3>{item.name}</h3>
                      <p>{count} {count === 1 ? 'course' : 'courses'}</p>
                    </div>
                    <span className="list_item__arrow" aria-hidden="true">
                      <IconArrowRight />
                    </span>
                  </Link>
                </Reveal>
              );
            })}
          </div>
        )}

        <div className="featured__popular">
          <Reveal>
            <div className="ui-section-head featured__popularHead">
              <div>
                <span className="ui-eyebrow">Most enrolled</span>
                <h3>Popular right now</h3>
              </div>
              <Link to="/courses" className="featured__textLink">
                Explore the full catalog <IconArrowRight />
              </Link>
            </div>
          </Reveal>

          {popularLoading ? (
            <div className="featured__courseGrid" aria-hidden="true">
              {[0, 1, 2].map((index) => (
                <div className="featured__courseCard featured__courseCard--skeleton" key={index}>
                  <span className="ui-skeleton featured__skeletonThumb" />
                  <span className="ui-skeleton featured__skeletonTitle" />
                  <span className="ui-skeleton featured__skeletonMeta" />
                </div>
              ))}
            </div>
          ) : popularError ? (
            <EmptyState
              icon={<IconBook />}
              title="Popular courses could not be loaded"
              action={(
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  onClick={() => setPopularReloadKey((key) => key + 1)}
                >
                  Try again
                </button>
              )}
            >
              {popularError}
            </EmptyState>
          ) : popular.length === 0 ? (
            <EmptyState icon={<IconBook />} title="No published courses yet">
              Published courses will appear here automatically.
            </EmptyState>
          ) : (
            <div className="featured__courseGrid">
              {popular.map((course, index) => {
                const rating = Number(course.ratingAverage) || 0;
                return (
                  <Reveal key={course.id} delay={Math.min(index * 0.06, 0.18)}>
                    <Link
                      to={`/courses/${encodeURIComponent(course.id)}`}
                      className="featured__courseCard ui-card ui-card--lift"
                    >
                      <div className="featured__thumb">
                        {course.thumbnail ? (
                          <img src={course.thumbnail} alt="" loading="lazy" />
                        ) : (
                          <span className="featured__thumbFallback" aria-hidden="true">
                            <IconBook />
                          </span>
                        )}
                        <span className="featured__thumbBadge">
                          {course.category ? course.category.name : 'Course'}
                        </span>
                      </div>
                      <div className="featured__courseBody">
                        <div className="featured__courseMeta">
                          {course.courseCode ? <span className="ui-badge ui-badge--neutral">{course.courseCode}</span> : null}
                          {course.level ? <span className="ui-badge">{course.level}</span> : null}
                        </div>
                        <h4>{course.title}</h4>
                        <p>by {course.instructor ? course.instructor.name : 'Instructor'}</p>
                        <div className="featured__courseFoot">
                          <span className="featured__price">
                            {course.priceCents === 0 ? 'Free' : formatMoney(course.priceCents, course.currency)}
                          </span>
                          <span className="featured__rating" aria-label={`Rated ${rating.toFixed(1)} out of 5`}>
                            <IconStar /> {rating > 0 ? rating.toFixed(1) : 'New'}
                          </span>
                        </div>
                      </div>
                    </Link>
                  </Reveal>
                );
              })}
            </div>
          )}
        </div>
      </div>
    </section>
  );
};

export default FeaturedCourses;
