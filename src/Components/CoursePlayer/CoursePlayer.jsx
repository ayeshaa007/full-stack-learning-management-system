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

const TABS = [
  { id: "notes", label: "Notes" },
  { id: "resources", label: "Resources" },
  { id: "discussion", label: "Discussion" },
];

const formatDate = (value) => {
  if (!value) return '';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString();
};

const PlayerShell = ({ children }) => (
  <>
    <Navbar />
    <div className='coursePlayer'>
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
      const firstIncomplete = lessons.findIndex((lesson) => !completedIds.includes(lesson.id));
      setActiveIndex(firstIncomplete === -1 ? 0 : firstIncomplete);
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
  const courseCompleted = progress ? progress.status === 'completed' : false;

  const isLessonComplete = lesson ? completedLessonIds.includes(lesson.id) : false;

  if (loading) {
    return (
      <PlayerShell>
        <div className="playerMessage">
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
          <p>{error}</p>
          {isNotEnrolled ? (
            <>
              <p>You need to enroll in this course before you can start learning.</p>
              <Link to={`/courses/${encodeURIComponent(courseId)}`}>
                <button type="button">View course</button>
              </Link>
            </>
          ) : null}
          {isNotFound ? (
            <Link to="/courses"><button type="button">Browse courses</button></Link>
          ) : null}
          {needsSignIn ? (
            <Link to="/login" state={{ role: 'stud' }}><button type="button">Sign in</button></Link>
          ) : null}
          {!isNotEnrolled && !isNotFound && !needsSignIn ? (
            <button type="button" onClick={loadCourse}>Try again</button>
          ) : null}
        </div>
      </PlayerShell>
    );
  }

  if (!course) {
    return (
      <PlayerShell>
        <div className="playerMessage">
          <p>No course selected. Please go back to the course catalog and pick a course.</p>
          <Link to="/courses"><button type="button">Browse courses</button></Link>
        </div>
      </PlayerShell>
    );
  }

  if (allLessons.length === 0 || !lesson) {
    return (
      <PlayerShell>
        <div className="playerMessage">
          <p>This course doesn't have any content yet.</p>
          <Link to="/student"><button type="button">Back to my courses</button></Link>
        </div>
      </PlayerShell>
    );
  }

  const selectLesson = (index) => {
    setActiveIndex(index);
    setActiveTab("notes");
    setActionError('');
    setCommentError('');
    setCommentText('');
    setEditingCommentId(null);
    setEditCommentDraft('');
    if (typeof window !== "undefined") window.scrollTo({ top: 0, behavior: "smooth" });
  };

  const toggleComplete = async (nextCompleted) => {
    if (!token || !lesson || completionBusy) return;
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

  const navButtons = (
    <div className="navBtns">
      <button
        type="button"
        className="secondaryBtn"
        disabled={safeIndex === 0}
        onClick={() => selectLesson(safeIndex - 1)}
      >
        &larr; Previous
      </button>
      <button
        type="button"
        disabled={safeIndex === totalItems - 1}
        onClick={() => selectLesson(safeIndex + 1)}
      >
        Next &rarr;
      </button>
    </div>
  );

  const metaParts = [lesson.moduleTitle];
  if (lesson.duration) metaParts.push(lesson.duration);

  return (
    <>
    <Navbar />
    <div className='coursePlayer'>
      <div className="left">
        <Link to="/student" className="backLink">&larr; Back to my courses</Link>
        <p className="courseTitle">{course.title}</p>

        {courseCompleted ? (
          <div className="courseComplete">
            Great job! You've completed this course. You can find it under Certificates in your dashboard.
          </div>
        ) : null}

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
                <p>No video has been added for this lesson yet.</p>
              </div>
            )}
          </>
        ) : null}

        {lesson.contentType === 'article' ? (
          <div className="lessonArticle">
            {lesson.contentBody ? (
              <p>{lesson.contentBody}</p>
            ) : (
              <p>No article content has been added for this lesson yet.</p>
            )}
          </div>
        ) : null}

        {lesson.contentType === 'link' ? (
          <div className="lessonLink">
            <p>This lesson opens an external resource.</p>
            {isHttpUrl(lesson.contentUrl) ? (
              <a href={lesson.contentUrl.trim()} target="_blank" rel="noopener noreferrer">
                &#128279; Open lesson link
              </a>
            ) : (
              <p>No link has been added for this lesson yet.</p>
            )}
          </div>
        ) : null}

        <h3>{lesson.title}</h3>
        <p className="lessonMeta">{metaParts.join(' • ')}</p>
        {lesson.description ? <p>{lesson.description}</p> : null}

        <ul className="row tabs">
          {TABS.map((t) => (
            <li
              key={t.id}
              className={activeTab === t.id ? "active" : ""}
              tabIndex={0}
              onClick={() => setActiveTab(t.id)}
              onKeyDown={(e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); setActiveTab(t.id); } }}
            >
              {t.label}
            </li>
          ))}
        </ul>

        <div className="tabPanel">
          {activeTab === "notes" ? (
            <div className="notesPanel">
              <textarea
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
              <p className="hint">Notes are saved to your account and only visible to you.</p>
              {notesError ? <p className="inlineError" role="alert">{notesError}</p> : null}
              {notesLoading ? (
                <p>Loading notes...</p>
              ) : notes.length === 0 ? (
                <p>No notes for this lesson yet.</p>
              ) : (
                <div className="noteList">
                  {notes.map((note) => (
                    <div className="noteItem" key={note.id}>
                      {editingNoteId === note.id ? (
                        <>
                          <textarea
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
                          <p className="noteContent">{note.content}</p>
                          <div className="commentHead">
                            <span>{formatDate(note.updatedAt || note.createdAt)}</span>
                          </div>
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
                <a href={getYouTubeWatchUrl(videoId)} target="_blank" rel="noopener noreferrer">&#9654; Watch this lesson on YouTube</a>
              ) : null}
              {lesson.contentType === 'link' && isHttpUrl(lesson.contentUrl) ? (
                <a href={lesson.contentUrl.trim()} target="_blank" rel="noopener noreferrer">&#128279; Lesson link</a>
              ) : null}
              {isHttpUrl(lesson.resourceUrl) ? (
                <a href={lesson.resourceUrl.trim()} target="_blank" rel="noopener noreferrer">&#128206; Lesson resource</a>
              ) : null}
              {!videoId && !isHttpUrl(lesson.resourceUrl)
                && !(lesson.contentType === 'link' && isHttpUrl(lesson.contentUrl)) ? (
                <p>No additional resources for this lesson.</p>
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
                <p>No comments yet. Start the discussion!</p>
              ) : (
                lessonComments.map((comment) => (
                  <div className="comment" key={comment.id}>
                    <div className="commentHead">
                      <strong>{comment.author ? comment.author.name : 'Student'}</strong>
                      <span>{formatDate(comment.createdAt)}</span>
                    </div>
                    {editingCommentId === comment.id ? (
                      <>
                        <textarea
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
                ))
              )}
              {commentError ? <p className="inlineError" role="alert">{commentError}</p> : null}
              <textarea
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
          ) : null}
        </div>

        <div className="actions">
          {isLessonComplete ? (
            <div className="completionRow">
              <p className="completedBadge">&#10003; Completed</p>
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
              disabled={completionBusy}
            >
              {completionBusy ? 'Saving...' : 'Mark as complete'}
            </button>
          )}
          {actionError ? <p className="inlineError" role="alert">{actionError}</p> : null}
          {navButtons}
        </div>
      </div>

      <div className="right">
        <div className="learningPath">
          <h4>Learning path</h4>
          <div className="progressTrack">
            <div className="progressFill" style={{ width: `${progressPercent}%` }}></div>
          </div>
          <p className="progressLabel">{completedCount} of {totalLessons} completed ({progressPercent}%)</p>
        </div>

        <div className="roadmap">
          <h4>Roadmap</h4>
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
                (item) => item.moduleId === module.id && !completedLessonIds.includes(item.id),
              );
              const jumpToIndex = firstIncomplete !== -1
                ? firstIncomplete
                : allLessons.findIndex((item) => item.moduleId === module.id);

              return (
                <div
                  key={module.id || mi}
                  className={`roadmapStep ${isDone ? "done" : isStarted ? "inprogress" : ""}`}
                  onClick={() => jumpToIndex !== -1 && selectLesson(jumpToIndex)}
                >
                  <div className="roadmapNode">{isDone ? "\u2713" : mi + 1}</div>
                  <div className="roadmapInfo">
                    <p className="roadmapTitle">{module.title}</p>
                    <p className="roadmapMeta">{moduleCompleted}/{moduleTotal} completed</p>
                  </div>
                </div>
              );
            })}
          </div>
        </div>

        <h4>Course content</h4>
        {modules.map((module, mi) => (
          <div className="moduleGroup" key={module.id || mi}>
            <p className="moduleGroupHeading">{module.title}</p>
            <ul>
              {(module.lessons || []).map((item) => {
                const index = lessonIndexById.get(item.id);
                const isCurrent = index === safeIndex;
                return (
                  <li
                    key={item.id}
                    className={isCurrent ? 'play' : ''}
                    onClick={() => selectLesson(index)}
                    style={{ cursor: "pointer" }}
                  >
                    {completedLessonIds.includes(item.id) ? '\u2713 ' : ''}
                    {isCurrent ? '\u25B6 ' : ''}
                    {item.title}
                  </li>
                );
              })}
            </ul>
          </div>
        ))}
      </div>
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
