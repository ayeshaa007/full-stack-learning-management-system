import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { communityApi } from '../../services/communityApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime } from '../../utils/money';

const starsFor = (rating) => {
  const rounded = Math.round(Math.max(0, Math.min(5, Number(rating) || 0)));
  return '★'.repeat(rounded) + '☆'.repeat(5 - rounded);
};

const CourseReviews = ({
  courseId,
  token,
  user,
  enrollment,
  enrollmentLoading,
  enrollmentChecked,
  onSummaryChange,
}) => {
  const [reviews, setReviews] = useState([]);
  const [summary, setSummary] = useState({ averageRating: 0, reviewsCount: 0 });
  const [pagination, setPagination] = useState(null);
  const [page, setPage] = useState(1);
  const [refreshKey, setRefreshKey] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const [form, setForm] = useState({ rating: '5', content: '' });
  const [formError, setFormError] = useState('');
  const [creating, setCreating] = useState(false);

  const [editingId, setEditingId] = useState(null);
  const [editForm, setEditForm] = useState({ rating: '5', content: '' });
  const [editError, setEditError] = useState('');
  const [editBusy, setEditBusy] = useState(false);
  const [deletingId, setDeletingId] = useState(null);

  useEffect(() => {
    let cancelled = false;

    setLoading(true);
    setError('');

    communityApi
      .listCourseReviews(courseId, { page, per_page: 6 }, token)
      .then((data) => {
        if (cancelled) return;
        const items = data && Array.isArray(data.items) ? data.items : [];
        const nextSummary = data && data.summary
          ? data.summary
          : { averageRating: 0, reviewsCount: 0 };

        setReviews(items);
        setSummary(nextSummary);
        setPagination(data && data.pagination ? data.pagination : null);
        if (typeof onSummaryChange === 'function') {
          onSummaryChange(nextSummary);
        }
      })
      .catch((err) => {
        if (cancelled) return;
        setReviews([]);
        setError(getApiErrorMessage(err, 'Unable to load course reviews.'));
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [courseId, page, refreshKey, token, onSummaryChange]);

  const isStudent = user?.role === 'student';
  const ownReview = reviews.find((review) => review.canEdit || review.canDelete);

  const handleCreate = async (event) => {
    event.preventDefault();
    if (!token || creating) return;

    setCreating(true);
    setFormError('');
    setSuccess('');

    try {
      await communityApi.createCourseReview(token, courseId, {
        rating: Number(form.rating),
        content: form.content,
      });
      setForm({ rating: '5', content: '' });
      setSuccess('Review submitted successfully.');
      setEditingId(null);
      if (page !== 1) setPage(1);
      else setRefreshKey((key) => key + 1);
    } catch (err) {
      setFormError(getApiErrorMessage(err, 'Unable to submit your review.'));
    } finally {
      setCreating(false);
    }
  };

  const startEdit = (review) => {
    setEditingId(review.id);
    setEditForm({ rating: String(review.rating), content: review.content || '' });
    setEditError('');
    setSuccess('');
  };

  const cancelEdit = () => {
    setEditingId(null);
    setEditError('');
  };

  const handleEditSubmit = async (event, reviewId) => {
    event.preventDefault();
    if (!token || editBusy) return;

    setEditBusy(true);
    setEditError('');
    setSuccess('');

    try {
      await communityApi.updateCourseReview(token, reviewId, {
        rating: Number(editForm.rating),
        content: editForm.content,
      });
      setEditingId(null);
      setSuccess('Review updated successfully.');
      setRefreshKey((key) => key + 1);
    } catch (err) {
      setEditError(getApiErrorMessage(err, 'Unable to update your review.'));
    } finally {
      setEditBusy(false);
    }
  };

  const handleDelete = async (review) => {
    if (!token || deletingId) return;
    if (!window.confirm('Delete your review?')) return;

    setDeletingId(review.id);
    setSuccess('');
    setError('');

    try {
      await communityApi.deleteCourseReview(token, review.id);
      setSuccess('Review deleted successfully.');
      if (editingId === review.id) setEditingId(null);
      if (reviews.length === 1 && page > 1) setPage((current) => Math.max(1, current - 1));
      else setRefreshKey((key) => key + 1);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to delete your review.'));
    } finally {
      setDeletingId(null);
    }
  };

  const renderReviewForm = (prefix, values, onChange, submitLabel, busy, formErrorText, onSubmit, onCancel) => (
    <form className="reviewForm" onSubmit={onSubmit}>
      <h4>{prefix === 'edit' ? 'Edit your review' : 'Write a review'}</h4>
      <div className="formField">
        <label htmlFor={`${prefix}-rating`}>Rating</label>
        <select
          id={`${prefix}-rating`}
          value={values.rating}
          onChange={(event) => onChange({ ...values, rating: event.target.value })}
          required
        >
          {[5, 4, 3, 2, 1].map((value) => (
            <option key={value} value={value}>
              {value} {value === 1 ? 'star' : 'stars'}
            </option>
          ))}
        </select>
      </div>
      <div className="formField">
        <label htmlFor={`${prefix}-content`}>Review</label>
        <textarea
          id={`${prefix}-content`}
          rows={4}
          maxLength={5000}
          required
          placeholder="Share what you learned from this course..."
          value={values.content}
          onChange={(event) => onChange({ ...values, content: event.target.value })}
        />
      </div>
      {formErrorText ? <p className="formError" role="alert">{formErrorText}</p> : null}
      <div className="formActions">
        <button type="submit" className="primaryBtn" disabled={busy}>
          {busy ? 'Saving...' : submitLabel}
        </button>
        {onCancel ? (
          <button type="button" className="secondaryBtn" onClick={onCancel} disabled={busy}>
            Cancel
          </button>
        ) : null}
      </div>
    </form>
  );

  return (
    <div className="reviewsPanel">
      {success ? <p className="successBanner" role="status">{success}</p> : null}

      <div className="reviewSummary">
        <div className="reviewSummaryScore">
          <strong>{Number(summary.averageRating || 0).toFixed(1)}</strong>
          <span
            className="reviewStars"
            aria-label={`Average rating ${Number(summary.averageRating || 0).toFixed(1)} out of 5`}
          >
            {starsFor(summary.averageRating)}
          </span>
          <p>{Number(summary.reviewsCount) || 0} {Number(summary.reviewsCount) === 1 ? 'review' : 'reviews'}</p>
        </div>
        <p className="panelNote">Ratings are calculated from student reviews.</p>
      </div>

      {!user ? (
        <p className="panelNote">
          Log in as an enrolled student to leave a review.{' '}
          <Link to="/login" state={{ role: 'stud' }}>Log in</Link>
        </p>
      ) : !isStudent ? (
        <p className="panelNote">Only enrolled students can submit reviews.</p>
      ) : enrollmentLoading || !enrollmentChecked ? (
        <p className="panelNote">Checking your enrollment...</p>
      ) : !enrollment ? (
        <p className="panelNote">Enroll in this course to leave a review.</p>
      ) : ownReview ? (
        <p className="panelNote">You have already reviewed this course. You can edit or delete your review below.</p>
      ) : (
        renderReviewForm(
          'create',
          form,
          setForm,
          creating ? 'Submitting...' : 'Submit review',
          creating,
          formError,
          handleCreate,
          null,
        )
      )}

      {loading ? <p className="panelNote">Loading reviews...</p> : null}

      {!loading && error ? (
        <div className="panelState">
          <p className="formError" role="alert">{error}</p>
          <button
            type="button"
            className="secondaryBtn"
            onClick={() => setRefreshKey((key) => key + 1)}
          >
            Try again
          </button>
        </div>
      ) : null}

      {!loading && !error && reviews.length === 0 ? (
        <p className="panelNote">No reviews yet.</p>
      ) : null}

      {!loading && !error && reviews.length > 0 ? (
        <div className="reviewList">
          {reviews.map((review) => (
            <article className="reviewCard" key={review.id}>
              {editingId === review.id ? (
                renderReviewForm(
                  `edit-${review.id}`,
                  editForm,
                  setEditForm,
                  editBusy ? 'Saving...' : 'Save review',
                  editBusy,
                  editError,
                  (event) => handleEditSubmit(event, review.id),
                  cancelEdit,
                )
              ) : (
                <>
                  <div className="reviewHeader">
                    <div>
                      <strong>{review.author?.name || 'Student'}</strong>
                      <span
                        className="reviewStars"
                        aria-label={`${review.rating} out of 5 stars`}
                      >
                        {starsFor(review.rating)}
                      </span>
                    </div>
                    <span className="metaText">
                      {formatDateTime(review.updatedAt || review.createdAt)}
                    </span>
                  </div>
                  <p className="reviewContent">{review.content}</p>
                  {review.canEdit || review.canDelete ? (
                    <div className="itemActions">
                      {review.canEdit ? (
                        <button
                          type="button"
                          className="secondaryBtn"
                          onClick={() => startEdit(review)}
                          disabled={deletingId === review.id}
                        >
                          Edit
                        </button>
                      ) : null}
                      {review.canDelete ? (
                        <button
                          type="button"
                          className="dangerBtn"
                          onClick={() => handleDelete(review)}
                          disabled={deletingId === review.id}
                        >
                          {deletingId === review.id ? 'Deleting...' : 'Delete'}
                        </button>
                      ) : null}
                    </div>
                  ) : null}
                </>
              )}
            </article>
          ))}
        </div>
      ) : null}

      {!loading && !error && pagination && pagination.lastPage > 1 ? (
        <div className="paginationBar">
          <button
            type="button"
            className="secondaryBtn"
            disabled={page <= 1}
            onClick={() => setPage((current) => Math.max(1, current - 1))}
          >
            Previous
          </button>
          <span>Page {pagination.currentPage} of {pagination.lastPage}</span>
          <button
            type="button"
            className="secondaryBtn"
            disabled={page >= pagination.lastPage}
            onClick={() => setPage((current) => current + 1)}
          >
            Next
          </button>
        </div>
      ) : null}
    </div>
  );
};

export default CourseReviews;
