import React, { useCallback, useEffect, useState } from 'react';
import { adminApi } from '../../services/adminApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime } from '../../utils/money';
import {
  EmptyState,
  Feedback,
  LoadingState,
  Pagination,
} from './AdminShared';

const EMPTY_FORM = {
  name: '',
  slug: '',
  icon: '',
};

const AdminCategories = ({ token, readOnly = false }) => {
  const [searchForm, setSearchForm] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [refreshKey, setRefreshKey] = useState(0);

  const [items, setItems] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const [form, setForm] = useState(EMPTY_FORM);
  const [editingId, setEditingId] = useState(null);
  const [saving, setSaving] = useState(false);
  const [busyId, setBusyId] = useState(null);

  const [detail, setDetail] = useState(null);
  const [detailLoadingId, setDetailLoadingId] = useState(null);

  const loadCategories = useCallback(async () => {
    if (!token) {
      setItems([]);
      setPagination(null);
      setError('You need to sign in as an administrator to manage categories.');
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');

    try {
      const data = await adminApi.listCategories(token, {
        search,
        per_page: 20,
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
      setError(getApiErrorMessage(err, 'Unable to load categories.'));
    } finally {
      setLoading(false);
    }
  }, [token, search, page]);

  useEffect(() => {
    loadCategories();
  }, [loadCategories, refreshKey]);

  const applySearch = (event) => {
    event.preventDefault();
    setSuccess('');
    setPage(1);
    setSearch(searchForm.trim());
    setRefreshKey((key) => key + 1);
  };

  const resetSearch = () => {
    setSearchForm('');
    setSearch('');
    setPage(1);
    setSuccess('');
    setRefreshKey((key) => key + 1);
  };

  const resetForm = () => {
    setForm(EMPTY_FORM);
    setEditingId(null);
  };

  const submitCategory = async (event) => {
    event.preventDefault();
    if (!token || saving || readOnly) return;

    setError('');
    setSuccess('');

    const name = form.name.trim();
    if (!name) {
      setError('Category name is required.');
      return;
    }

    const payload = {
      name,
      icon: form.icon.trim() || null,
    };
    if (form.slug.trim()) {
      payload.slug = form.slug.trim();
    }

    setSaving(true);

    try {
      const saved = editingId
        ? await adminApi.updateCategory(token, editingId, payload)
        : await adminApi.createCategory(token, payload);

      setSuccess(
        editingId
          ? `Category "${saved.name}" updated successfully.`
          : `Category "${saved.name}" created successfully.`,
      );
      setDetail((previous) => (previous && previous.id === saved.id ? saved : previous));
      resetForm();
      setRefreshKey((key) => key + 1);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save category.'));
    } finally {
      setSaving(false);
    }
  };

  const viewCategory = async (categoryId) => {
    if (!token || detailLoadingId) return;
    setDetailLoadingId(categoryId);
    setError('');

    try {
      const data = await adminApi.getCategory(token, categoryId);
      setDetail(data);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to load category details.'));
    } finally {
      setDetailLoadingId(null);
    }
  };

  const startEdit = (category) => {
    if (readOnly) return;
    setError('');
    setSuccess('');
    setEditingId(category.id);
    setForm({
      name: category.name || '',
      slug: category.slug || '',
      icon: category.icon || '',
    });
  };

  const deleteCategory = async (category) => {
    if (!token || busyId || readOnly) return;

    const confirmed = window.confirm(
      `Delete category "${category.name}"? This is only possible when no courses use it.`,
    );
    if (!confirmed) return;

    setBusyId(category.id);
    setError('');
    setSuccess('');

    try {
      await adminApi.deleteCategory(token, category.id);
      setSuccess(`Category "${category.name}" deleted successfully.`);
      setDetail((previous) => (previous && previous.id === category.id ? null : previous));
      if (editingId === category.id) {
        resetForm();
      }
      setRefreshKey((key) => key + 1);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to delete category.'));
    } finally {
      setBusyId(null);
    }
  };

  return (
    <section className="adminSection">
      <div className="sectionHeader">
        <div>
          <h3>Categories</h3>
          <p className="sectionHint">
            {readOnly
              ? 'Inspect course categories and demonstration catalog counts. Category edits are disabled for the public demo admin.'
              : 'Create, view, update, and safely delete course categories.'}
          </p>
        </div>
      </div>

      {!readOnly ? (
      <form className="formPanel" onSubmit={submitCategory}>
        <div className="panelHeader">
          <div>
            <h4>{editingId ? 'Edit category' : 'Create category'}</h4>
            <p className="panelHint">
              {editingId
                ? 'Update the category name, slug, or icon.'
                : 'Leave the slug blank to generate a unique slug automatically.'}
            </p>
          </div>
        </div>

        <div className="formGrid">
          <label className="formField">
            <span>Name</span>
            <input
              type="text"
              value={form.name}
              maxLength={255}
              required
              placeholder="e.g. Data Science"
              onChange={(event) => setForm((prev) => ({ ...prev, name: event.target.value }))}
            />
          </label>
          <label className="formField">
            <span>Slug (optional)</span>
            <input
              type="text"
              value={form.slug}
              maxLength={255}
              placeholder="e.g. data-science"
              onChange={(event) => setForm((prev) => ({ ...prev, slug: event.target.value }))}
            />
          </label>
          <label className="formField">
            <span>Icon (optional)</span>
            <input
              type="text"
              value={form.icon}
              maxLength={32}
              placeholder="e.g. chart"
              onChange={(event) => setForm((prev) => ({ ...prev, icon: event.target.value }))}
            />
          </label>
        </div>

        <div className="formActions">
          {editingId ? (
            <button
              type="button"
              className="ghostBtn"
              onClick={resetForm}
              disabled={saving}
            >
              Cancel edit
            </button>
          ) : null}
          <button type="submit" className="primaryBtn" disabled={saving}>
            {saving ? 'Saving...' : editingId ? 'Update category' : 'Create category'}
          </button>
        </div>
      </form>
      ) : null}

      <form className="filterBar" onSubmit={applySearch}>
        <label className="filterField">
          <span>Search categories</span>
          <input
            type="search"
            value={searchForm}
            placeholder="Name or slug"
            onChange={(event) => setSearchForm(event.target.value)}
          />
        </label>
        <div className="filterActions">
          <button type="submit" className="primaryBtn" disabled={loading}>
            Search
          </button>
          <button type="button" className="ghostBtn" onClick={resetSearch} disabled={loading}>
            Reset
          </button>
        </div>
      </form>

      <Feedback error={error} success={success} />

      {detail ? (
        <div className="detailPanel">
          <div className="panelHeader">
            <h4>Category details</h4>
            <button type="button" className="secondaryBtn" onClick={() => setDetail(null)}>
              Close
            </button>
          </div>
          <div className="detailGrid">
            <div className="detailItem">
              <span>Name</span>
              <strong>{detail.name}</strong>
            </div>
            <div className="detailItem">
              <span>Slug</span>
              <strong>{detail.slug}</strong>
            </div>
            <div className="detailItem">
              <span>Icon</span>
              <strong>{detail.icon || 'None'}</strong>
            </div>
            <div className="detailItem">
              <span>Courses using category</span>
              <strong>{detail.coursesCount ?? 0}</strong>
            </div>
            <div className="detailItem">
              <span>Published courses</span>
              <strong>{detail.publishedCoursesCount ?? 0}</strong>
            </div>
            <div className="detailItem">
              <span>Created</span>
              <strong>{formatDateTime(detail.createdAt) || '—'}</strong>
            </div>
            <div className="detailItem">
              <span>Updated</span>
              <strong>{formatDateTime(detail.updatedAt) || '—'}</strong>
            </div>
          </div>
        </div>
      ) : null}

      {loading ? (
        <LoadingState label="Loading categories..." />
      ) : items.length === 0 ? (
        <EmptyState>No categories match the current search.</EmptyState>
      ) : (
        <div className="tableWrap">
          <table className="adminTable">
            <thead>
              <tr>
                <th>Category</th>
                <th>Slug</th>
                <th>Dependency</th>
                <th>Created</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {items.map((category) => {
                const inUse = Number(category.coursesCount || 0) > 0;
                return (
                  <tr key={category.id}>
                    <td>
                      <strong>{category.name}</strong>
                      <p className="cellSub">Icon: {category.icon || 'none'}</p>
                    </td>
                    <td>{category.slug}</td>
                    <td>
                      {category.coursesCount ?? 0} courses · {category.publishedCoursesCount ?? 0}{' '}
                      published
                      {inUse ? <p className="cellSub">Delete disabled while in use.</p> : null}
                    </td>
                    <td>{formatDateTime(category.createdAt) || '—'}</td>
                    <td>
                      <div className="actionRow">
                        <button
                          type="button"
                          className="tableBtn"
                          onClick={() => viewCategory(category.id)}
                          disabled={detailLoadingId === category.id}
                        >
                          {detailLoadingId === category.id ? 'Loading...' : 'View'}
                        </button>
                        {!readOnly ? (
                          <>
                            <button
                              type="button"
                              className="tableBtn"
                              onClick={() => startEdit(category)}
                            >
                              Edit
                            </button>
                            <button
                              type="button"
                              className="tableBtn dangerBtn"
                              onClick={() => deleteCategory(category)}
                              disabled={busyId === category.id || inUse}
                              title={
                                inUse
                                  ? 'This category cannot be deleted while courses are assigned to it.'
                                  : undefined
                              }
                            >
                              {busyId === category.id ? 'Deleting...' : 'Delete'}
                            </button>
                          </>
                        ) : null}
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      <Pagination pagination={pagination} onPageChange={setPage} busy={loading} />
    </section>
  );
};

export default AdminCategories;
