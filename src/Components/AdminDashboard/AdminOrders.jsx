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
  paymentStatus: '',
  sort: 'latest',
  perPage: '15',
};

const AdminOrders = ({ token }) => {
  const [form, setForm] = useState(EMPTY_FILTERS);
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [refreshKey, setRefreshKey] = useState(0);

  const [items, setItems] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [detail, setDetail] = useState(null);
  const [detailLoadingId, setDetailLoadingId] = useState(null);

  const loadOrders = useCallback(async () => {
    if (!token) {
      setItems([]);
      setPagination(null);
      setError('You need to sign in as an administrator to view orders.');
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');

    try {
      const data = await adminApi.listOrders(token, {
        search: filters.search,
        status: filters.status,
        payment_status: filters.paymentStatus,
        sort: filters.sort,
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
      setError(getApiErrorMessage(err, 'Unable to load orders.'));
    } finally {
      setLoading(false);
    }
  }, [token, filters, page]);

  useEffect(() => {
    loadOrders();
  }, [loadOrders, refreshKey]);

  const applyFilters = (event) => {
    event.preventDefault();
    setPage(1);
    setFilters({ ...form });
    setRefreshKey((key) => key + 1);
  };

  const resetFilters = () => {
    setForm(EMPTY_FILTERS);
    setFilters(EMPTY_FILTERS);
    setPage(1);
    setRefreshKey((key) => key + 1);
  };

  const viewOrder = async (orderId) => {
    if (!token || detailLoadingId) return;
    setDetailLoadingId(orderId);
    setError('');

    try {
      const data = await adminApi.getOrder(token, orderId);
      setDetail(data);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to load order details.'));
    } finally {
      setDetailLoadingId(null);
    }
  };

  return (
    <section className="adminSection">
      <div className="sectionHeader">
        <div>
          <h3>Orders</h3>
          <p className="sectionHint">
            Read-only order and payment records for customer support and reconciliation.
          </p>
        </div>
      </div>

      <div className="readOnlyNotice">
        Financial records are read-only. Administrators cannot create orders, change payment
        statuses, cancel orders, or fabricate successful payments from this area.
      </div>

      <form className="filterBar" onSubmit={applyFilters}>
        <label className="filterField">
          <span>Search</span>
          <input
            type="search"
            value={form.search}
            placeholder="Reference, customer, or provider payment ID"
            onChange={(event) => setForm((prev) => ({ ...prev, search: event.target.value }))}
          />
        </label>
        <label className="filterField">
          <span>Order status</span>
          <select
            value={form.status}
            onChange={(event) => setForm((prev) => ({ ...prev, status: event.target.value }))}
          >
            <option value="">All statuses</option>
            <option value="pending">Pending</option>
            <option value="paid">Paid</option>
            <option value="failed">Failed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </label>
        <label className="filterField">
          <span>Payment status</span>
          <select
            value={form.paymentStatus}
            onChange={(event) =>
              setForm((prev) => ({ ...prev, paymentStatus: event.target.value }))
            }
          >
            <option value="">All payment statuses</option>
            <option value="pending">Pending</option>
            <option value="succeeded">Succeeded</option>
            <option value="failed">Failed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </label>
        <label className="filterField narrowField">
          <span>Sort</span>
          <select
            value={form.sort}
            onChange={(event) => setForm((prev) => ({ ...prev, sort: event.target.value }))}
          >
            <option value="latest">Newest first</option>
            <option value="oldest">Oldest first</option>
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

      <Feedback error={error} />

      {detail ? (
        <div className="detailPanel">
          <div className="panelHeader">
            <div>
              <h4>Order {detail.reference}</h4>
              <p className="panelHint">Read-only transaction details.</p>
            </div>
            <button type="button" className="secondaryBtn" onClick={() => setDetail(null)}>
              Close
            </button>
          </div>

          <div className="detailGrid">
            <div className="detailItem">
              <span>Order status</span>
              <StatusBadge status={detail.status} />
            </div>
            <div className="detailItem">
              <span>Total</span>
              <strong>{formatMoney(detail.totalCents, detail.currency)}</strong>
            </div>
            <div className="detailItem">
              <span>Subtotal</span>
              <strong>{formatMoney(detail.subtotalCents, detail.currency)}</strong>
            </div>
            <div className="detailItem">
              <span>Discount</span>
              <strong>{formatMoney(detail.discountCents, detail.currency)}</strong>
            </div>
            <div className="detailItem">
              <span>Currency</span>
              <strong>{detail.currency}</strong>
            </div>
            <div className="detailItem">
              <span>Coupon code</span>
              <strong>{detail.couponCode || detail.coupon?.code || 'None'}</strong>
            </div>
            <div className="detailItem">
              <span>Customer</span>
              <strong>{detail.customerName || '—'}</strong>
              <p className="cellSub">{detail.customerEmail || '—'}</p>
            </div>
            <div className="detailItem">
              <span>Student account</span>
              <strong>{detail.student?.name || '—'}</strong>
              <p className="cellSub">{detail.student?.email || '—'}</p>
            </div>
            <div className="detailItem">
              <span>Created</span>
              <strong>{formatDateTime(detail.createdAt) || '—'}</strong>
            </div>
            <div className="detailItem">
              <span>Paid at</span>
              <strong>{formatDateTime(detail.paidAt) || '—'}</strong>
            </div>
            <div className="detailItem">
              <span>Fulfilled at</span>
              <strong>{formatDateTime(detail.fulfilledAt) || '—'}</strong>
            </div>
            <div className="detailItem">
              <span>Failed at</span>
              <strong>{formatDateTime(detail.failedAt) || '—'}</strong>
            </div>
            <div className="detailItem">
              <span>Cancelled at</span>
              <strong>{formatDateTime(detail.cancelledAt) || '—'}</strong>
            </div>
            <div className="detailItem">
              <span>Updated</span>
              <strong>{formatDateTime(detail.updatedAt) || '—'}</strong>
            </div>
          </div>

          <div>
            <h4 className="subheading">Order items</h4>
            {Array.isArray(detail.items) && detail.items.length > 0 ? (
              <div className="tableWrap innerTableWrap">
                <table className="adminTable">
                  <thead>
                    <tr>
                      <th>Course</th>
                      <th>Instructor</th>
                      <th>Level</th>
                      <th>Unit price</th>
                      <th>Qty</th>
                      <th>Line total</th>
                    </tr>
                  </thead>
                  <tbody>
                    {detail.items.map((item) => (
                      <tr key={item.id}>
                        <td>
                          <strong>{item.courseTitle}</strong>
                          <p className="cellSub">Starts {item.courseStartDate || '—'}</p>
                        </td>
                        <td>{item.instructorName || '—'}</td>
                        <td>{item.courseLevel || '—'}</td>
                        <td>{formatMoney(item.unitPriceCents, item.currency || detail.currency)}</td>
                        <td>{item.quantity}</td>
                        <td>{formatMoney(item.lineTotalCents, item.currency || detail.currency)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            ) : (
              <p className="panelHint">No order items recorded.</p>
            )}
          </div>

          <div>
            <h4 className="subheading">Payments</h4>
            {Array.isArray(detail.payments) && detail.payments.length > 0 ? (
              <div className="paymentList">
                {detail.payments.map((payment) => (
                  <div className="paymentCard" key={payment.id}>
                    <div className="moduleHeader">
                      <div>
                        <strong>{formatStatus(payment.provider)} payment</strong>
                        <p className="cellSub">{payment.providerPaymentId || 'No provider ID yet'}</p>
                      </div>
                      <StatusBadge status={payment.status} />
                    </div>
                    <div className="detailGrid">
                      <div className="detailItem">
                        <span>Amount</span>
                        <strong>{formatMoney(payment.amountCents, payment.currency)}</strong>
                      </div>
                      <div className="detailItem">
                        <span>Created</span>
                        <strong>{formatDateTime(payment.createdAt) || '—'}</strong>
                      </div>
                      <div className="detailItem">
                        <span>Paid at</span>
                        <strong>{formatDateTime(payment.paidAt) || '—'}</strong>
                      </div>
                      <div className="detailItem">
                        <span>Failed at</span>
                        <strong>{formatDateTime(payment.failedAt) || '—'}</strong>
                      </div>
                      <div className="detailItem">
                        <span>Cancelled at</span>
                        <strong>{formatDateTime(payment.cancelledAt) || '—'}</strong>
                      </div>
                      {payment.failureMessage ? (
                        <div className="detailItem">
                          <span>Failure message</span>
                          <strong>{payment.failureMessage}</strong>
                        </div>
                      ) : null}
                    </div>
                  </div>
                ))}
              </div>
            ) : (
              <p className="panelHint">No payment attempts recorded for this order.</p>
            )}
          </div>

          <div>
            <h4 className="subheading">Payment events</h4>
            {Array.isArray(detail.paymentEvents) && detail.paymentEvents.length > 0 ? (
              <div className="paymentList">
                {detail.paymentEvents.map((event) => (
                  <div className="paymentCard" key={event.id}>
                    <div className="moduleHeader">
                      <div>
                        <strong>{formatStatus(event.eventType)}</strong>
                        <p className="cellSub">Provider: {event.provider}</p>
                      </div>
                      <span className="badge badge-active">
                        {event.signatureVerified ? 'Signature verified' : 'Unsigned'}
                      </span>
                    </div>
                    <div className="detailGrid">
                      <div className="detailItem">
                        <span>Processed at</span>
                        <strong>{formatDateTime(event.processedAt) || 'Not processed'}</strong>
                      </div>
                      <div className="detailItem">
                        <span>Created</span>
                        <strong>{formatDateTime(event.createdAt) || '—'}</strong>
                      </div>
                      {event.processingError ? (
                        <div className="detailItem">
                          <span>Processing error</span>
                          <strong>{event.processingError}</strong>
                        </div>
                      ) : null}
                    </div>
                  </div>
                ))}
              </div>
            ) : (
              <p className="panelHint">No payment events recorded for this order.</p>
            )}
          </div>
        </div>
      ) : null}

      {loading ? (
        <LoadingState label="Loading orders..." />
      ) : items.length === 0 ? (
        <EmptyState>No orders match the current filters.</EmptyState>
      ) : (
        <div className="tableWrap">
          <table className="adminTable">
            <thead>
              <tr>
                <th>Order</th>
                <th>Customer</th>
                <th>Order status</th>
                <th>Total</th>
                <th>Payments</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {items.map((order) => {
                const payments = Array.isArray(order.payments) ? order.payments : [];
                return (
                  <tr key={order.id}>
                    <td>
                      <strong>{order.reference}</strong>
                      <p className="cellSub">{formatDateTime(order.createdAt) || '—'}</p>
                    </td>
                    <td>
                      {order.customerName || '—'}
                      <p className="cellSub">{order.customerEmail || '—'}</p>
                    </td>
                    <td>
                      <StatusBadge status={order.status} />
                    </td>
                    <td>{formatMoney(order.totalCents, order.currency)}</td>
                    <td>
                      {payments.length > 0 ? (
                        <div className="badgeRow">
                          {payments.map((payment) => (
                            <StatusBadge key={payment.id} status={payment.status} />
                          ))}
                        </div>
                      ) : (
                        <span className="cellSub">No payment attempts</span>
                      )}
                    </td>
                    <td>
                      <button
                        type="button"
                        className="tableBtn"
                        onClick={() => viewOrder(order.id)}
                        disabled={detailLoadingId === order.id}
                      >
                        {detailLoadingId === order.id ? 'Loading...' : 'View details'}
                      </button>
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

export default AdminOrders;
