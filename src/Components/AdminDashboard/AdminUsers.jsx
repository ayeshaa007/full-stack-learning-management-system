import React, { useCallback, useContext, useEffect, useState } from 'react';
import { AuthContext } from '../../Context/AuthContext';
import { adminApi } from '../../services/adminApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime } from '../../utils/money';
import {
  EmptyState,
  Feedback,
  LoadingState,
  Pagination,
  StatusBadge,
} from './AdminShared';

const EMPTY_FILTERS = {
  search: '',
  role: '',
  status: '',
  sort: 'latest',
  perPage: '15',
};

const AdminUsers = ({ token, readOnly = false }) => {
  const { user: currentUser } = useContext(AuthContext);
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

  const loadUsers = useCallback(async () => {
    if (!token) {
      setItems([]);
      setPagination(null);
      setError('You need to sign in as an administrator to manage users.');
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');

    try {
      const data = await adminApi.listUsers(token, {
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
      setError(getApiErrorMessage(err, 'Unable to load users.'));
    } finally {
      setLoading(false);
    }
  }, [token, filters, page]);

  useEffect(() => {
    loadUsers();
  }, [loadUsers, refreshKey]);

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

  const viewUser = async (userId) => {
    if (!token || detailLoadingId) return;
    setDetailLoadingId(userId);
    setError('');

    try {
      const data = await adminApi.getUser(token, userId);
      setDetail(data);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to load user details.'));
    } finally {
      setDetailLoadingId(null);
    }
  };

  const changeStatus = async (user, nextStatus) => {
    if (!token || busyId || readOnly) return;

    const isDeactivating = nextStatus === 'inactive';
    const confirmed = window.confirm(
      isDeactivating
        ? `Deactivate ${user.name}? Their active sessions will be revoked and they will not be able to log in.`
        : `Reactivate ${user.name}? They will be able to log in again.`,
    );
    if (!confirmed) return;

    setBusyId(user.id);
    setError('');
    setSuccess('');

    try {
      const updated = await adminApi.updateUserStatus(token, user.id, nextStatus);
      setSuccess(`${updated.name} is now ${updated.status}.`);
      setDetail((previous) => (previous && previous.id === updated.id ? updated : previous));
      setRefreshKey((key) => key + 1);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to update user status.'));
    } finally {
      setBusyId(null);
    }
  };

  const isSelf = (user) =>
    currentUser && String(currentUser.id) === String(user.id);

  return (
    <section className="adminSection">
      <div className="sectionHeader">
        <div>
          <h3>Users</h3>
          <p className="sectionHint">
            {readOnly
              ? 'Inspect the shared demonstration accounts. Status changes are disabled for the public demo admin.'
              : 'Search, filter, inspect, and safely activate or deactivate accounts.'}
          </p>
        </div>
      </div>

      <form className="filterBar" onSubmit={applyFilters}>
        <label className="filterField">
          <span>Search</span>
          <input
            type="search"
            value={form.search}
            placeholder="Name or email"
            onChange={(event) => setForm((prev) => ({ ...prev, search: event.target.value }))}
          />
        </label>
        <label className="filterField">
          <span>Role</span>
          <select
            value={form.role}
            onChange={(event) => setForm((prev) => ({ ...prev, role: event.target.value }))}
          >
            <option value="">All roles</option>
            <option value="student">Student</option>
            <option value="instructor">Instructor</option>
            <option value="admin">Admin</option>
          </select>
        </label>
        <label className="filterField">
          <span>Status</span>
          <select
            value={form.status}
            onChange={(event) => setForm((prev) => ({ ...prev, status: event.target.value }))}
          >
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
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
            <option value="name_asc">Name A–Z</option>
            <option value="name_desc">Name Z–A</option>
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
            <h4>User details</h4>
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
              <span>Email</span>
              <strong>{detail.email}</strong>
            </div>
            <div className="detailItem">
              <span>Role</span>
              <StatusBadge status={detail.role} />
            </div>
            <div className="detailItem">
              <span>Status</span>
              <StatusBadge status={detail.status} />
            </div>
            <div className="detailItem">
              <span>Courses (instructor)</span>
              <strong>{detail.coursesCount ?? 0}</strong>
            </div>
            <div className="detailItem">
              <span>Enrollments (student)</span>
              <strong>{detail.enrollmentsCount ?? 0}</strong>
            </div>
            <div className="detailItem">
              <span>Orders</span>
              <strong>{detail.ordersCount ?? 0}</strong>
            </div>
            <div className="detailItem">
              <span>Certificates</span>
              <strong>{detail.certificatesCount ?? 0}</strong>
            </div>
            <div className="detailItem">
              <span>Joined</span>
              <strong>{formatDateTime(detail.createdAt) || '—'}</strong>
            </div>
            <div className="detailItem">
              <span>Last updated</span>
              <strong>{formatDateTime(detail.updatedAt) || '—'}</strong>
            </div>
            {detail.deactivatedAt ? (
              <div className="detailItem">
                <span>Deactivated at</span>
                <strong>{formatDateTime(detail.deactivatedAt)}</strong>
              </div>
            ) : null}
          </div>
        </div>
      ) : null}

      {loading ? (
        <LoadingState label="Loading users..." />
      ) : items.length === 0 ? (
        <EmptyState>No users match the current filters.</EmptyState>
      ) : (
        <div className="tableWrap">
          <table className="adminTable">
            <thead>
              <tr>
                <th>User</th>
                <th>Role</th>
                <th>Status</th>
                <th>Activity</th>
                <th>Joined</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {items.map((user) => {
                const self = isSelf(user);
                return (
                  <tr key={user.id}>
                    <td>
                      <strong>{user.name}</strong>
                      <p className="cellSub">{user.email}</p>
                      {self ? <p className="cellSub">Your account</p> : null}
                    </td>
                    <td>
                      <StatusBadge status={user.role} />
                    </td>
                    <td>
                      <StatusBadge status={user.status} />
                    </td>
                    <td>
                      <p className="cellSub">
                        {user.coursesCount ?? 0} courses · {user.enrollmentsCount ?? 0} enrollments
                      </p>
                      <p className="cellSub">
                        {user.ordersCount ?? 0} orders · {user.certificatesCount ?? 0} certificates
                      </p>
                    </td>
                    <td>{formatDateTime(user.createdAt) || '—'}</td>
                    <td>
                      <div className="actionRow">
                        <button
                          type="button"
                          className="tableBtn"
                          onClick={() => viewUser(user.id)}
                          disabled={detailLoadingId === user.id}
                        >
                          {detailLoadingId === user.id ? 'Loading...' : 'View'}
                        </button>
                        {!readOnly ? (
                          <button
                            type="button"
                            className={user.isActive ? 'tableBtn dangerBtn' : 'tableBtn successBtn'}
                            onClick={() => changeStatus(user, user.isActive ? 'inactive' : 'active')}
                            disabled={busyId === user.id || self}
                            title={self ? 'You cannot deactivate your own account.' : undefined}
                          >
                            {busyId === user.id
                              ? 'Saving...'
                              : user.isActive
                                ? 'Deactivate'
                                : 'Activate'}
                          </button>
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

export default AdminUsers;
