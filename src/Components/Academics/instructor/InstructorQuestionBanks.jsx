import React, { useState } from 'react';
import { academicApi } from '../../../services/academicApi';
import { getApiErrorMessage } from '../../../utils/apiError';
import { SectionCard } from '../../ui/DashboardBits';
import { IconArrowRight, IconBook, IconPlus } from '../../ui/Icons';
import {
  AcAlert,
  AcBadge,
  AcEmpty,
  AcField,
  AcLoading,
  AcModal,
  AcPager,
} from '../academicUi';
import {
  CHOICE_QUESTION_TYPES,
  QUESTION_TYPE_OPTIONS,
  formatDateTimeShort,
  humanize,
  questionFormFromQuestion,
  questionPayloadFromForm,
  trimOrNull,
  validateQuestionForm,
} from '../academicHelpers';
import { useAcademicLoad } from '../useAcademicLoad';

const emptyQuestionForm = (type = 'single_choice') => ({
  type,
  prompt: '',
  points: '1',
  explanation: '',
  correctAnswer: '',
  caseSensitive: false,
  position: '0',
  options:
    type === 'single_choice' || type === 'multiple_choice' || type === 'true_false'
      ? [
          { label: '', isCorrect: type !== 'multiple_choice' },
          { label: '', isCorrect: false },
        ]
      : [],
});

const initialQuestionForm = (type = 'single_choice') => {
  const base = emptyQuestionForm(type);
  if (type === 'true_false') {
    return {
      ...base,
      options: [
        { label: 'True', isCorrect: true },
        { label: 'False', isCorrect: false },
      ],
    };
  }
  return base;
};

