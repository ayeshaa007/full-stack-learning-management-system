import React, { useCallback, useEffect, useState } from 'react';
import { adminApi } from '../../services/adminApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime, formatMoney } from '../../utils/money';
import { formatStatus } from '../../utils/status';
import {
  EmptyState,
  Feedback,
  LoadingState,
  Pagination,
  StatusBadge,
} from './AdminShared';

const EMPTY_FILTERS = {
  search: '',
  status: '',
  sort: 'latest',
  perPage: '15',
};

const EMPTY_MODERATION_FORM = {
  title: '',
  description: '',
  category_id: '',
  level: '',
  start_date: '',
  price: '0.00',
  thumbnail: '',
};

const AdminCourses = ({ token, readOnly = false }) => {
  const [form, setForm] = useState(EMPTY_FILTERS);
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [refreshKey, setRefreshKey] = useState(0);

  const [items, setItems] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [busyId, setBusyId] = useState(null);

  const [detail, setDetail] = useState(null);
  const [detailLoadingId, setDetailLoadingId] = useState(null);

  const [editingCourse, setEditingCourse] = useState(null);
  const [moderationForm, setModerationForm] = useState(EMPTY_MODERATION_FORM);
  const [moderationBusy, setModerationBusy] = useState(false);

  const [categories, setCategories] = useState([]);
  const [categoriesLoading, setCategoriesLoading] = useState(false);
  const [categoriesError, setCategoriesError] = useState('');

  const loadCourses = useCallback(async () => {
    if (!token) {
      setItems([]);
      setPagination(null);
      setError('You need to sign in as an administrator to manage courses.');
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');

    try {
      const data = await adminApi.listCourses(token, {
        ...filters,
        per_page: filters.perPage,
        page,
      });
      const nextItems = Array.isArray(data.items) ? data.items : [];
      const nextPagination = data.pagination || null;

      if (
        nextItems.length === 0 &&
        nextPagination &&
        Number(nextPagination.currentPage) > 1 &&
        Number(nextPagination.lastPage) < Number(nextPagination.currentPage)
      ) {
        setPage(Math.max(1, Number(nextPagination.lastPage)));
        return;
      }

      setItems(nextItems);
      setPagination(nextPagination);
    } catch (err) {
      setItems([]);
      setPagination(null);
      setError(getApiErrorMessage(err, 'Unable to load courses.'));
    } finally {
      setLoading(false);
    }
  }, [token, filters, page]);

  useEffect(() => {
    loadCourses();
  }, [loadCourses, refreshKey]);

  const loadCategories = useCallback(async () => {
    if (!token) return;

    setCategoriesLoading(true);
    setCategoriesError('');

    try {
      const data = await adminApi.listCategories(token, { per_page: 100 });
      setCategories(Array.isArray(data.items) ? data.items : []);
    } catch (err) {
      setCategoriesError(getApiErrorMessage(err, 'Unable to load categories.'));
    } finally {
      setCategoriesLoading(false);
    }
  }, [token]);

  const applyFilters = (event) => {
    event.preventDefault();
    setSuccess('');
    setPage(1);
    setFilters({ ...form });
    setRefreshKey((key) => key + 1);
  };

  const resetFilters = () => {
    setForm(EMPTY_FILTERS);
    setFilters(EMPTY_FILTERS);
    setPage(1);
    setSuccess('');
    setRefreshKey((key) => key + 1);
  };

  const viewCourse = async (courseId) => {
    if (!token || detailLoadingId) return;
    setDetailLoadingId(courseId);
    setError('');

    try {
      const data = await adminApi.getCourse(token, courseId);
      setDetail(data);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to load course details.'));
    } finally {
      setDetailLoadingId(null);
    }
  };

  const openModeration = (course) => {
    if (readOnly) return;
    setError('');
    setSuccess('');
    setEditingCourse(course);
    setModerationForm({
      title: course.title || '',
      description: course.description || '',
      category_id: course.category?.id ? String(course.category.id) : '',
      level: course.level || '',
      start_date: course.startDate || '',
      price: (Number(course.priceCents || 0) / 100).toFixed(2),
      thumbnail: /^https?:\/\//i.test(course.thumbnail || '') ? course.thumbnail : '',
    });
    loadCategories();
  };

  const submitModeration = async (event) => {
    event.preventDefault();
    if (!token || !editingCourse || moderationBusy || readOnly) return;

    setError('');
    setSuccess('');

    const title = moderationForm.title.trim();
    if (!title) {
      setError('Course title is required.');
      return;
    }

    if (!moderationForm.category_id) {
      setError('Select a category for this course.');
      return;
    }

    const price = Number(moderationForm.price);
    if (!Number.isFinite(price) || price < 0) {
      setError('Enter a valid non-negative course price.');
      return;
    }

    const payload = {
      title,
      description: moderationForm.description.trim() || null,
      category_id: Number(moderationForm.category_id),
      level: moderationForm.level || null,
      start_date: moderationForm.start_date || null,
      price_cents: Math.round(price * 100),
    };

    if (moderationForm.thumbnail.trim()) {
      payload.thumbnail = moderationForm.thumbnail.trim();
    }

    setModerationBusy(true);

    try {
      const updated = await adminApi.moderateCourse(token, editingCourse.id, payload);
      setSuccess(`Course "${updated.title}" updated successfully.`);
      setEditingCourse(null);
      setDetail((previous) => (previous && previous.id === updated.id ? updated : previous));
      setRefreshKey((key) => key + 1);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to update this course.'));
    } finally {
      setModerationBusy(false);
    }
  };

  const changeStatus = async (course) => {
    if (!token || busyId || readOnly) return;

    const nextStatus = course.status === 'published' ? 'draft' : 'published';
    const confirmed = window.confirm(
      nextStatus === 'published'
        ? `Publish "${course.title}"? The course must have a category, description, thumbnail, level, start date, and complete lessons.`
        : `Unpublish "${course.title}"? Students will no longer see it in the public catalog.`,
    );
    if (!confirmed) return;

    setBusyId(course.id);
    setError('');
    setSuccess('');

    try {
      const updated = await adminApi.updateCourseStatus(token, course.id, nextStatus);
      setSuccess(`Course "${updated.title}" is now ${updated.status}.`);
      setDetail((previous) => (previous && previous.id === updated.id ? updated : previous));
      setEditingCourse((previous) => (previous && previous.id === updated.id ? null : previous));
      setRefreshKey((key) => key + 1);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to update course status.'));
    } finally {
      setBusyId(null);
    }
  };

  return (
    <section className="adminSection">
      <div className="sectionHeader">
        <div>
          <h3>Courses</h3>
          <p className="sectionHint">
            {readOnly
              ? 'Inspect demonstration courses, curriculum and engagement. Moderation controls are disabled for the public demo admin.'
              : 'Inspect all courses, moderate content, and publish or unpublish courses.'}
          </p>
        </div>
      </div>

      <form className="filterBar" onSubmit={applyFilters}>
        <label className="filterField">
          <span>Search</span>
          <input
            type="search"
            value={form.search}
            placeholder="Course title or instructor"
            onChange={(event) => setForm((prev) => ({ ...prev, search: event.target.value }))}
          />
        </label>
        <label className="filterField">
          <span>Status</span>
          <select
            value={form.status}
            onChange={(event) => setForm((prev) => ({ ...prev, status: event.target.value }))}
          >
            <option value="">All statuses</option>
            <option value="published">Published</option>
            <option value="draft">Draft</option>
          </select>
        </label>
        <label className="filterField">
          <span>Sort</span>
          <select
            value={form.sort}
            onChange={(event) => setForm((prev) => ({ ...prev, sort: event.target.value }))}
          >
            <option value="latest">Newest first</option>
            <option value="oldest">Oldest first</option>
            <option value="title_asc">Title A–Z</option>
            <option value="title_desc">Title Z–A</option>
            <option value="price_asc">Price low–high</option>
            <option value="price_desc">Price high–low</option>
          </select>
        </label>
        <label className="filterField narrowField">
          <span>Per page</span>
          <select
            value={form.perPage}
            onChange={(event) => setForm((prev) => ({ ...prev, perPage: event.target.value }))}
          >
            <option value="10">10</option>
            <option value="15">15</option>
            <option value="25">25</option>
            <option value="50">50</option>
          </select>
        </label>
        <div className="filterActions">
          <button type="submit" className="primaryBtn" disabled={loading}>
            Apply
          </button>
          <button type="button" className="ghostBtn" onClick={resetFilters} disabled={loading}>
            Reset
          </button>
        </div>
      </form>

      <Feedback error={error} success={success} />

      {detail ? (
        <div className="detailPanel">
          <div className="panelHeader">
            <div>
              <h4>Course details</h4>
              <p className="panelHint">Inspect course metadata, curriculum, and engagement.</p>
            </div>
            <button type="button" className="secondaryBtn" onClick={() => setDetail(null)}>
              Close
            </button>
          </div>

          <div className="detailGrid">
            <div className="detailItem">
              <span>Title</span>
              <strong>{detail.title}</strong>
            </div>
            <div className="detailItem">
              <span>Status</span>
              <StatusBadge status={detail.status} />
            </div>
            <div className="detailItem">
              <span>Instructor</span>
              <strong>{detail.instructor?.name || 'Unknown'}</strong>
            </div>
            <div className="detailItem">
              <span>Category</span>
              <strong>{detail.category?.name || 'Uncategorized'}</strong>
            </div>
            <div className="detailItem">
              <span>Level</span>
              <strong>{detail.level || 'Not set'}</strong>
            </div>
            <div className="detailItem">
              <span>Start date</span>
              <strong>{detail.startDate || 'Not set'}</strong>
            </div>
            <div className="detailItem">
              <span>Price</span>
              <strong>{formatMoney(detail.priceCents, detail.currency || 'USD')}</strong>
            </div>
            <div className="detailItem">
              <span>Published at</span>
              <strong>{formatDateTime(detail.publishedAt) || 'Not published'}</strong>
            </div>
            <div className="detailItem">
              <span>Curriculum</span>
              <strong>
                {detail.modulesCount ?? 0} modules · {detail.lessonsCount ?? 0} lessons
              </strong>
            </div>
            <div className="detailItem">
              <span>Engagement</span>
              <strong>
                {detail.enrollmentsCount ?? 0} enrollments · {detail.ordersCount ?? 0} orders
              </strong>
            </div>
          </div>

          <div>
            <h4 className="subheading">Description</h4>
            <p className="detailText">{detail.description || 'No description provided.'}</p>
          </div>

          <div>
            <h4 className="subheading">Curriculum</h4>
            {Array.isArray(detail.modules) && detail.modules.length > 0 ? (
              <div className="moduleList">
                {detail.modules.map((module) => (
                  <div className="moduleCard" key={module.id}>
                    <div className="moduleHeader">
                      <strong>{module.title}</strong>
                      <span className="cellSub">{module.duration || `${module.lessonsCount ?? 0} lessons`}</span>
                    </div>
                    {module.description ? <p className="cellSub">{module.description}</p> : null}
                    {Array.isArray(module.lessons) && module.lessons.length > 0 ? (
                      <ul className="lessonList">
                        {module.lessons.map((lesson) => (
                          <li key={lesson.id}>
                            <span>{lesson.title}</span>
                            <span className="cellSub">
                              {formatStatus(lesson.contentType)}
                              {lesson.duration ? ` · ${lesson.duration}` : ''}
                            </span>
                          </li>
                        ))}
                      </ul>
                    ) : (
                      <p className="cellSub">No lessons in this module.</p>
                    )}
                  </div>
                ))}
              </div>
            ) : (
              <p className="panelHint">This course has no modules yet.</p>
            )}
          </div>
        </div>
      ) : null}

      {editingCourse && !readOnly ? (
        <form className="formPanel" onSubmit={submitModeration}>
          <div className="panelHeader">
            <div>
              <h4>Moderate course</h4>
              <p className="panelHint">
                Edit inappropriate or inaccurate content. Publishing rules are still enforced by the server.
              </p>
            </div>
            <button
              type="button"
              className="secondaryBtn"
              onClick={() => setEditingCourse(null)}
              disabled={moderationBusy}
            >
              Cancel
            </button>
          </div>

          <div className="formGrid">
            <label className="formField">
              <span>Title</span>
              <input
                type="text"
                value={moderationForm.title}
                maxLength={255}
                required
                onChange={(event) =>
                  setModerationForm((prev) => ({ ...prev, title: event.target.value }))
                }
              />
            </label>
            <label className="formField">
              <span>Category</span>
              <select
                value={moderationForm.category_id}
                required
                disabled={categoriesLoading}
                onChange={(event) =>
                  setModerationForm((prev) => ({ ...prev, category_id: event.target.value }))
                }
              >
                <option value="">
                  {categoriesLoading ? 'Loading categories...' : 'Select a category'}
                </option>
                {categories.map((category) => (
                  <option key={category.id} value={String(category.id)}>
                    {category.name}
                  </option>
                ))}
              </select>
              {categoriesError ? <span className="inlineError">{categoriesError}</span> : null}
            </label>
            <label className="formField fullField">
              <span>Description</span>
              <textarea
                rows="4"
                value={moderationForm.description}
                onChange={(event) =>
                  setModerationForm((prev) => ({ ...prev, description: event.target.value }))
                }
              />
            </label>
            <label className="formField">
              <span>Level</span>
              <select
                value={moderationForm.level}
                onChange={(event) =>
                  setModerationForm((prev) => ({ ...prev, level: event.target.value }))
                }
              >
                <option value="">Not set</option>
                <option value="Beginner">Beginner</option>
                <option value="Intermediate">Intermediate</option>
                <option value="Advanced">Advanced</option>
              </select>
            </label>
            <label className="formField">
              <span>Start date</span>
              <input
                type="date"
                value={moderationForm.start_date}
                onChange={(event) =>
                  setModerationForm((prev) => ({ ...prev, start_date: event.target.value }))
                }
              />
            </label>
            <label className="formField">
              <span>Price ({editingCourse.currency || 'USD'})</span>
              <input
                type="number"
                min="0"
                step="0.01"
                value={moderationForm.price}
                onChange={(event) =>
                  setModerationForm((prev) => ({ ...prev, price: event.target.value }))
                }
              />
            </label>
            <label className="formField">
              <span>Thumbnail URL (blank keeps current)</span>
              <input
                type="url"
                value={moderationForm.thumbnail}
                placeholder="https://example.com/image.jpg"
                onChange={(event) =>
                  setModerationForm((prev) => ({ ...prev, thumbnail: event.target.value }))
                }
              />
            </label>
          </div>

          <div className="formActions">
            <button type="submit" className="primaryBtn" disabled={moderationBusy || categoriesLoading}>
              {moderationBusy ? 'Saving...' : 'Save moderation changes'}
            </button>
          </div>
        </form>
      ) : null}

      {loading ? (
        <LoadingState label="Loading courses..." />
      ) : items.length === 0 ? (
        <EmptyState>No courses match the current filters.</EmptyState>
      ) : (
        <div className="tableWrap">
          <table className="adminTable">
            <thead>
              <tr>
                <th>Course</th>
                <th>Status</th>
                <th>Price</th>
                <th>Curriculum</th>
                <th>Engagement</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {items.map((course) => (
                <tr key={course.id}>
                  <td>
                    <strong>{course.title}</strong>
                    <p className="cellSub">
                      {course.category?.name || 'Uncategorized'} · by{' '}
                      {course.instructor?.name || 'Unknown'}
                    </p>
                  </td>
                  <td>
                    <StatusBadge status={course.status} />
                    <p className="cellSub">{formatDateTime(course.publishedAt) || 'Not published'}</p>
                  </td>
                  <td>{formatMoney(course.priceCents, course.currency || 'USD')}</td>
                  <td>
                    {course.modulesCount ?? 0} modules · {course.lessonsCount ?? 0} lessons
                  </td>
                  <td>
                    {course.enrollmentsCount ?? 0} enrollments · {course.ordersCount ?? 0} orders
                  </td>
                  <td>
                    <div className="actionRow">
                      <button
                        type="button"
                        className="tableBtn"
                        onClick={() => viewCourse(course.id)}
                        disabled={detailLoadingId === course.id}
                      >
                        {detailLoadingId === course.id ? 'Loading...' : 'View'}
                      </button>
                      {!readOnly ? (
                        <>
                          <button
                            type="button"
                            className="tableBtn"
                            onClick={() => openModeration(course)}
                          >
                            Moderate
                          </button>
                          <button
                            type="button"
                            className={
                              course.status === 'published'
                                ? 'tableBtn dangerBtn'
                                : 'tableBtn successBtn'
                            }
                            onClick={() => changeStatus(course)}
                            disabled={busyId === course.id}
                          >
                            {busyId === course.id
                              ? 'Saving...'
                              : course.status === 'published'
                                ? 'Unpublish'
                                : 'Publish'}
                          </button>
                        </>
                      ) : null}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <Pagination pagination={pagination} onPageChange={setPage} busy={loading} />
    </section>
  );
};

export default AdminCourses;
