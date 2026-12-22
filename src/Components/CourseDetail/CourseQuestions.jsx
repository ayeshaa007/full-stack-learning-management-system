import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { communityApi } from '../../services/communityApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime } from '../../utils/money';

const CourseQuestions = ({
  courseId,
  token,
  user,
  enrollment,
  enrollmentLoading,
  enrollmentChecked,
}) => {
  const [questions, setQuestions] = useState([]);
  const [pagination, setPagination] = useState(null);
  const [page, setPage] = useState(1);
  const [refreshKey, setRefreshKey] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const [form, setForm] = useState({ title: '', content: '' });
  const [formError, setFormError] = useState('');
  const [creating, setCreating] = useState(false);

  const [editingId, setEditingId] = useState(null);
  const [editForm, setEditForm] = useState({ title: '', content: '' });
  const [editError, setEditError] = useState('');
  const [editBusy, setEditBusy] = useState(false);
  const [deletingId, setDeletingId] = useState(null);

  useEffect(() => {
    let cancelled = false;

    setLoading(true);
    setError('');

    communityApi
      .listCourseQuestions(courseId, { page, per_page: 6 }, token)
      .then((data) => {
        if (cancelled) return;
        setQuestions(data && Array.isArray(data.items) ? data.items : []);
        setPagination(data && data.pagination ? data.pagination : null);
      })
      .catch((err) => {
        if (cancelled) return;
        setQuestions([]);
        setError(getApiErrorMessage(err, 'Unable to load course questions.'));
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [courseId, page, refreshKey, token]);

  const isStudent = user?.role === 'student';

  const handleCreate = async (event) => {
    event.preventDefault();
    if (!token || creating) return;

    setCreating(true);
    setFormError('');
    setSuccess('');

    const payload = { content: form.content };
    if (form.title.trim()) payload.title = form.title.trim();

    try {
      await communityApi.createCourseQuestion(token, courseId, payload);
      setForm({ title: '', content: '' });
      setSuccess('Question posted successfully.');
      setEditingId(null);
      if (page !== 1) setPage(1);
      else setRefreshKey((key) => key + 1);
    } catch (err) {
      setFormError(getApiErrorMessage(err, 'Unable to post your question.'));
    } finally {
      setCreating(false);
    }
  };

  const startEdit = (question) => {
    setEditingId(question.id);
    setEditForm({ title: question.title || '', content: question.content || '' });
    setEditError('');
    setSuccess('');
  };

  const cancelEdit = () => {
    setEditingId(null);
    setEditError('');
  };

  const handleEditSubmit = async (event, questionId) => {
    event.preventDefault();
    if (!token || editBusy) return;

    setEditBusy(true);
    setEditError('');
    setSuccess('');

    try {
      await communityApi.updateCourseQuestion(token, questionId, {
        title: editForm.title.trim() ? editForm.title.trim() : null,
        content: editForm.content,
      });
      setEditingId(null);
      setSuccess('Question updated successfully.');
      setRefreshKey((key) => key + 1);
    } catch (err) {
      setEditError(getApiErrorMessage(err, 'Unable to update your question.'));
    } finally {
      setEditBusy(false);
    }
  };

  const handleDelete = async (question) => {
    if (!token || deletingId) return;
    if (!window.confirm('Delete this question and its answers?')) return;

    setDeletingId(question.id);
    setSuccess('');
    setError('');

    try {
      await communityApi.deleteCourseQuestion(token, question.id);
      setSuccess('Question deleted successfully.');
      if (editingId === question.id) setEditingId(null);
      if (questions.length === 1 && page > 1) setPage((current) => Math.max(1, current - 1));
      else setRefreshKey((key) => key + 1);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to delete your question.'));
    } finally {
      setDeletingId(null);
    }
  };

  const renderQuestionForm = (
    prefix,
    values,
    onChange,
    submitLabel,
    busy,
    formErrorText,
    onSubmit,
    onCancel,
    withTitle,
  ) => (
    <form className="qaForm" onSubmit={onSubmit}>
      {prefix === 'create' ? <h4>Ask a question</h4> : <h4>Edit your question</h4>}
      {withTitle ? (
        <div className="formField">
          <label htmlFor={`${prefix}-title`}>Title (optional)</label>
          <input
            id={`${prefix}-title`}
            type="text"
            maxLength={255}
            placeholder="Short summary of your question"
            value={values.title}
            onChange={(event) => onChange({ ...values, title: event.target.value })}
          />
        </div>
      ) : null}
      <div className="formField">
        <label htmlFor={`${prefix}-content`}>Question</label>
        <textarea
          id={`${prefix}-content`}
          rows={3}
          maxLength={5000}
          required
          placeholder="Ask about the lessons or course material..."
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
    <div className="qaPanel">
      {success ? <p className="successBanner" role="status">{success}</p> : null}

      {!user ? (
        <p className="panelNote">
          Log in as an enrolled student to ask a question.{' '}
          <Link to="/login" state={{ role: 'stud' }}>Log in</Link>
        </p>
      ) : !isStudent ? (
        <p className="panelNote">Only enrolled students can ask questions.</p>
      ) : enrollmentLoading || !enrollmentChecked ? (
        <p className="panelNote">Checking your enrollment...</p>
      ) : !enrollment ? (
        <p className="panelNote">Enroll in this course to ask a question.</p>
      ) : (
        renderQuestionForm(
          'create',
          form,
          setForm,
          creating ? 'Posting...' : 'Post question',
          creating,
          formError,
          handleCreate,
          null,
          true,
        )
      )}

      {loading ? <p className="panelNote">Loading questions...</p> : null}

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

      {!loading && !error && questions.length === 0 ? (
        <p className="panelNote">No questions yet.</p>
      ) : null}

      {!loading && !error && questions.length > 0 ? (
        <div className="questionList">
          {questions.map((question) => (
            <article className="questionCard" key={question.id}>
              {editingId === question.id ? (
                renderQuestionForm(
                  `edit-${question.id}`,
                  editForm,
                  setEditForm,
                  editBusy ? 'Saving...' : 'Save question',
                  editBusy,
                  editError,
                  (event) => handleEditSubmit(event, question.id),
                  cancelEdit,
                  true,
                )
              ) : (
                <>
                  <div className="questionHeader">
                    <div>
                      {question.title ? <h4>{question.title}</h4> : null}
                      <span className="metaText">
                        Asked by {question.author?.name || 'Student'}
                        {' • '}
                        {formatDateTime(question.createdAt)}
                      </span>
                    </div>
                    {question.canEdit || question.canDelete ? (
                      <div className="itemActions">
                        {question.canEdit ? (
                          <button
                            type="button"
                            className="secondaryBtn"
                            onClick={() => startEdit(question)}
                            disabled={deletingId === question.id}
                          >
                            Edit
                          </button>
                        ) : null}
                        {question.canDelete ? (
                          <button
                            type="button"
                            className="dangerBtn"
                            onClick={() => handleDelete(question)}
                            disabled={deletingId === question.id}
                          >
                            {deletingId === question.id ? 'Deleting...' : 'Delete'}
                          </button>
                        ) : null}
                      </div>
                    ) : null}
                  </div>
                  <p className="questionContent">{question.content}</p>
                  <div className="answersBlock">
                    <p className="answersTitle">
                      {Number(question.answersCount) || 0} {Number(question.answersCount) === 1 ? 'answer' : 'answers'}
                    </p>
                    {Array.isArray(question.answers) && question.answers.length > 0 ? (
                      <div className="answerList">
                        {question.answers.map((answer) => (
                          <div className="answerItem" key={answer.id}>
                            <p className="answerMeta">
                              {answer.author?.name || 'Instructor'}
                              {' • '}
                              {formatDateTime(answer.createdAt)}
                            </p>
                            <p>{answer.content}</p>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <p className="panelNote">No answers yet.</p>
                    )}
                  </div>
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

export default CourseQuestions;