const BankEditorModal = ({ token, courseOptions, bank, onClose, onSaved }) => {
  const editing = Boolean(bank);
  const [courseId, setCourseId] = useState(courseOptions[0]?.id || '');
  const [title, setTitle] = useState(bank?.title || '');
  const [description, setDescription] = useState(bank?.description || '');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    if (!title.trim()) {
      setError('Question bank title is required.');
      return;
    }
    if (!editing && !courseId) {
      setError('Select a course for this question bank.');
      return;
    }
    setSaving(true);
    try {
      const payload = { title: title.trim(), description: trimOrNull(description) };
      if (editing) {
        await academicApi.updateQuestionBank(token, bank.id, payload);
      } else {
        await academicApi.createQuestionBank(token, courseId, payload);
      }
      onSaved(editing ? 'Question bank updated successfully.' : 'Question bank created successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save the question bank.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={editing ? 'Edit question bank' : 'New question bank'} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}
        {editing ? (
          <p className="acadItem__sub">
            Course: <strong>{[bank?.courseCode, bank?.courseTitle].filter(Boolean).join(' · ') || 'Course'}</strong>
          </p>
        ) : (
          <AcField label="Course" htmlFor="bank-editor-course" required>
            <select
              id="bank-editor-course"
              className="ui-input"
              value={courseId}
              onChange={(event) => setCourseId(event.target.value)}
              required
            >
              {courseOptions.length === 0 ? <option value="">No courses available</option> : null}
              {courseOptions.map((course) => (
                <option key={course.id} value={course.id}>
                  {[course.courseCode, course.title].filter(Boolean).join(' · ')}
                </option>
              ))}
            </select>
          </AcField>
        )}
        <AcField label="Title" htmlFor="bank-editor-title" required>
          <input
            id="bank-editor-title"
            className="ui-input"
            type="text"
            maxLength={255}
            value={title}
            onChange={(event) => setTitle(event.target.value)}
            required
          />
        </AcField>
        <AcField label="Description" htmlFor="bank-editor-description" hint="Optional summary of what this bank covers.">
          <textarea
            id="bank-editor-description"
            className="ui-input"
            rows={3}
            maxLength={5000}
            value={description}
            onChange={(event) => setDescription(event.target.value)}
          />
        </AcField>
        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : editing ? 'Save changes' : 'Create question bank'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const QuestionEditorModal = ({ token, bankId, question, onClose, onSaved }) => {
  const editing = Boolean(question);
  const [form, setForm] = useState(() =>
    question ? { ...questionFormFromQuestion(question), position: String(question?.position ?? 0) } : initialQuestionForm('single_choice'),
  );
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const isChoice = CHOICE_QUESTION_TYPES.includes(form.type);
  const isTrueFalse = form.type === 'true_false';
  const isMultiple = form.type === 'multiple_choice';
  const isShortAnswer = form.type === 'short_answer';

  const update = (key, value) => setForm((current) => ({ ...current, [key]: value }));

  const changeType = (type) => {
    setForm((current) => {
      const next = { ...current, type };
      if (!CHOICE_QUESTION_TYPES.includes(type)) {
        next.options = [];
      } else if (type === 'true_false') {
        next.options = [
          { label: 'True', isCorrect: true },
          { label: 'False', isCorrect: false },
        ];
      } else if (!Array.isArray(current.options) || current.options.length < 2 || current.type === 'true_false') {
        next.options = [
          { label: '', isCorrect: true },
          { label: '', isCorrect: false },
        ];
      } else if (type === 'single_choice') {
        const firstCorrect = Math.max(0, current.options.findIndex((option) => option.isCorrect));
        next.options = current.options.map((option, index) => ({ ...option, isCorrect: index === firstCorrect }));
      } else {
        const hasCorrect = current.options.some((option) => option.isCorrect);
        next.options = current.options.map((option, index) => ({
          ...option,
          isCorrect: hasCorrect ? option.isCorrect : index === 0,
        }));
      }
      return next;
    });
  };

  const setOptionLabel = (index, value) => {
    setForm((current) => ({
      ...current,
      options: current.options.map((option, optionIndex) => (
        optionIndex === index ? { ...option, label: value } : option
      )),
    }));
  };

  const setOptionCorrect = (index, checked) => {
    setForm((current) => ({
      ...current,
      options: current.options.map((option, optionIndex) => {
        if (isMultiple) {
          return optionIndex === index ? { ...option, isCorrect: checked } : option;
        }
        return { ...option, isCorrect: optionIndex === index ? checked : false };
      }),
    }));
  };

  const addOption = () => {
    setForm((current) => {
      if ((current.options?.length || 0) >= 20) return current;
      return { ...current, options: [...(current.options || []), { label: '', isCorrect: false }] };
    });
  };

  const removeOption = (index) => {
    setForm((current) => {
      if ((current.options?.length || 0) <= 2) return current;
      const remaining = current.options.filter((_, optionIndex) => optionIndex !== index);
      if (!remaining.some((option) => option.isCorrect)) {
        remaining[0] = { ...remaining[0], isCorrect: true };
      }
      return { ...current, options: remaining };
    });
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    const validation = validateQuestionForm(form);
    if (validation) {
      setError(validation);
      return;
    }
    setSaving(true);
    try {
      const payload = questionPayloadFromForm(form);
      if (editing) {
        await academicApi.updateQuestion(token, question.id, payload);
      } else {
        await academicApi.createQuestion(token, bankId, payload);
      }
      onSaved(editing ? 'Question updated successfully.' : 'Question created successfully.');
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to save the question.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <AcModal open title={editing ? 'Edit question' : 'New question'} onClose={onClose}>
      <form className="acadForm" onSubmit={handleSubmit}>
        {error ? <AcAlert>{error}</AcAlert> : null}

        <div className="acadFormGrid acadFormGrid--three">
          <AcField label="Question type" htmlFor="question-editor-type" required>
            <select
              id="question-editor-type"
              className="ui-input"
              value={form.type}
              onChange={(event) => changeType(event.target.value)}
              disabled={saving}
            >
              {QUESTION_TYPE_OPTIONS.map((option) => (
                <option key={option.value} value={option.value}>{option.label}</option>
              ))}
            </select>
          </AcField>
          <AcField label="Points" htmlFor="question-editor-points" required>
            <input
              id="question-editor-points"
              className="ui-input"
              type="number"
              min="0.1"
              max="1000"
              step="0.1"
              value={form.points}
              onChange={(event) => update('points', event.target.value)}
              required
            />
          </AcField>
          <AcField label="Position" htmlFor="question-editor-position" hint="Order within the bank.">
            <input
              id="question-editor-position"
              className="ui-input"
              type="number"
              min="0"
              max="10000"
              step="1"
              value={form.position}
              onChange={(event) => update('position', event.target.value)}
            />
          </AcField>
        </div>

        <AcField label="Prompt" htmlFor="question-editor-prompt" required>
          <textarea
            id="question-editor-prompt"
            className="ui-input"
            rows={3}
            maxLength={10000}
            value={form.prompt}
            onChange={(event) => update('prompt', event.target.value)}
            placeholder="Write the question for students..."
            required
          />
        </AcField>

        {isChoice ? (
          <div className="acadStack">
            <div className="acadFormActions">
              <strong>Answer options</strong>
              <span className="acadItem__sub">
                {isMultiple
                  ? 'Mark every option that is correct.'
                  : 'Mark the single correct option.'}
              </span>
            </div>
            {(form.options || []).map((option, index) => (
              <div className="acadFormActions" key={`option-${index}`} style={{ alignItems: 'center' }}>
                <label className="acadCheckbox">
                  <input
                    type={isMultiple ? 'checkbox' : 'radio'}
                    name="question-correct-option"
                    checked={Boolean(option.isCorrect)}
                    onChange={(event) => setOptionCorrect(index, event.target.checked)}
                  />
                  {isMultiple ? 'Correct' : 'Correct answer'}
                </label>
                <input
                  className="ui-input"
                  style={{ flex: 1, minWidth: 180 }}
                  type="text"
                  maxLength={500}
                  value={option.label}
                  onChange={(event) => setOptionLabel(index, event.target.value)}
                  placeholder={`Option ${index + 1}`}
                  readOnly={isTrueFalse}
                  aria-label={`Option ${index + 1} label`}
                />
                {!isTrueFalse ? (
                  <button
                    type="button"
                    className="ui-btn ui-btn--ghost ui-btn--sm"
                    onClick={() => removeOption(index)}
                    disabled={(form.options || []).length <= 2 || saving}
                  >
                    Remove
                  </button>
                ) : null}
              </div>
            ))}
            {!isTrueFalse ? (
              <div className="acadFormActions">
                <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={addOption} disabled={saving}>
                  <IconPlus /> Add option
                </button>
              </div>
            ) : (
              <p className="acadItem__sub">True / False questions always use the options True and False.</p>
            )}
          </div>
        ) : null}

        {isShortAnswer ? (
          <div className="acadFormGrid">
            <AcField label="Accepted correct answer" htmlFor="question-editor-correct" required>
              <input
                id="question-editor-correct"
                className="ui-input"
                type="text"
                maxLength={5000}
                value={form.correctAnswer}
                onChange={(event) => update('correctAnswer', event.target.value)}
                required
              />
            </AcField>
            <div className="acadFormActions">
              <label className="acadCheckbox">
                <input
                  type="checkbox"
                  checked={Boolean(form.caseSensitive)}
                  onChange={(event) => update('caseSensitive', event.target.checked)}
                />
                Case-sensitive matching
              </label>
            </div>
          </div>
        ) : null}

        {form.type === 'essay' ? (
          <p className="acadItem__sub">Essay answers are graded manually by the instructor after submission.</p>
        ) : null}

        <AcField label="Explanation" htmlFor="question-editor-explanation" hint="Optional rationale shown when answers are reviewed.">
          <textarea
            id="question-editor-explanation"
            className="ui-input"
            rows={3}
            maxLength={10000}
            value={form.explanation}
            onChange={(event) => update('explanation', event.target.value)}
          />
        </AcField>

        <div className="acadFormActions">
          <button type="submit" className="ui-btn ui-btn--primary" disabled={saving}>
            {saving ? 'Saving...' : editing ? 'Save question' : 'Create question'}
          </button>
          <button type="button" className="ui-btn ui-btn--secondary" onClick={onClose} disabled={saving}>
            Cancel
          </button>
        </div>
      </form>
    </AcModal>
  );
};

const BankDetail = ({ token, bankId, onBack, onBankChanged }) => {
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [questionModal, setQuestionModal] = useState(null);
  const [bankEditor, setBankEditor] = useState(false);
  const [busyId, setBusyId] = useState(null);

  const { data: bank, loading, error, reload } = useAcademicLoad(
    () => academicApi.getQuestionBank(token, bankId),
    [token, bankId],
    { initial: null },
  );

  const handleDeleteQuestion = async (question) => {
    if (busyId) return;
    if (!window.confirm(`Delete question "${question.prompt?.slice(0, 60) || 'Question'}"?`)) return;
    setBusyId(question.id);
    setSuccess('');
    setActionError('');
    try {
      await academicApi.deleteQuestion(token, question.id);
      setSuccess('Question deleted successfully.');
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete the question.'));
    } finally {
      setBusyId(null);
    }
  };

  if (loading && !bank) return <AcLoading label="Loading question bank..." />;
  if (error && !bank) {
    return (
      <div className="acadStack">
        <div className="acadFormActions">
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>Back to question banks</button>
        </div>
        <AcAlert onRetry={reload}>{error}</AcAlert>
      </div>
    );
  }
  if (!bank) return null;

  const questions = Array.isArray(bank.questions) ? bank.questions : [];

  return (
    <div className="acadSection">
      <div className="acadFormActions">
        <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={onBack}>
          Back to question banks
        </button>
      </div>

      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      <SectionCard
        title={bank.title || 'Question bank'}
        subtitle={[bank.courseCode, bank.courseTitle].filter(Boolean).join(' · ') || 'Course question bank'}
        action={(
          <div className="acadFormActions">
            <button
              type="button"
              className="ui-btn ui-btn--secondary ui-btn--sm"
              onClick={() => { setSuccess(''); setActionError(''); setBankEditor(true); }}
            >
              Edit bank
            </button>
            <button
              type="button"
              className="ui-btn ui-btn--primary ui-btn--sm"
              onClick={() => { setSuccess(''); setActionError(''); setQuestionModal({ mode: 'create' }); }}
            >
              <IconPlus /> Add question
            </button>
          </div>
        )}
      >
        <div className="acadFormActions" style={{ marginBottom: 10 }}>
          <AcBadge tone="neutral">{questions.length} question{questions.length === 1 ? '' : 's'}</AcBadge>
          {bank.updatedAt ? <span className="acadItem__sub">Updated {formatDateTimeShort(bank.updatedAt)}</span> : null}
          <button type="button" className="ui-btn ui-btn--ghost ui-btn--sm" onClick={reload}>
            Refresh
          </button>
        </div>
        {bank.description ? <p style={{ whiteSpace: 'pre-wrap', marginTop: 0 }}>{bank.description}</p> : null}
      </SectionCard>

      {questions.length === 0 ? (
        <AcEmpty icon={<IconBook />} title="No questions in this bank">
          Add single choice, multiple choice, true/false, short answer or essay questions to reuse across assessments.
        </AcEmpty>
      ) : (
        <div className="acadStack">
          {questions.map((question) => {
            const options = Array.isArray(question.options) ? question.options : [];
            return (
              <article className="acadItem" key={question.id}>
                <div className="acadItem__head">
                  <div>
                    <h4>{question.prompt}</h4>
                    <p className="acadItem__sub">
                      {humanize(question.type)} · {Number(question.points).toFixed(2)} pts · position {question.position ?? 0}
                    </p>
                  </div>
                  <AcBadge tone={question.type === 'essay' ? 'gold' : 'neutral'}>{humanize(question.type)}</AcBadge>
                </div>
                {options.length > 0 ? (
                  <ul className="acadBreakdown" style={{ marginTop: 10 }}>
                    {options.map((option) => (
                      <li className="acadBreakdown__cell" key={option.id ?? option.position ?? option.label}>
                        <span>{option.isCorrect ? 'Correct option' : 'Option'}</span>
                        <strong>{option.label}</strong>
                      </li>
                    ))}
                  </ul>
                ) : null}
                {question.correctAnswer ? (
                  <p className="acadItem__sub">Correct answer: <strong>{question.correctAnswer}</strong></p>
                ) : null}
                {question.explanation ? (
                  <p className="acadItem__sub">Explanation: {question.explanation}</p>
                ) : null}
                <div className="acadFormActions">
                  <button
                    type="button"
                    className="ui-btn ui-btn--secondary ui-btn--sm"
                    onClick={() => { setSuccess(''); setActionError(''); setQuestionModal({ mode: 'edit', question }); }}
                  >
                    Edit question
                  </button>
                  <button
                    type="button"
                    className="ui-btn ui-btn--ghost ui-btn--sm"
                    onClick={() => handleDeleteQuestion(question)}
                    disabled={busyId === question.id}
                  >
                    {busyId === question.id ? 'Deleting...' : 'Delete question'}
                  </button>
                </div>
              </article>
            );
          })}
        </div>
      )}

      {questionModal ? (
        <QuestionEditorModal
          key={`${questionModal.mode}-${questionModal.question?.id || 'new'}`}
          token={token}
          bankId={bank.id}
          question={questionModal.question}
          onClose={() => setQuestionModal(null)}
          onSaved={(message) => {
            setQuestionModal(null);
            setSuccess(message);
            reload();
            onBankChanged();
          }}
        />
      ) : null}

      {bankEditor ? (
        <BankEditorModal
          key={`edit-bank-${bank.id}`}
          token={token}
          courseOptions={[]}
          bank={bank}
          onClose={() => setBankEditor(false)}
          onSaved={(message) => {
            setBankEditor(false);
            setSuccess(message);
            reload();
            onBankChanged();
          }}
        />
      ) : null}
    </div>
  );
};

const InstructorQuestionBanks = ({ token, courseOptions = [] }) => {
  const [course, setCourse] = useState('');
  const [page, setPage] = useState(1);
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [selectedBankId, setSelectedBankId] = useState(null);
  const [editor, setEditor] = useState(null);

  const { data, loading, error, reload } = useAcademicLoad(
    () => academicApi.listQuestionBanks(token, { course, search, page, per_page: 10 }),
    [token, course, search, page],
    { initial: { items: [], pagination: null } },
  );

  const applySearch = (event) => {
    event.preventDefault();
    setPage(1);
    setSearch(searchInput.trim());
  };

  const handleDeleteBank = async (bank) => {
    if (busyId) return;
    if (!window.confirm(`Delete question bank "${bank.title}"? This also removes its questions.`)) return;
    setBusyId(bank.id);
    setSuccess('');
    setActionError('');
    try {
      await academicApi.deleteQuestionBank(token, bank.id);
      setSuccess('Question bank deleted successfully.');
      reload();
    } catch (err) {
      setActionError(getApiErrorMessage(err, 'Unable to delete the question bank.'));
    } finally {
      setBusyId(null);
    }
  };

  if (selectedBankId) {
    return (
      <BankDetail
        token={token}
        bankId={selectedBankId}
        onBack={() => { setSelectedBankId(null); reload(); }}
        onBankChanged={reload}
      />
    );
  }

  const items = Array.isArray(data?.items) ? data.items : [];

  return (
    <div className="acadSection">
      {success ? <AcAlert tone="success">{success}</AcAlert> : null}
      {actionError ? <AcAlert>{actionError}</AcAlert> : null}

      <div className="acadToolbar">
        <AcField label="Course" htmlFor="bank-list-course">
          <select id="bank-list-course" className="ui-input" value={course} onChange={(event) => { setCourse(event.target.value); setPage(1); }}>
            <option value="">All courses</option>
            {courseOptions.map((item) => (
              <option key={item.id} value={item.id}>{[item.courseCode, item.title].filter(Boolean).join(' · ')}</option>
            ))}
          </select>
        </AcField>
        <form onSubmit={applySearch} style={{ display: 'flex', flex: 1, gap: 8, alignItems: 'flex-end', flexWrap: 'wrap' }}>
          <AcField label="Search banks" htmlFor="bank-list-search" className="acadField--wide">
            <input
              id="bank-list-search"
              className="ui-input"
              type="search"
              maxLength={100}
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              placeholder="Search by title..."
            />
          </AcField>
          <button type="submit" className="ui-btn ui-btn--secondary ui-btn--sm">Apply</button>
          {search ? (
            <button type="button" className="ui-btn ui-btn--ghost ui-btn--sm" onClick={() => { setSearchInput(''); setSearch(''); setPage(1); }}>
              Clear
            </button>
          ) : null}
        </form>
        <div className="acadToolbar__actions">
          <button
            type="button"
            className="ui-btn ui-btn--primary ui-btn--sm"
            onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'create' }); }}
            disabled={courseOptions.length === 0}
          >
            <IconPlus /> New question bank
          </button>
          <button type="button" className="ui-btn ui-btn--secondary ui-btn--sm" onClick={reload} disabled={loading}>
            Refresh
          </button>
        </div>
      </div>
      {courseOptions.length === 0 ? <p className="acadItem__sub">Create or publish a course before building question banks.</p> : null}

      {loading && items.length === 0 ? <AcLoading label="Loading question banks..." /> : null}
      {error ? <AcAlert onRetry={reload}>{error}</AcAlert> : null}

      {!loading && !error && items.length === 0 ? (
        <AcEmpty icon={<IconBook />} title="No question banks found">
          Create a question bank to organise reusable questions for quizzes and exams.
        </AcEmpty>
      ) : null}

      {items.length > 0 ? (
        <div className="acadGridCards">
          {items.map((bank) => (
            <article className="acadItem" key={bank.id}>
              <div className="acadItem__head">
                <div>
                  <h3>{bank.title || 'Question bank'}</h3>
                  <p className="acadItem__sub">
                    {[bank.courseCode, bank.courseTitle].filter(Boolean).join(' · ') || 'Course'}
                  </p>
                </div>
                <AcBadge tone="forest">{bank.questionsCount ?? 0} question{bank.questionsCount === 1 ? '' : 's'}</AcBadge>
              </div>
              {bank.description ? <p className="acadItem__sub" style={{ whiteSpace: 'pre-wrap' }}>{bank.description}</p> : null}
              <ul className="acadMeta">
                {bank.updatedAt ? <li>Updated <strong>{formatDateTimeShort(bank.updatedAt)}</strong></li> : null}
              </ul>
              <div className="acadFormActions">
                <button
                  type="button"
                  className="ui-btn ui-btn--primary ui-btn--sm"
                  onClick={() => { setSuccess(''); setActionError(''); setSelectedBankId(bank.id); }}
                >
                  Open bank <IconArrowRight />
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--secondary ui-btn--sm"
                  onClick={() => { setSuccess(''); setActionError(''); setEditor({ mode: 'edit', bank }); }}
                >
                  Edit
                </button>
                <button
                  type="button"
                  className="ui-btn ui-btn--ghost ui-btn--sm"
                  onClick={() => handleDeleteBank(bank)}
                  disabled={busyId === bank.id}
                >
                  {busyId === bank.id ? 'Deleting...' : 'Delete'}
                </button>
              </div>
            </article>
          ))}
        </div>
      ) : null}

      <AcPager pagination={data?.pagination} onPage={(next) => setPage(next)} />

      {editor ? (
        <BankEditorModal
          key={`${editor.mode}-${editor.bank?.id || 'new'}`}
          token={token}
          courseOptions={courseOptions}
          bank={editor.bank}
          onClose={() => setEditor(null)}
          onSaved={(message) => {
            setEditor(null);
            setSuccess(message);
            reload();
          }}
        />
      ) : null}
    </div>
  );
};

export default InstructorQuestionBanks;
