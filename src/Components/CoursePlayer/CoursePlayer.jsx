import React, { useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import './CoursePlayer.css'
import Navbar from '../Navbar/Navbar'
import { AuthContext } from '../../Context/AuthContext'
import { learningApi } from '../../services/learningApi'
import LegacyCoursePlayer from './LegacyCoursePlayer'
import {
  getYouTubeId,
  getYouTubeEmbedUrl,
  getYouTubeWatchUrl,
  isHttpUrl,
} from '../../utils/youtube'
import {
  IconArrowRight,
  IconAward,
  IconBook,
  IconCheck,
  IconChevronDown,
  IconClock,
  IconFileText,
  IconFolderTree,
  IconLayers,
  IconLink,
  IconLock,
  IconMessage,
  IconPlay,
  IconVideo,
} from '../ui/Icons'

const TABS = [
  { id: "notes", label: "Notes" },
  { id: "resources", label: "Resources" },
  { id: "discussion", label: "Discussion" },
];

const TAB_ICONS = {
  notes: IconFileText,
  resources: IconFolderTree,
  discussion: IconMessage,
};

const moduleKeyFor = (module, index) => String(module && module.id != null ? module.id : index);

const lessonIconFor = (contentType) => {
  if (contentType === 'video') return IconVideo;
  if (contentType === 'article') return IconFileText;
  if (contentType === 'link') return IconLink;
  return IconBook;
};

const isLessonLocked = (lesson) => Boolean(
  lesson && (
    lesson.isLocked === true
    || lesson.locked === true
    || lesson.is_locked === true
    || lesson.available === false
  )
);

const lockReasonFor = (lesson) => {
  if (!lesson) return '';
  return lesson.lockedReason
    || lesson.lockReason
    || lesson.lockMessage
    || 'Complete the prerequisite lessons to unlock this lesson.';
};

const padNumber = (value) => String(value).padStart(2, '0');

const formatDate = (value) => {
  if (!value) return '';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString();
};

const PlayerShell = ({ children }) => (
  <>
    <Navbar />
    <div className='coursePlayer coursePlayer--studio coursePlayer--message'>
      {children}
    </div>
  </>
);

const ApiCoursePlayer = ({ courseId }) => {
  const { token } = useContext(AuthContext);

  const [course, setCourse] = useState(null);
  const [progress, setProgress] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [errorStatus, setErrorStatus] = useState(0);

  const [activeIndex, setActiveIndex] = useState(0);
  const [activeTab, setActiveTab] = useState("notes");
  const [collapsedModules, setCollapsedModules] = useState(() => new Set());
  const [completionBusy, setCompletionBusy] = useState(false);
  const [actionError, setActionError] = useState('');

  const [notes, setNotes] = useState([]);
  const [notesLoading, setNotesLoading] = useState(false);
  const [notesError, setNotesError] = useState('');
  const [noteDraft, setNoteDraft] = useState('');
  const [noteBusy, setNoteBusy] = useState(false);
  const [editingNoteId, setEditingNoteId] = useState(null);
  const [editNoteDraft, setEditNoteDraft] = useState('');
  const [editNoteBusy, setEditNoteBusy] = useState(false);

  const [discussions, setDiscussions] = useState([]);
  const [discussionsError, setDiscussionsError] = useState('');
  const [commentText, setCommentText] = useState('');
  const [commentBusy, setCommentBusy] = useState(false);
  const [commentError, setCommentError] = useState('');
  const [editingCommentId, setEditingCommentId] = useState(null);
  const [editCommentDraft, setEditCommentDraft] = useState('');
  const [editCommentBusy, setEditCommentBusy] = useState(false);

  const loadDiscussions = useCallback(async () => {
    if (!token) return;
    setDiscussionsError('');
    try {
      const data = await learningApi.listDiscussions(token, courseId);
      setDiscussions(Array.isArray(data) ? data : []);
    } catch (err) {
      setDiscussions([]);
      setDiscussionsError(err && err.message ? err.message : 'Unable to load discussions.');
    }
  }, [courseId, token]);

  const loadCourse = useCallback(async () => {
    if (!token) {
      setCourse(null);
      setProgress(null);
      setErrorStatus(401);
      setError('You need to sign in as a student to access this course.');
      setLoading(false);
      return;
    }

    setLoading(true);
    setError('');
    setErrorStatus(0);
    setActionError('');
    setCollapsedModules(new Set());
    setDiscussions([]);
    setDiscussionsError('');

    try {
      const data = await learningApi.getCourseContent(token, courseId);
      setCourse(data.course || null);
      setProgress(data.progress || null);

      const completedIds = data.progress && Array.isArray(data.progress.completedLessonIds)
        ? data.progress.completedLessonIds
        : [];
      const lessons = ((data.course && data.course.modules) || [])
        .flatMap((module) => module.lessons || []);
      const firstIncomplete = lessons.findIndex(
        (item) => !completedIds.includes(item.id) && !isLessonLocked(item),
      );
      const firstAvailable = lessons.findIndex((item) => !isLessonLocked(item));
      setActiveIndex(
        firstIncomplete !== -1 ? firstIncomplete : (firstAvailable !== -1 ? firstAvailable : 0),
      );
      setActiveTab("notes");
      setNoteDraft('');
      setEditingNoteId(null);
      setEditNoteDraft('');
      setCommentText('');
      setEditingCommentId(null);
      setEditCommentDraft('');

      loadDiscussions();
    } catch (err) {
      setCourse(null);
      setProgress(null);
      setErrorStatus(err && err.status ? err.status : 0);
      setError(err && err.message ? err.message : 'Unable to load this course.');
    } finally {
      setLoading(false);
    }
  }, [courseId, token, loadDiscussions]);

  useEffect(() => {
    loadCourse();
  }, [loadCourse]);

  const modules = useMemo(() => (course && Array.isArray(course.modules) ? course.modules : []), [course]);

  const allLessons = useMemo(
    () => modules.flatMap((module, moduleIndex) => (module.lessons || []).map((lesson) => ({
      ...lesson,
      key: lesson.id,
      moduleId: module.id,
      moduleKey: moduleKeyFor(module, moduleIndex),
      moduleIndex,
      moduleTitle: module.title,
    }))),
    [modules],
  );

  const lessonIndexById = useMemo(() => {
    const map = new Map();
    allLessons.forEach((lesson, index) => map.set(lesson.id, index));
    return map;
  }, [allLessons]);

  const safeIndex = allLessons.length > 0 ? Math.min(activeIndex, allLessons.length - 1) : 0;
  const lesson = allLessons[safeIndex] || null;
  const currentLessonId = lesson ? lesson.id : null;

  useEffect(() => {
    let cancelled = false;

    setEditingNoteId(null);
    setEditNoteDraft('');
    setNoteDraft('');
    setNotesError('');

    if (!token || !currentLessonId) {
      setNotes([]);
      setNotesLoading(false);
      return undefined;
    }

    setNotesLoading(true);
    learningApi
      .listLessonNotes(token, currentLessonId)
      .then((items) => {
        if (!cancelled) setNotes(Array.isArray(items) ? items : []);
      })
      .catch((err) => {
        if (!cancelled) {
          setNotes([]);
          setNotesError(err && err.message ? err.message : 'Unable to load notes.');
        }
      })
      .finally(() => {
        if (!cancelled) setNotesLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [token, currentLessonId]);

  const completedLessonIds = progress && Array.isArray(progress.completedLessonIds)
    ? progress.completedLessonIds
    : [];
  const completedCount = progress ? Number(progress.completedLessons) || 0 : 0;
  const totalLessons = progress ? Number(progress.totalLessons) || 0 : allLessons.length;
  const progressPercent = progress ? Number(progress.progressPercent) || 0 : 0;
  const progressWidth = Math.max(0, Math.min(100, progressPercent));
  const courseCompleted = progress ? progress.status === 'completed' : false;

  const isLessonComplete = lesson ? completedLessonIds.includes(lesson.id) : false;
  const currentLessonLocked = isLessonLocked(lesson);

  if (loading) {
    return (
      <PlayerShell>
        <div className="playerMessage" role="status">
          <span className="playerMessage__icon" aria-hidden="true"><IconBook width={24} height={24} /></span>
          <p>Loading course content...</p>
        </div>
      </PlayerShell>
    );
  }

  if (error) {
    const isNotEnrolled = errorStatus === 403;
    const isNotFound = errorStatus === 404;
    const needsSignIn = errorStatus === 401;

    return (
      <PlayerShell>
        <div className="playerMessage">
          <span className="playerMessage__icon" aria-hidden="true"><IconLock width={24} height={24} /></span>
          <p className="playerMessage__title">{error}</p>
          {isNotEnrolled ? (
            <>
              <p>You need to enroll in this course before you can start learning.</p>
              <Link to={`/courses/${encodeURIComponent(courseId)}`} className="cdBtn cdBtn--primary">
                View course <IconArrowRight width={17} height={17} />
              </Link>
            </>
          ) : null}
          {isNotFound ? (
            <Link to="/courses" className="cdBtn cdBtn--primary">
              Browse courses <IconArrowRight width={17} height={17} />
            </Link>
          ) : null}
          {needsSignIn ? (
            <Link to="/login" state={{ role: 'stud' }} className="cdBtn cdBtn--primary">
              Sign in <IconArrowRight width={17} height={17} />
            </Link>
          ) : null}
          {!isNotEnrolled && !isNotFound && !needsSignIn ? (
            <button type="button" className="cdBtn cdBtn--primary" onClick={loadCourse}>Try again</button>
          ) : null}
        </div>
      </PlayerShell>
    );
  }

  if (!course) {
    return (
      <PlayerShell>
        <div className="playerMessage">
          <span className="playerMessage__icon" aria-hidden="true"><IconBook width={24} height={24} /></span>
          <p>No course selected. Please go back to the course catalog and pick a course.</p>
          <Link to="/courses" className="cdBtn cdBtn--primary">
            Browse courses <IconArrowRight width={17} height={17} />
          </Link>
        </div>
      </PlayerShell>
    );
  }

  if (allLessons.length === 0 || !lesson) {
    return (
      <PlayerShell>
        <div className="playerMessage">
          <span className="playerMessage__icon" aria-hidden="true"><IconBook width={24} height={24} /></span>
          <p>This course doesn&apos;t have any content yet.</p>
          <Link to="/student" className="cdBtn cdBtn--primary">
            Back to my courses <IconArrowRight width={17} height={17} />
          </Link>
        </div>
      </PlayerShell>
    );
  }

  const selectLesson = (index) => {
    const target = allLessons[index];
    if (!target || isLessonLocked(target)) return;
    setActiveIndex(index);
    setActiveTab("notes");
    setActionError('');
    setCommentError('');
    setCommentText('');
    setEditingCommentId(null);
    setEditCommentDraft('');
    setCollapsedModules((previous) => {
      if (!previous.has(target.moduleKey)) return previous;
      const next = new Set(previous);
      next.delete(target.moduleKey);
      return next;
    });
    if (typeof window !== "undefined") window.scrollTo({ top: 0, behavior: "smooth" });
  };

  const toggleModule = (key) => {
    setCollapsedModules((previous) => {
      const next = new Set(previous);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });
  };

  const handleTabKeyDown = (event, index) => {
    let nextIndex = null;
    if (event.key === 'ArrowRight') nextIndex = (index + 1) % TABS.length;
    else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + TABS.length) % TABS.length;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = TABS.length - 1;
    if (nextIndex === null) return;
    event.preventDefault();
    const nextTab = TABS[nextIndex];
    setActiveTab(nextTab.id);
    if (typeof document !== 'undefined') {
      const nextButton = document.getElementById(`player-tab-${nextTab.id}`);
      if (nextButton) nextButton.focus();
    }
  };

  const toggleComplete = async (nextCompleted) => {
    if (!token || !lesson || completionBusy || currentLessonLocked) return;
    setCompletionBusy(true);
    setActionError('');
    try {
      const result = nextCompleted
        ? await learningApi.completeLesson(token, lesson.id)
        : await learningApi.uncompleteLesson(token, lesson.id);
      if (result && result.progress) setProgress(result.progress);
    } catch (err) {
      setActionError(err && err.message ? err.message : 'Unable to update lesson completion.');
    } finally {
      setCompletionBusy(false);
    }
  };

  const addNote = async () => {
    const content = noteDraft.trim();
    if (!content) {
      setNotesError('Please write a note before saving.');
      return;
    }
    if (!token || !lesson || noteBusy) return;

    setNoteBusy(true);
    setNotesError('');
    try {
      const created = await learningApi.createLessonNote(token, lesson.id, content);
      setNotes((prev) => [...prev, created]);
      setNoteDraft('');
    } catch (err) {
      setNotesError(err && err.message ? err.message : 'Unable to save note.');
    } finally {
      setNoteBusy(false);
    }
  };

  const startEditNote = (note) => {
    setEditingNoteId(note.id);
    setEditNoteDraft(note.content || '');
    setNotesError('');
  };

  const cancelEditNote = () => {
    setEditingNoteId(null);
    setEditNoteDraft('');
  };

  const saveEditNote = async () => {
    const content = editNoteDraft.trim();
    if (!content) {
      setNotesError('Please write a note before saving.');
      return;
    }
    if (!token || !editingNoteId || editNoteBusy) return;

    setEditNoteBusy(true);
    setNotesError('');
    try {
      const updated = await learningApi.updateLessonNote(token, editingNoteId, content);
      setNotes((prev) => prev.map((note) => (note.id === editingNoteId ? updated : note)));
      setEditingNoteId(null);
      setEditNoteDraft('');
    } catch (err) {
      setNotesError(err && err.message ? err.message : 'Unable to update note.');
    } finally {
      setEditNoteBusy(false);
    }
  };

  const removeNote = async (noteId) => {
    if (!token || noteBusy) return;

    setNoteBusy(true);
    setNotesError('');
    try {
      await learningApi.deleteLessonNote(token, noteId);
      setNotes((prev) => prev.filter((note) => note.id !== noteId));
      if (editingNoteId === noteId) {
        setEditingNoteId(null);
        setEditNoteDraft('');
      }
    } catch (err) {
      setNotesError(err && err.message ? err.message : 'Unable to delete note.');
    } finally {
      setNoteBusy(false);
    }
  };

  const lessonComments = discussions.filter((comment) => comment.lessonId === lesson.id);

  const postComment = async () => {
    const content = commentText.trim();
    if (!content) {
      setCommentError('Please write something before posting.');
      return;
    }
    if (!token || !lesson || commentBusy) return;

    setCommentBusy(true);
    setCommentError('');
    try {
      const created = await learningApi.createDiscussionComment(token, courseId, {
        content,
        lessonId: lesson.id,
      });
      setDiscussions((prev) => [...prev, created]);
      setCommentText('');
    } catch (err) {
      setCommentError(err && err.message ? err.message : 'Unable to post comment.');
    } finally {
      setCommentBusy(false);
    }
  };

  const startEditComment = (comment) => {
    setEditingCommentId(comment.id);
    setEditCommentDraft(comment.content || '');
    setCommentError('');
  };

  const cancelEditComment = () => {
    setEditingCommentId(null);
    setEditCommentDraft('');
  };

  const saveEditComment = async () => {
    const content = editCommentDraft.trim();
    if (!content) {
      setCommentError('Please write something before saving.');
      return;
    }
    if (!token || !editingCommentId || editCommentBusy) return;

    setEditCommentBusy(true);
    setCommentError('');
    try {
      const updated = await learningApi.updateDiscussionComment(token, editingCommentId, content);
      setDiscussions((prev) => prev.map((comment) => (
        comment.id === editingCommentId ? updated : comment
      )));
      setEditingCommentId(null);
      setEditCommentDraft('');
    } catch (err) {
      setCommentError(err && err.message ? err.message : 'Unable to update comment.');
    } finally {
      setEditCommentBusy(false);
    }
  };

  const removeComment = async (commentId) => {
    if (!token || commentBusy) return;

    setCommentBusy(true);
    setCommentError('');
    try {
      await learningApi.deleteDiscussionComment(token, commentId);
      setDiscussions((prev) => prev.filter((comment) => comment.id !== commentId));
      if (editingCommentId === commentId) {
        setEditingCommentId(null);
        setEditCommentDraft('');
      }
    } catch (err) {
      setCommentError(err && err.message ? err.message : 'Unable to delete comment.');
    } finally {
      setCommentBusy(false);
    }
  };

  const videoId = lesson.contentType === 'video' ? getYouTubeId(lesson.contentUrl) : null;
  const totalItems = allLessons.length;
  const hasLessonLink = lesson.contentType === 'link' && isHttpUrl(lesson.contentUrl);
  const hasResourceUrl = isHttpUrl(lesson.resourceUrl);
  const resourceCount = (videoId ? 1 : 0) + (hasLessonLink ? 1 : 0) + (hasResourceUrl ? 1 : 0);

  const tabCounts = {
    notes: notesLoading ? 0 : notes.length,
    resources: resourceCount,
    discussion: lessonComments.length,
  };

  const prevLocked = safeIndex > 0 && isLessonLocked(allLessons[safeIndex - 1]);
  const nextLocked = safeIndex < totalItems - 1 && isLessonLocked(allLessons[safeIndex + 1]);

  const navButtons = (
    <div className="navBtns">
      <button
        type="button"
        className="secondaryBtn navBtn"
        disabled={safeIndex === 0 || prevLocked}
        onClick={() => selectLesson(safeIndex - 1)}
      >
        <span aria-hidden="true">&larr;</span> Previous
      </button>
      <button
        type="button"
        className="navBtn navBtn--next"
        disabled={safeIndex === totalItems - 1 || nextLocked}
        onClick={() => selectLesson(safeIndex + 1)}
      >
        Next <span aria-hidden="true">&rarr;</span>
      </button>
    </div>
  );

  return (
    <>
    <Navbar />
    <div className='coursePlayer coursePlayer--studio'>
      <div className="playerMain">
        <div className="playerTopbar">
          <Link to="/student" className="backLink">
            <span aria-hidden="true">&larr;</span> Back to my courses
          </Link>
          <p className="courseTitle">{course.title}</p>
        </div>

        {courseCompleted ? (
          <div className="courseComplete" role="status">
            <span className="courseComplete__icon" aria-hidden="true"><IconAward width={20} height={20} /></span>
            <p>Great job! You&apos;ve completed this course. You can find it under Certificates in your dashboard.</p>
          </div>
        ) : null}

        {currentLessonLocked ? (
          <div className="lessonLockedPanel" role="note">
            <span className="lessonLockedPanel__icon" aria-hidden="true"><IconLock width={22} height={22} /></span>
            <div>
              <h2>This lesson is locked</h2>
              <p>{lockReasonFor(lesson)}</p>
            </div>
          </div>
        ) : (
          <>
            {lesson.contentType === 'video' ? (
              <>
                {videoId ? (
                  <>
                    <div className="videoWrap">
                      <iframe
                        key={lesson.id}
                        src={getYouTubeEmbedUrl(lesson.contentUrl)}
                        title={`Lesson video: ${lesson.title}`}
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                        referrerPolicy="strict-origin-when-cross-origin"
                        allowFullScreen
                      />
                    </div>
                    <p className="videoFallback">
                      Video not playing?{" "}
                      <a href={getYouTubeWatchUrl(videoId)} target="_blank" rel="noopener noreferrer">Watch it on YouTube</a>
                    </p>
                  </>
                ) : (
                  <div className="videoWrap noVideo">
                    <span className="videoWrap__icon" aria-hidden="true"><IconVideo width={26} height={26} /></span>
                    <p>No video has been added for this lesson yet.</p>
                  </div>
                )}
              </>
            ) : null}

            {lesson.contentType === 'article' ? (
              <div className="lessonArticle">
                <div className="lessonArticle__label">
                  <span className="lessonArticle__icon" aria-hidden="true"><IconFileText width={16} height={16} /></span>
                  Reading material
                </div>
                {lesson.contentBody ? (
                  <p>{lesson.contentBody}</p>
                ) : (
                  <p>No article content has been added for this lesson yet.</p>
                )}
              </div>
            ) : null}

            {lesson.contentType === 'link' ? (
              <div className="lessonLink">
                <span className="lessonLink__icon" aria-hidden="true"><IconLink width={20} height={20} /></span>
                <div className="lessonLink__body">
                  <p>This lesson opens an external resource.</p>
                  {hasLessonLink ? (
                    <a href={lesson.contentUrl.trim()} target="_blank" rel="noopener noreferrer">
                      Open lesson link <span aria-hidden="true">&rarr;</span>
                      <span className="srOnly"> (opens in a new tab)</span>
                    </a>
                  ) : (
                    <p>No link has been added for this lesson yet.</p>
                  )}
                </div>
              </div>
            ) : null}
          </>
        )}

        <section className="lessonHeading" aria-labelledby="player-lesson-title">
          <div className="lessonHeading__meta">
            <span className="lessonHeading__module">
              <IconLayers width={14} height={14} aria-hidden="true" />
              {lesson.moduleTitle}
            </span>
            {lesson.duration ? (
              <span className="lessonHeading__item">
                <IconClock width={14} height={14} aria-hidden="true" />
                {lesson.duration}
              </span>
            ) : null}
            <span className="lessonHeading__item">Lesson {safeIndex + 1} of {totalItems}</span>
            {isLessonComplete ? (
              <span className="lessonHeading__done">
                <IconCheck width={14} height={14} aria-hidden="true" /> Completed
              </span>
            ) : null}
          </div>
          <h1 id="player-lesson-title" className="lessonTitle">{lesson.title}</h1>
          {lesson.description ? <p className="lessonDescription">{lesson.description}</p> : null}
        </section>

        <div className="playerTabs" role="tablist" aria-label="Lesson workspace">
          {TABS.map((t, index) => {
            const TabIcon = TAB_ICONS[t.id];
            const isActive = activeTab === t.id;
            const count = tabCounts[t.id];
            return (
              <button
                key={t.id}
                type="button"
                role="tab"
                id={`player-tab-${t.id}`}
                aria-selected={isActive}
                aria-controls="player-tabpanel"
                tabIndex={isActive ? 0 : -1}
                className={`playerTab ${isActive ? 'is-active' : ''}`}
                onClick={() => setActiveTab(t.id)}
                onKeyDown={(event) => handleTabKeyDown(event, index)}
              >
                <TabIcon width={16} height={16} aria-hidden="true" />
                <span>{t.label}</span>
                {count > 0 ? <span className="playerTab__count">{count}</span> : null}
              </button>
            );
          })}
        </div>

        <div
          className="tabPanel playerTabPanel"
          id="player-tabpanel"
          role="tabpanel"
          aria-labelledby={`player-tab-${activeTab}`}
        >
          {activeTab === "notes" ? (
            <div className="notesPanel">
              <div className="notesComposer">
                <label className="srOnly" htmlFor="lesson-note-draft">Write a note for this lesson</label>
                <textarea
                  id="lesson-note-draft"
                  className="notesBox"
                  placeholder="Write a note for this lesson..."
                  value={noteDraft}
                  onChange={(e) => setNoteDraft(e.target.value)}
                  disabled={noteBusy}
                />
                <div className="panelActions">
                  <button
                    type="button"
                    onClick={addNote}
                    disabled={noteBusy || !noteDraft.trim()}
                  >
                    {noteBusy ? 'Saving...' : 'Add note'}
                  </button>
                </div>
              </div>
              <p className="hint">Notes are saved to your account and only visible to you.</p>
              {notesError ? <p className="inlineError" role="alert">{notesError}</p> : null}

              <div className="notesListHead">
                <h2>Your notes</h2>
                {!notesLoading && notes.length > 0 ? <span>{notes.length}</span> : null}
              </div>

              {notesLoading ? (
                <p className="panelEmpty">Loading notes...</p>
              ) : notes.length === 0 ? (
                <p className="panelEmpty">No notes for this lesson yet.</p>
              ) : (
                <div className="noteList">
                  {notes.map((note) => (
                    <div className="noteItem" key={note.id}>
                      {editingNoteId === note.id ? (
                        <>
                          <label className="srOnly" htmlFor={`edit-note-${note.id}`}>Edit note</label>
                          <textarea
                            id={`edit-note-${note.id}`}
                            className="notesBox"
                            value={editNoteDraft}
                            onChange={(e) => setEditNoteDraft(e.target.value)}
                            disabled={editNoteBusy}
                          />
                          <div className="panelActions">
                            <button
                              type="button"
                              onClick={saveEditNote}
                              disabled={editNoteBusy || !editNoteDraft.trim()}
                            >
                              {editNoteBusy ? 'Saving...' : 'Save'}
                            </button>
                            <button
                              type="button"
                              className="secondaryBtn"
                              onClick={cancelEditNote}
                              disabled={editNoteBusy}
                            >
                              Cancel
                            </button>
                          </div>
                        </>
                      ) : (
                        <>
                          <div className="commentHead">
                            <span>{formatDate(note.updatedAt || note.createdAt)}</span>
                          </div>
                          <p className="noteContent">{note.content}</p>
                          <div className="panelActions">
                            <button
                              type="button"
                              className="secondaryBtn"
                              onClick={() => startEditNote(note)}
                              disabled={noteBusy}
                            >
                              Edit
                            </button>
                            <button
                              type="button"
                              className="secondaryBtn"
                              onClick={() => removeNote(note.id)}
                              disabled={noteBusy}
                            >
                              Delete
                            </button>
                          </div>
                        </>
                      )}
                    </div>
                  ))}
                </div>
              )}
            </div>
          ) : null}

          {activeTab === "resources" ? (
            <div className="resourceList">
              {videoId ? (
                <a className="resourceLink" href={getYouTubeWatchUrl(videoId)} target="_blank" rel="noopener noreferrer">
                  <span className="resourceLink__icon" aria-hidden="true"><IconVideo width={18} height={18} /></span>
                  <span className="resourceLink__body">
                    <strong>Watch this lesson on YouTube</strong>
                    <span>External video link</span>
                  </span>
                  <IconArrowRight width={16} height={16} aria-hidden="true" />
                </a>
              ) : null}
              {hasLessonLink ? (
                <a className="resourceLink" href={lesson.contentUrl.trim()} target="_blank" rel="noopener noreferrer">
                  <span className="resourceLink__icon" aria-hidden="true"><IconLink width={18} height={18} /></span>
                  <span className="resourceLink__body">
                    <strong>Lesson link</strong>
                    <span>External link</span>
                  </span>
                  <IconArrowRight width={16} height={16} aria-hidden="true" />
                </a>
              ) : null}
              {hasResourceUrl ? (
                <a className="resourceLink" href={lesson.resourceUrl.trim()} target="_blank" rel="noopener noreferrer">
                  <span className="resourceLink__icon" aria-hidden="true"><IconFileText width={18} height={18} /></span>
                  <span className="resourceLink__body">
                    <strong>Lesson resource</strong>
                    <span>Downloadable or external resource</span>
                  </span>
                  <IconArrowRight width={16} height={16} aria-hidden="true" />
                </a>
              ) : null}
              {resourceCount === 0 ? (
                <div className="panelEmpty">
                  <span className="panelEmpty__icon" aria-hidden="true"><IconLink width={20} height={20} /></span>
                  <p>No additional resources for this lesson.</p>
                </div>
              ) : null}
            </div>
          ) : null}

          {activeTab === "discussion" ? (
            <div className="discussion">
              {discussionsError ? (
                <>
                  <p className="inlineError" role="alert">{discussionsError}</p>
                  <button type="button" className="secondaryBtn" onClick={loadDiscussions}>Try again</button>
                </>
              ) : null}
              {lessonComments.length === 0 ? (
                <div className="panelEmpty">
                  <span className="panelEmpty__icon" aria-hidden="true"><IconMessage width={20} height={20} /></span>
                  <p>No comments yet. Start the discussion!</p>
                </div>
              ) : (
                <div className="commentList">
                  {lessonComments.map((comment) => (
                    <div className="comment" key={comment.id}>
                      <div className="commentHead">
                        <strong>{comment.author ? comment.author.name : 'Student'}</strong>
                        <span>{formatDate(comment.createdAt)}</span>
                      </div>
                      {editingCommentId === comment.id ? (
                        <>
                          <label className="srOnly" htmlFor={`edit-comment-${comment.id}`}>Edit comment</label>
                          <textarea
                            id={`edit-comment-${comment.id}`}
                            className="notesBox"
                            value={editCommentDraft}
                            onChange={(e) => setEditCommentDraft(e.target.value)}
                            disabled={editCommentBusy}
                          />
                          <div className="panelActions">
                            <button
                              type="button"
                              onClick={saveEditComment}
                              disabled={editCommentBusy || !editCommentDraft.trim()}
                            >
                              {editCommentBusy ? 'Saving...' : 'Save'}
                            </button>
                            <button
                              type="button"
                              className="secondaryBtn"
                              onClick={cancelEditComment}
                              disabled={editCommentBusy}
                            >
                              Cancel
                            </button>
                          </div>
                        </>
                      ) : (
                        <>
                          <p>{comment.content}</p>
                          {comment.canEdit ? (
                            <div className="panelActions">
                              <button
                                type="button"
                                className="secondaryBtn"
                                onClick={() => startEditComment(comment)}
                                disabled={commentBusy}
                              >
                                Edit
                              </button>
                              <button
                                type="button"
                                className="secondaryBtn"
                                onClick={() => removeComment(comment.id)}
                                disabled={commentBusy}
                              >
                                Delete
                              </button>
                            </div>
                          ) : null}
                        </>
                      )}
                    </div>
                  ))}
                </div>
              )}
              {commentError ? <p className="inlineError" role="alert">{commentError}</p> : null}
              <div className="discussionComposer">
                <label className="srOnly" htmlFor="lesson-comment-draft">Ask a question or share a thought</label>
                <textarea
                  id="lesson-comment-draft"
                  className="notesBox"
                  placeholder="Ask a question or share a thought..."
                  value={commentText}
                  onChange={(e) => setCommentText(e.target.value)}
                  disabled={commentBusy}
                />
                <button
                  type="button"
                  onClick={postComment}
                  disabled={commentBusy || !commentText.trim()}
                >
                  {commentBusy ? 'Posting...' : 'Post comment'}
                </button>
              </div>
            </div>
          ) : null}
        </div>

        <div className="actions playerActions">
          <div className="completionArea">
            {isLessonComplete ? (
              <div className="completionRow">
                <p className="completedBadge"><IconCheck width={15} height={15} aria-hidden="true" /> Completed</p>
                <button
                  type="button"
                  className="secondaryBtn"
                  onClick={() => toggleComplete(false)}
                  disabled={completionBusy}
                >
                  {completionBusy ? 'Updating...' : 'Mark as incomplete'}
                </button>
              </div>
            ) : (
              <button
                type="button"
                className="showAnswerBtn"
                onClick={() => toggleComplete(true)}
                disabled={completionBusy || currentLessonLocked}
              >
                {completionBusy ? 'Saving...' : 'Mark as complete'}
              </button>
            )}
            {currentLessonLocked ? (
              <p className="lockedNotice">
                <IconLock width={14} height={14} aria-hidden="true" />
                {lockReasonFor(lesson)}
              </p>
            ) : null}
            {actionError ? <p className="inlineError" role="alert">{actionError}</p> : null}
          </div>
          {navButtons}
        </div>
      </div>

      <aside className="playerSidebar" aria-label="Course progress and content">
        <section className="learningPath" aria-label="Course progress">
          <div className="learningPath__head">
            <div>
              <p className="learningPath__eyebrow">Course progress</p>
              <p className="progressLabel">{completedCount} of {totalLessons} completed</p>
            </div>
            <strong className="learningPath__percent">{progressPercent}%</strong>
          </div>
          <div
            className="progressTrack"
            role="progressbar"
            aria-label="Course progress"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={progressPercent}
          >
            <div className="progressFill" style={{ width: `${progressWidth}%` }}></div>
          </div>
        </section>

        <section className="roadmap" aria-labelledby="player-roadmap-title">
          <div className="sidebarSectionHead">
            <h2 id="player-roadmap-title">Learning path</h2>
            <span>{modules.length} {modules.length === 1 ? 'module' : 'modules'}</span>
          </div>
          <div className="roadmapTrack">
            {modules.map((module, mi) => {
              const moduleLessons = module.lessons || [];
              const moduleCompleted = moduleLessons.filter(
                (item) => completedLessonIds.includes(item.id),
              ).length;
              const moduleTotal = moduleLessons.length;
              const isDone = moduleTotal > 0 && moduleCompleted === moduleTotal;
              const isStarted = moduleCompleted > 0;

              const firstIncomplete = allLessons.findIndex(
                (item) => item.moduleId === module.id
                  && !completedLessonIds.includes(item.id)
                  && !isLessonLocked(item),
              );
              const firstAvailable = allLessons.findIndex(
                (item) => item.moduleId === module.id && !isLessonLocked(item),
              );
              const jumpToIndex = firstIncomplete !== -1 ? firstIncomplete : firstAvailable;

              return (
                <button
                  type="button"
                  key={module.id || mi}
                  className={`roadmapStep ${isDone ? "done" : isStarted ? "inprogress" : ""}`}
                  disabled={jumpToIndex === -1}
                  onClick={() => jumpToIndex !== -1 && selectLesson(jumpToIndex)}
                  aria-label={`Jump to ${module.title}: ${moduleCompleted} of ${moduleTotal} lessons completed`}
                >
                  <span className="roadmapNode" aria-hidden="true">
                    {isDone ? <IconCheck width={13} height={13} /> : mi + 1}
                  </span>
                  <span className="roadmapInfo">
                    <span className="roadmapTitle">{module.title}</span>
                    <span className="roadmapMeta">{moduleCompleted}/{moduleTotal} completed</span>
                  </span>
                </button>
              );
            })}
          </div>
        </section>

        <section className="playerCurriculum" aria-labelledby="player-curriculum-title">
          <div className="sidebarSectionHead">
            <h2 id="player-curriculum-title">Course content</h2>
            <span>{allLessons.length} {allLessons.length === 1 ? 'lesson' : 'lessons'}</span>
          </div>

          {modules.map((module, mi) => {
            const moduleLessons = module.lessons || [];
            const moduleKey = moduleKeyFor(module, mi);
            const expanded = !collapsedModules.has(moduleKey);
            const moduleCompleted = moduleLessons.filter(
              (item) => completedLessonIds.includes(item.id),
            ).length;
            const moduleTotal = moduleLessons.length;
            const moduleDone = moduleTotal > 0 && moduleCompleted === moduleTotal;
            const triggerId = `player-module-trigger-${mi}`;
            const panelId = `player-module-panel-${mi}`;

            return (
              <div className={`playerModule ${expanded ? 'is-open' : ''}`} key={module.id || mi}>
                <h3 className="playerModule__heading">
                  <button
                    type="button"
                    id={triggerId}
                    className="playerModule__trigger"
                    aria-expanded={expanded}
                    aria-controls={panelId}
                    onClick={() => toggleModule(moduleKey)}
                  >
                    <span className="playerModule__number" aria-hidden="true">{padNumber(mi + 1)}</span>
                    <span className="playerModule__summary">
                      <span className="playerModule__title">{module.title}</span>
                      <span className="playerModule__meta">
                        {moduleDone ? <IconCheck width={12} height={12} aria-hidden="true" /> : null}
                        {moduleTotal > 0 ? `${moduleCompleted}/${moduleTotal} completed` : 'No lessons'}
                        {module.duration ? ` \u00b7 ${module.duration}` : ''}
                      </span>
                    </span>
                    <span className="playerModule__chevron" aria-hidden="true">
                      <IconChevronDown width={16} height={16} />
                    </span>
                  </button>
                </h3>
                <div
                  className="playerModule__panel"
                  id={panelId}
                  role="region"
                  aria-labelledby={triggerId}
                  aria-hidden={!expanded}
                  inert={expanded ? undefined : true}
                >
                  <div className="playerModule__panelInner">
                    {moduleLessons.length === 0 ? (
                      <p className="panelEmpty">No lessons in this module yet.</p>
                    ) : (
                      <ol className="playerLessonList">
                        {moduleLessons.map((item) => {
                          const index = lessonIndexById.get(item.id);
                          if (index === undefined) return null;
                          const isCurrent = index === safeIndex;
                          const complete = completedLessonIds.includes(item.id);
                          const locked = isLessonLocked(item);
                          const LessonIcon = locked
                            ? IconLock
                            : isCurrent
                              ? IconPlay
                              : complete
                                ? IconCheck
                                : lessonIconFor(item.contentType);
                          const stateLabel = locked
                            ? 'Locked'
                            : isCurrent
                              ? 'Current'
                              : complete
                                ? 'Completed'
                                : '';

                          return (
                            <li key={item.id}>
                              <button
                                type="button"
                                className={`playerLesson ${isCurrent ? 'is-current' : ''} ${complete ? 'is-complete' : ''} ${locked ? 'is-locked' : ''}`}
                                aria-current={isCurrent ? 'true' : undefined}
                                aria-disabled={locked ? 'true' : undefined}
                                title={locked ? lockReasonFor(item) : undefined}
                                onClick={() => selectLesson(index)}
                              >
                                <span className="playerLesson__icon" aria-hidden="true">
                                  <LessonIcon width={15} height={15} />
                                </span>
                                <span className="playerLesson__body">
                                  <span className="playerLesson__title">{item.title}</span>
                                  <span className="playerLesson__meta">
                                    <span>Lesson {index + 1}</span>
                                    {item.duration ? <span>{item.duration}</span> : null}
                                    {stateLabel ? (
                                      <span className={`playerLesson__state ${locked ? 'is-locked' : complete ? 'is-complete' : 'is-current'}`}>
                                        {stateLabel}
                                      </span>
                                    ) : null}
                                  </span>
                                </span>
                              </button>
                            </li>
                          );
                        })}
                      </ol>
                    )}
                  </div>
                </div>
              </div>
            );
          })}
        </section>
      </aside>
    </div>
    </>
  )
};

const CoursePlayer = () => {
  const [searchParams] = useSearchParams();
  const courseId = searchParams.get('course');

  if (!courseId) {
    return <LegacyCoursePlayer />;
  }

  return <ApiCoursePlayer courseId={courseId} />;
};

export default CoursePlayer
