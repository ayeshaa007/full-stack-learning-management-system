import React, { useCallback, useContext, useEffect, useMemo, useState } from 'react';
import './NewCourse.css';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import { AuthContext } from '../../Context/AuthContext';
import { CatalogContext } from '../../Context/CatalogContext';
import { courseApi } from '../../services/courseApi';
import { compressImage } from '../../utils/image';
import { getYouTubeEmbedUrl, getYouTubeId, isHttpUrl } from '../../utils/youtube';

const LEVEL_OPTIONS = ['Beginner', 'Intermediate', 'Advanced'];
const CONTENT_TYPES = [
  { value: 'video', label: 'Video' },
  { value: 'article', label: 'Article' },
  { value: 'link', label: 'Link' },
];

const EMPTY_FORM = {
  title: '',
  categoryId: '',
  level: '',
  description: '',
  thumbnail: '',
  startDate: '',
  priceType: 'free',
  priceDollars: '',
};

const EMPTY_MODULE_FORM = {
  title: '',
  description: '',
  duration: '',
};

const EMPTY_LESSON_FORM = {
  title: '',
  description: '',
  contentType: 'video',
  contentUrl: '',
  contentBody: '',
  resourceUrl: '',
  duration: '',
};

let tempIdCounter = 0;
const makeTempId = () => `temp-${Date.now()}-${++tempIdCounter}`;

const centsToDollars = (cents) => {
  const value = Number(cents) || 0;
  if (value === 0) return '';
  return value % 100 === 0 ? String(value / 100) : (value / 100).toFixed(2);
};

const mapFormFromCourse = (course) => ({
  title: course.title || '',
  categoryId: course.category ? String(course.category.id) : '',
  level: course.level || '',
  description: course.description || '',
  thumbnail: course.thumbnail || '',
  startDate: course.startDate || '',
  priceType: (Number(course.priceCents) || 0) > 0 ? 'paid' : 'free',
  priceDollars: centsToDollars(course.priceCents),
});

const mapLessonFromApi = (lesson) => ({
  key: lesson.id,
  id: lesson.id,
  title: lesson.title || '',
  description: lesson.description || '',
  contentType: lesson.contentType || 'video',
  contentUrl: lesson.contentUrl || '',
  contentBody: lesson.contentBody || '',
  resourceUrl: lesson.resourceUrl || '',
  duration: lesson.duration || '',
  position: lesson.position ?? 0,
});

const mapModuleFromApi = (module) => ({
  key: module.id,
  id: module.id,
  title: module.title || '',
  description: module.description || '',
  duration: module.duration || '',
  position: module.position ?? 0,
  lessons: [...(module.lessons || [])].sort((a, b) => (a.position ?? 0) - (b.position ?? 0)).map(mapLessonFromApi),
});

const mapModulesFromApi = (modules = []) =>
  [...modules].sort((a, b) => (a.position ?? 0) - (b.position ?? 0)).map(mapModuleFromApi);

const validateCore = (form, { forPublish = false } = {}) => {
  const errors = {};

  if (!form.title.trim()) errors.title = 'Course title is required.';
  if (!form.categoryId) errors.categoryId = 'Please select a category.';

  if (form.startDate && !/^\d{4}-\d{2}-\d{2}$/.test(form.startDate)) {
    errors.startDate = 'Use a valid date (YYYY-MM-DD).';
  }

  if (form.priceType === 'paid') {
    const dollars = Number(form.priceDollars);
    if (form.priceDollars === '' || !Number.isFinite(dollars) || dollars < 0) {
      errors.priceDollars = 'Enter a valid non-negative price.';
    } else if (Math.round(dollars * 100) > 100000000) {
      errors.priceDollars = 'The price is too large.';
    }
  }

  if (forPublish) {
    if (!form.description.trim()) errors.description = 'Course description is required before publishing.';
    if (!form.level) errors.level = 'Please select a level before publishing.';
    if (!form.thumbnail.trim()) errors.thumbnail = 'A course thumbnail is required before publishing.';
    if (!form.startDate) errors.startDate = 'Starting date is required before publishing.';
  }

  return errors;
};

const validateModuleForm = (moduleForm) => {
  const errors = {};
  if (!moduleForm.title.trim()) errors.title = 'Module title is required.';
  return errors;
};

const validateLessonForm = (lessonForm) => {
  const errors = {};
  if (!lessonForm.title.trim()) errors.title = 'Lesson title is required.';

  if (lessonForm.contentType === 'video' || lessonForm.contentType === 'link') {
    if (!lessonForm.contentUrl.trim()) {
      errors.contentUrl = lessonForm.contentType === 'video'
        ? 'A video URL is required.'
        : 'A link URL is required.';
    } else if (!isHttpUrl(lessonForm.contentUrl)) {
      errors.contentUrl = 'Enter a full URL starting with http:// or https://.';
    }
  }

  if (lessonForm.contentType === 'article' && !lessonForm.contentBody.trim()) {
    errors.contentBody = 'Article content is required.';
  }

  if (lessonForm.resourceUrl.trim() && !isHttpUrl(lessonForm.resourceUrl)) {
    errors.resourceUrl = 'Enter a full URL starting with http:// or https://.';
  }

  return errors;
};

const lessonToPayload = (lesson) => ({
  title: lesson.title,
  description: lesson.description || null,
  content_type: lesson.contentType,
  content_url: lesson.contentType === 'article' ? null : (lesson.contentUrl || null),
  content_body: lesson.contentType === 'article' ? (lesson.contentBody || null) : null,
  resource_url: lesson.resourceUrl || null,
  duration: lesson.duration || null,
});

const lessonFromForm = (lessonForm) => ({
  title: lessonForm.title.trim(),
  description: lessonForm.description.trim(),
  contentType: lessonForm.contentType,
  contentUrl: lessonForm.contentType === 'article' ? '' : lessonForm.contentUrl.trim(),
  contentBody: lessonForm.contentType === 'article' ? lessonForm.contentBody.trim() : '',
  resourceUrl: lessonForm.resourceUrl.trim(),
  duration: lessonForm.duration.trim(),
});

const CORE_FIELD_MAP = {
  title: 'title',
  description: 'description',
  thumbnail: 'thumbnail',
  category_id: 'categoryId',
  level: 'level',
  start_date: 'startDate',
  price_cents: 'priceDollars',
};

const NewCourse = () => {
  const { courseId } = useParams();
  const isEdit = Boolean(courseId);
  const navigate = useNavigate();
  const location = useLocation();
  const { token } = useContext(AuthContext);
  const {
    categories,
    categoriesLoading,
    categoriesError,
    reloadCategories,
  } = useContext(CatalogContext);

  const [activeIndex, setActiveIndex] = useState(0);
  const [showDiv, setShowDiv] = useState('basics');
  const [form, setForm] = useState(EMPTY_FORM);
  const [status, setStatus] = useState('draft');
  const [modules, setModules] = useState([]);
  const [coreErrors, setCoreErrors] = useState({});
  const [submitError, setSubmitError] = useState('');
  const [successMessage, setSuccessMessage] = useState(() =>
    location.state && typeof location.state.flash === 'string' ? location.state.flash : ''
  );
  const [loading, setLoading] = useState(isEdit);
  const [loadError, setLoadError] = useState('');
  const [saving, setSaving] = useState(false);
  const [contentBusy, setContentBusy] = useState(false);

  // Module draft form
  const [moduleFormOpen, setModuleFormOpen] = useState(false);
  const [moduleForm, setModuleForm] = useState(EMPTY_MODULE_FORM);
  const [editingModuleKey, setEditingModuleKey] = useState(null);
  const [moduleErrors, setModuleErrors] = useState({});
  const [moduleBusy, setModuleBusy] = useState(false);

  // Lesson draft form
  const [lessonFormOpen, setLessonFormOpen] = useState(false);
  const [lessonModuleKey, setLessonModuleKey] = useState(null);
  const [lessonForm, setLessonForm] = useState(EMPTY_LESSON_FORM);
  const [editingLessonKey, setEditingLessonKey] = useState(null);
  const [lessonErrors, setLessonErrors] = useState({});
  const [lessonBusy, setLessonBusy] = useState(false);

  useEffect(() => {
    if (!isEdit) return undefined;

    if (!token) {
      setLoadError('You need to sign in as an instructor to edit this course.');
      setLoading(false);
      return undefined;
    }

    let cancelled = false;
    setLoading(true);
    setLoadError('');

    courseApi
      .getInstructorCourse(token, courseId)
      .then((course) => {
        if (cancelled) return;
        setForm(mapFormFromCourse(course));
        setStatus(course.status);
        setModules(mapModulesFromApi(course.modules));
      })
      .catch((err) => {
        if (cancelled) return;
        setLoadError(err && err.message ? err.message : 'Unable to load this course.');
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [isEdit, courseId, token]);

  const selectedCategory = useMemo(
    () => categories.find((category) => String(category.id) === String(form.categoryId)),
    [categories, form.categoryId]
  );

  const refreshModules = useCallback(async () => {
    const course = await courseApi.getInstructorCourse(token, courseId);
    setModules(mapModulesFromApi(course.modules));
  }, [token, courseId]);

  const showTab = (index, key) => {
    setActiveIndex(index);
    setShowDiv(key);
  };

  const handleCoreChange = (event) => {
    const { name, value } = event.target;
    setForm((prev) => ({ ...prev, [name]: value }));
    setCoreErrors((prev) => ({ ...prev, [name]: '' }));
    setSubmitError('');
    setSuccessMessage('');
  };

  const handleImageChange = async (event) => {
    const input = event.target;
    const file = input.files && input.files[0];
    if (!file) return;

    if (!file.type.startsWith('image/')) {
      setCoreErrors((prev) => ({ ...prev, thumbnail: 'Please choose an image file for the thumbnail.' }));
      input.value = '';
      return;
    }

    try {
      const thumbnail = await compressImage(file);
      if (thumbnail.length > 2500000) {
        setCoreErrors((prev) => ({ ...prev, thumbnail: 'That image is too large. Please choose a smaller image.' }));
        input.value = '';
        return;
      }
      setForm((prev) => ({ ...prev, thumbnail }));
      setCoreErrors((prev) => ({ ...prev, thumbnail: '' }));
    } catch (error) {
      setCoreErrors((prev) => ({
        ...prev,
        thumbnail: error && error.message ? error.message : 'Could not use this image.',
      }));
      input.value = '';
    }
  };

  const buildCorePayload = (targetStatus) => {
    const priceCents = form.priceType === 'paid' ? Math.round(Number(form.priceDollars) * 100) : 0;

    return {
      title: form.title.trim(),
      description: form.description.trim() || null,
      thumbnail: form.thumbnail.trim() || null,
      category_id: Number(form.categoryId),
      level: form.level || null,
      start_date: form.startDate || null,
      price_cents: Number.isFinite(priceCents) && priceCents >= 0 ? priceCents : 0,
      status: targetStatus,
    };
  };

  const collectModulesForCreate = () =>
    modules.map((module) => ({
      title: module.title,
      description: module.description || null,
      duration: module.duration || null,
      lessons: (module.lessons || []).map(lessonToPayload),
    }));

  const mapApiError = (err, { core = false, into = 'submit' } = {}) => {
    const message = err && err.message ? err.message : 'Something went wrong. Please try again.';
    const apiErrors = err && err.errors && typeof err.errors === 'object' ? err.errors : null;

    if (core && apiErrors) {
      const nextCoreErrors = {};
      Object.entries(apiErrors).forEach(([key, value]) => {
        const mapped = CORE_FIELD_MAP[key];
        if (mapped) {
          nextCoreErrors[mapped] = Array.isArray(value) ? value[0] : String(value);
        }
      });
      if (Object.keys(nextCoreErrors).length > 0) {
        setCoreErrors((prev) => ({ ...prev, ...nextCoreErrors }));
      }
    }

    if (into === 'module') {
      const fieldMessage = apiErrors && apiErrors.title
        ? (Array.isArray(apiErrors.title) ? apiErrors.title[0] : apiErrors.title)
        : null;
      setModuleErrors((prev) => ({
        ...prev,
        ...(fieldMessage ? { title: fieldMessage } : {}),
        form: message,
      }));
      return;
    }

    if (into === 'lesson') {
      const nextErrors = {};
      const apiLessonFields = {
        title: 'title',
        content_url: 'contentUrl',
        content_body: 'contentBody',
        resource_url: 'resourceUrl',
      };
      if (apiErrors) {
        Object.entries(apiErrors).forEach(([key, value]) => {
          const mapped = apiLessonFields[key];
          if (mapped) nextErrors[mapped] = Array.isArray(value) ? value[0] : String(value);
        });
      }
      setLessonErrors((prev) => ({ ...prev, ...nextErrors, form: message }));
      return;
    }

    setSubmitError(message);
  };

  const saveCourse = async (targetStatus, asCreate) => {
    if (saving) return;

    const errors = validateCore(form, { forPublish: targetStatus === 'published' });
    if (targetStatus === 'published') {
      if (modules.length === 0) {
        errors.modules = 'Add at least one module before publishing.';
      } else if (modules.some((module) => !module.lessons || module.lessons.length === 0)) {
        errors.modules = 'Every module needs at least one lesson before publishing.';
      }
    }

    setCoreErrors(errors);
    setSubmitError('');
    setSuccessMessage('');

    if (Object.keys(errors).length > 0) {
      setSubmitError(
        errors.modules
          || 'Please fix the highlighted fields before saving.'
      );
      return;
    }

    setSaving(true);
    try {
      if (asCreate) {
        const payload = {
          ...buildCorePayload(targetStatus),
          modules: collectModulesForCreate(),
        };
        const created = await courseApi.createInstructorCourse(token, payload);
        navigate(`/instructor/courses/${created.id}/edit`, {
          replace: true,
          state: {
            flash: targetStatus === 'published'
              ? 'Course published successfully.'
              : 'Draft course saved.',
          },
        });
      } else {
        const updated = await courseApi.updateInstructorCourse(token, courseId, buildCorePayload(targetStatus));
        setStatus(updated.status);
        if (updated.modules) {
          setModules(mapModulesFromApi(updated.modules));
        }
        setSuccessMessage(
          targetStatus === 'published'
            ? 'Course published successfully.'
            : (updated.status === 'draft' && status === 'published'
              ? 'Course unpublished and saved as a draft.'
              : 'Course saved successfully.')
        );
      }
    } catch (err) {
      mapApiError(err, { core: true });
    } finally {
      setSaving(false);
    }
  };

  // ----- Module and lesson handlers -----

  const openNewModule = () => {
    setEditingModuleKey(null);
    setModuleForm(EMPTY_MODULE_FORM);
    setModuleErrors({});
    setModuleFormOpen(true);
    setLessonFormOpen(false);
  };

  const openEditModule = (module) => {
    setEditingModuleKey(module.key);
    setModuleForm({
      title: module.title || '',
      description: module.description || '',
      duration: module.duration || '',
    });
    setModuleErrors({});
    setModuleFormOpen(true);
    setLessonFormOpen(false);
  };

  const closeModuleForm = () => {
    setModuleFormOpen(false);
    setEditingModuleKey(null);
    setModuleForm(EMPTY_MODULE_FORM);
    setModuleErrors({});
  };

  const handleModuleFormChange = (event) => {
    const { name, value } = event.target;
    setModuleForm((prev) => ({ ...prev, [name]: value }));
    setModuleErrors((prev) => ({ ...prev, [name]: '', form: '' }));
  };

  const saveModule = async () => {
    if (moduleBusy) return;
    const errors = validateModuleForm(moduleForm);
    setModuleErrors(errors);
    if (Object.keys(errors).length > 0) return;

    const payload = {
      title: moduleForm.title.trim(),
      description: moduleForm.description.trim() || null,
      duration: moduleForm.duration.trim() || null,
    };

    if (!isEdit) {
      if (editingModuleKey) {
        setModules((prev) => prev.map((module) =>
          module.key === editingModuleKey
            ? { ...module, ...payload, description: payload.description || '', duration: payload.duration || '' }
            : module
        ));
      } else {
        setModules((prev) => [
          ...prev,
          {
            key: makeTempId(),
            title: payload.title,
            description: payload.description || '',
            duration: payload.duration || '',
            lessons: [],
          },
        ]);
      }
      closeModuleForm();
      return;
    }

    setModuleBusy(true);
    setContentBusy(true);
    setModuleErrors({});
    try {
      if (editingModuleKey) {
        const existing = modules.find((module) => module.key === editingModuleKey);
        if (!existing || !existing.id) throw new Error('Module not found.');
        const updated = await courseApi.updateModule(token, courseId, existing.id, payload);
        const mapped = mapModuleFromApi(updated);
        setModules((prev) => prev.map((module) => (module.key === editingModuleKey ? mapped : module)));
      } else {
        const created = await courseApi.createModule(token, courseId, payload);
        const mapped = mapModuleFromApi(created);
        setModules((prev) => [...prev, mapped]);
      }
      closeModuleForm();
    } catch (err) {
      mapApiError(err, { into: 'module' });
    } finally {
      setModuleBusy(false);
      setContentBusy(false);
    }
  };

  const deleteModule = async (module) => {
    if (contentBusy) return;
    if (!window.confirm(`Delete module "${module.title}" and all of its lessons?`)) return;

    if (!isEdit) {
      setModules((prev) => prev.filter((item) => item.key !== module.key));
      if (lessonModuleKey === module.key) setLessonFormOpen(false);
      return;
    }

    setContentBusy(true);
    setSubmitError('');
    try {
      await courseApi.deleteModule(token, courseId, module.id);
      await refreshModules();
      if (lessonModuleKey === module.key) setLessonFormOpen(false);
    } catch (err) {
      mapApiError(err);
    } finally {
      setContentBusy(false);
    }
  };

  const moveModule = async (index, direction) => {
    if (contentBusy) return;
    const targetIndex = index + direction;
    if (targetIndex < 0 || targetIndex >= modules.length) return;

    const next = [...modules];
    [next[index], next[targetIndex]] = [next[targetIndex], next[index]];

    if (!isEdit) {
      setModules(next);
      return;
    }

    setContentBusy(true);
    setSubmitError('');
    try {
      const reordered = await courseApi.reorderModules(token, courseId, next.map((module) => module.id));
      setModules(mapModulesFromApi(reordered));
    } catch (err) {
      mapApiError(err);
    } finally {
      setContentBusy(false);
    }
  };

  const openNewLesson = (module) => {
    setLessonModuleKey(module.key);
    setEditingLessonKey(null);
    setLessonForm(EMPTY_LESSON_FORM);
    setLessonErrors({});
    setLessonFormOpen(true);
  };

  const openEditLesson = (module, lesson) => {
    setLessonModuleKey(module.key);
    setEditingLessonKey(lesson.key);
    setLessonForm({
      title: lesson.title || '',
      description: lesson.description || '',
      contentType: lesson.contentType || 'video',
      contentUrl: lesson.contentUrl || '',
      contentBody: lesson.contentBody || '',
      resourceUrl: lesson.resourceUrl || '',
      duration: lesson.duration || '',
    });
    setLessonErrors({});
    setLessonFormOpen(true);
  };

  const closeLessonForm = () => {
    setLessonFormOpen(false);
    setLessonModuleKey(null);
    setEditingLessonKey(null);
    setLessonForm(EMPTY_LESSON_FORM);
    setLessonErrors({});
  };

  const handleLessonFormChange = (event) => {
    const { name, value } = event.target;
    setLessonForm((prev) => ({ ...prev, [name]: value }));
    setLessonErrors((prev) => ({ ...prev, [name]: '', form: '' }));
  };

  const saveLesson = async (moduleKey) => {
    if (lessonBusy) return;
    const errors = validateLessonForm(lessonForm);
    setLessonErrors(errors);
    if (Object.keys(errors).length > 0) return;

    const module = modules.find((item) => item.key === moduleKey);
    if (!module) {
      setLessonErrors({ form: 'Module not found.' });
      return;
    }

    const payload = lessonToPayload(lessonForm);
    const normalized = lessonFromForm(lessonForm);

    if (!isEdit) {
      if (editingLessonKey) {
        setModules((prev) => prev.map((item) => {
          if (item.key !== moduleKey) return item;
          return {
            ...item,
            lessons: (item.lessons || []).map((lesson) =>
              lesson.key === editingLessonKey ? { ...lesson, ...normalized } : lesson
            ),
          };
        }));
      } else {
        setModules((prev) => prev.map((item) => {
          if (item.key !== moduleKey) return item;
          return {
            ...item,
            lessons: [...(item.lessons || []), { key: makeTempId(), ...normalized }],
          };
        }));
      }
      closeLessonForm();
      return;
    }

    if (!module.id) {
      setLessonErrors({ form: 'Save the module before adding lessons.' });
      return;
    }

    setLessonBusy(true);
    setContentBusy(true);
    setLessonErrors({});
    try {
      if (editingLessonKey) {
        const existing = (module.lessons || []).find((lesson) => lesson.key === editingLessonKey);
        if (!existing || !existing.id) throw new Error('Lesson not found.');
        const updated = await courseApi.updateLesson(token, courseId, module.id, existing.id, payload);
        const mapped = mapLessonFromApi(updated);
        setModules((prev) => prev.map((item) => {
          if (item.key !== moduleKey) return item;
          return {
            ...item,
            lessons: (item.lessons || []).map((lesson) =>
              lesson.key === editingLessonKey ? mapped : lesson
            ),
          };
        }));
      } else {
        const created = await courseApi.createLesson(token, courseId, module.id, payload);
        const mapped = mapLessonFromApi(created);
        setModules((prev) => prev.map((item) => {
          if (item.key !== moduleKey) return item;
          return { ...item, lessons: [...(item.lessons || []), mapped] };
        }));
      }
      closeLessonForm();
    } catch (err) {
      mapApiError(err, { into: 'lesson' });
    } finally {
      setLessonBusy(false);
      setContentBusy(false);
    }
  };

  const deleteLesson = async (module, lesson) => {
    if (contentBusy) return;
    if (!window.confirm(`Delete lesson "${lesson.title}"?`)) return;

    if (!isEdit) {
      setModules((prev) => prev.map((item) => {
        if (item.key !== module.key) return item;
        return { ...item, lessons: (item.lessons || []).filter((entry) => entry.key !== lesson.key) };
      }));
      if (editingLessonKey === lesson.key) closeLessonForm();
      return;
    }

    setContentBusy(true);
    setSubmitError('');
    try {
      await courseApi.deleteLesson(token, courseId, module.id, lesson.id);
      await refreshModules();
      if (editingLessonKey === lesson.key) closeLessonForm();
    } catch (err) {
      mapApiError(err);
    } finally {
      setContentBusy(false);
    }
  };

  const moveLesson = async (module, index, direction) => {
    if (contentBusy) return;
    const targetIndex = index + direction;
    const lessons = module.lessons || [];
    if (targetIndex < 0 || targetIndex >= lessons.length) return;

    const nextLessons = [...lessons];
    [nextLessons[index], nextLessons[targetIndex]] = [nextLessons[targetIndex], nextLessons[index]];

    if (!isEdit) {
      setModules((prev) => prev.map((item) =>
        item.key === module.key ? { ...item, lessons: nextLessons } : item
      ));
      return;
    }

    setContentBusy(true);
    setSubmitError('');
    try {
      const reordered = await courseApi.reorderLessons(
        token,
        courseId,
        module.id,
        nextLessons.map((lesson) => lesson.id)
      );
      setModules((prev) => prev.map((item) => {
        if (item.key !== module.key) return item;
        return { ...item, lessons: reordered.map(mapLessonFromApi) };
      }));
    } catch (err) {
      mapApiError(err);
    } finally {
      setContentBusy(false);
    }
  };

  if (isEdit && loading) {
    return (
      <div className='newCourse'>
        <div className="right">
          <h3>Edit course</h3>
          <p className="formMessage">Loading course...</p>
        </div>
      </div>
    );
  }

  if (isEdit && loadError) {
    return (
      <div className='newCourse'>
        <div className="right">
          <h3>Edit course</h3>
          <div className="formMessage error">
            <p>{loadError}</p>
            <Link to="/instructor">Back to instructor dashboard</Link>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className='newCourse'>

      <div className="right">
        <div className="newCourseHead">
          <h3>{isEdit ? 'Edit course' : 'Create a new course'}</h3>
          {isEdit ? (
            <Link to="/instructor" className="backLink">Back to dashboard</Link>
          ) : null}
        </div>

        {isEdit ? (
          <p className="courseStatus">
            Status: <b>{status === 'published' ? 'Published' : 'Draft'}</b>
          </p>
        ) : null}

        <ul className='header'>
          <li className={activeIndex === 0 ? "active" : ""} onClick={() => showTab(0, "basics")}>Basics</li>
          <li className={activeIndex === 1 ? "active" : ""} onClick={() => showTab(1, "curriculum")}>Curriculum</li>
          <li className={activeIndex === 2 ? "active" : ""} onClick={() => showTab(2, "pricing")}>Pricing</li>
          <li className={activeIndex === 3 ? "active" : ""} onClick={() => showTab(3, "publish")}>Publish</li>
        </ul>

        {successMessage ? <p className="formMessage success">{successMessage}</p> : null}
        {submitError ? <p className="formMessage error">{submitError}</p> : null}

        {showDiv === "basics" ? (
          <div className="headerItem">
            <div className="item">
              <label>Course title *</label>
              <input type="text" placeholder='e.g. Complete Web Development Bootcamp' name='title' value={form.title} onChange={handleCoreChange} required />
              {coreErrors.title ? <span className="fieldError">{coreErrors.title}</span> : null}
            </div>
            <div className="item">
              <label>Category *</label>
              <select name='categoryId' value={form.categoryId} onChange={handleCoreChange} required disabled={categoriesLoading}>
                <option value="" disabled>
                  {categoriesLoading ? 'Loading categories...' : 'Select a category'}
                </option>
                {categories.map((category) => (
                  <option key={category.id} value={String(category.id)}>
                    {category.name}
                  </option>
                ))}
              </select>
              {categoriesError ? (
                <span className="fieldError">
                  {categoriesError}{' '}
                  <button type="button" className="inlineLinkBtn" onClick={reloadCategories}>Try again</button>
                </span>
              ) : null}
              {!categoriesLoading && !categoriesError && categories.length === 0 ? (
                <span className="fieldError">No categories are available yet.</span>
              ) : null}
              {coreErrors.categoryId ? <span className="fieldError">{coreErrors.categoryId}</span> : null}
            </div>
            <div className="item">
              <label>Level *</label>
              <select name='level' value={form.level} onChange={handleCoreChange} required>
                <option value="" disabled>Select a level</option>
                {LEVEL_OPTIONS.map((level) => (
                  <option key={level} value={level}>{level}</option>
                ))}
              </select>
              {coreErrors.level ? <span className="fieldError">{coreErrors.level}</span> : null}
            </div>
            <div className="item">
              <label>Description *</label>
              <textarea placeholder='What will students learn.' name='description' value={form.description} onChange={handleCoreChange} required />
              {coreErrors.description ? <span className="fieldError">{coreErrors.description}</span> : null}
            </div>
            <div className="item">
              <label>Thumbnail *</label>
              <input type="file" accept="image/*" name='thumbnail' onChange={handleImageChange} />
              {form.thumbnail ? (
                <img
                  src={form.thumbnail}
                  alt="Thumbnail preview"
                  style={{ width: "160px", height: "auto", borderRadius: "10px", marginTop: "8px" }}
                />
              ) : null}
              {coreErrors.thumbnail ? <span className="fieldError">{coreErrors.thumbnail}</span> : null}
            </div>
            <div className="item">
              <label>Starting date *</label>
              <input type="date" name='startDate' value={form.startDate} onChange={handleCoreChange} required />
              {coreErrors.startDate ? <span className="fieldError">{coreErrors.startDate}</span> : null}
            </div>
            {isEdit ? (
              <button type="button" onClick={() => saveCourse(status, false)} disabled={saving}>
                {saving ? 'Saving...' : 'Save changes'}
              </button>
            ) : (
              <p className="hint">Your course is saved from the Publish tab.</p>
            )}
          </div>
        ) : null}

        {showDiv === "curriculum" ? (
          <div className="headerItem">
            <div className="row">
              <h4>Course Modules</h4>
              <span
                onClick={() => {
                  if (moduleFormOpen) closeModuleForm();
                  else openNewModule();
                }}
              >
                {moduleFormOpen ? "- Close" : "+ Add module"}
              </span>
            </div>

            {moduleFormOpen ? (
              <div className="addmodule">
                <h4>{editingModuleKey ? 'Edit Module' : 'New Module'}</h4>
                <div className="item">
                  <label>Module title *</label>
                  <input type="text" name='title' value={moduleForm.title} onChange={handleModuleFormChange} required />
                  {moduleErrors.title ? <span className="fieldError">{moduleErrors.title}</span> : null}
                </div>
                <div className="item">
                  <label>Duration</label>
                  <input type="text" name='duration' value={moduleForm.duration} onChange={handleModuleFormChange} placeholder='e.g. 30 min' />
                </div>
                <div className="item">
                  <label>Description</label>
                  <input type="text" name='description' value={moduleForm.description} onChange={handleModuleFormChange} />
                </div>
                {moduleErrors.form ? <span className="fieldError">{moduleErrors.form}</span> : null}
                <div className="row">
                  <button type="button" onClick={saveModule} disabled={moduleBusy}>
                    {moduleBusy ? 'Saving...' : (editingModuleKey ? 'Update Module' : 'Save Module')}
                  </button>
                  <button type="button" className="secondaryBtn" onClick={closeModuleForm} disabled={moduleBusy}>
                    Cancel
                  </button>
                </div>
              </div>
            ) : null}

            <div className="modules">
              {modules.length === 0 ? (
                <p className="hint">No modules added yet. Click "+ Add module" to start building the curriculum.</p>
              ) : null}
              {modules.map((module, index) => (
                <div className="module_item" key={module.key}>
                  <div className="head">
                    <div>
                      <h4>{module.title}</h4>
                      {module.description ? <p>{module.description}</p> : null}
                    </div>
                    <div className="moduleMeta">
                      <p>{module.duration}</p>
                      <div className="managementActions">
                        <button
                          type="button"
                          className="iconBtn"
                          title="Move module up"
                          disabled={contentBusy || index === 0}
                          onClick={() => moveModule(index, -1)}
                        >
                          &#9650;
                        </button>
                        <button
                          type="button"
                          className="iconBtn"
                          title="Move module down"
                          disabled={contentBusy || index === modules.length - 1}
                          onClick={() => moveModule(index, 1)}
                        >
                          &#9660;
                        </button>
                        <button type="button" className="textBtn" disabled={contentBusy} onClick={() => openEditModule(module)}>
                          Edit
                        </button>
                        <button type="button" className="textBtn danger" disabled={contentBusy} onClick={() => deleteModule(module)}>
                          Delete
                        </button>
                      </div>
                    </div>
                  </div>

                  <div className="list">
                    {(module.lessons || []).length > 0 ? (
                      <div className="lessons">
                        {(module.lessons || []).map((lesson, lessonIndex) => (
                          <div className="item lessonRow" key={lesson.key}>
                            <div>
                              <h4>{lesson.title}</h4>
                              <p>
                                {lesson.duration}
                                {lesson.duration && lesson.contentType ? " \u2022 " : ""}
                                {lesson.contentType === 'video' ? '\u25B6 Video' : lesson.contentType === 'article' ? 'Article' : 'Link'}
                              </p>
                            </div>
                            <div className="managementActions">
                              <button
                                type="button"
                                className="iconBtn"
                                title="Move lesson up"
                                disabled={contentBusy || lessonIndex === 0}
                                onClick={() => moveLesson(module, lessonIndex, -1)}
                              >
                                &#9650;
                              </button>
                              <button
                                type="button"
                                className="iconBtn"
                                title="Move lesson down"
                                disabled={contentBusy || lessonIndex === (module.lessons || []).length - 1}
                                onClick={() => moveLesson(module, lessonIndex, 1)}
                              >
                                &#9660;
                              </button>
                              <button type="button" className="textBtn" disabled={contentBusy} onClick={() => openEditLesson(module, lesson)}>
                                Edit
                              </button>
                              <button type="button" className="textBtn danger" disabled={contentBusy} onClick={() => deleteLesson(module, lesson)}>
                                Delete
                              </button>
                            </div>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <p className="hint">No lessons in this module yet.</p>
                    )}
                  </div>

                  <div className="btns">
                    <span onClick={() => openNewLesson(module)}>+ Add lesson</span>
                  </div>

                  {lessonFormOpen && lessonModuleKey === module.key ? (
                    <div className="addLesson">
                      <h4>{editingLessonKey ? 'Edit Lesson' : 'New Lesson'}</h4>
                      <div className="item">
                        <label>Lesson title *</label>
                        <input type="text" name='title' value={lessonForm.title} onChange={handleLessonFormChange} required />
                        {lessonErrors.title ? <span className="fieldError">{lessonErrors.title}</span> : null}
                      </div>
                      <div className="item">
                        <label>Content type *</label>
                        <select name='contentType' value={lessonForm.contentType} onChange={handleLessonFormChange}>
                          {CONTENT_TYPES.map((type) => (
                            <option key={type.value} value={type.value}>{type.label}</option>
                          ))}
                        </select>
                        {lessonErrors.contentType ? <span className="fieldError">{lessonErrors.contentType}</span> : null}
                      </div>
                      <div className="item">
                        <label>Duration</label>
                        <input type="text" name='duration' value={lessonForm.duration} onChange={handleLessonFormChange} placeholder='e.g. 10 min' />
                      </div>
                      <div className="item">
                        <label>Description</label>
                        <input type="text" name='description' value={lessonForm.description} onChange={handleLessonFormChange} />
                      </div>

                      {lessonForm.contentType === 'video' || lessonForm.contentType === 'link' ? (
                        <div className="item">
                          <label>{lessonForm.contentType === 'video' ? 'Video URL *' : 'Link URL *'}</label>
                          <input
                            type="text"
                            inputMode="url"
                            name='contentUrl'
                            placeholder={lessonForm.contentType === 'video'
                              ? 'https://www.youtube.com/watch?v=...'
                              : 'https://example.com/resource'}
                            value={lessonForm.contentUrl}
                            onChange={handleLessonFormChange}
                            required
                          />
                          {lessonErrors.contentUrl ? <span className="fieldError">{lessonErrors.contentUrl}</span> : null}
                          {lessonForm.contentType === 'video' && lessonForm.contentUrl.trim() !== "" ? (
                            getYouTubeId(lessonForm.contentUrl) ? (
                              <div className="videoPreview">
                                <iframe
                                  src={getYouTubeEmbedUrl(lessonForm.contentUrl)}
                                  title="Lesson video preview"
                                  allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                  referrerPolicy="strict-origin-when-cross-origin"
                                  allowFullScreen
                                />
                              </div>
                            ) : !isHttpUrl(lessonForm.contentUrl) ? (
                              <p className="hint error">Enter a full URL starting with http:// or https://.</p>
                            ) : null
                          ) : null}
                        </div>
                      ) : null}

                      {lessonForm.contentType === 'article' ? (
                        <div className="item">
                          <label>Article content *</label>
                          <textarea
                            name='contentBody'
                            value={lessonForm.contentBody}
                            onChange={handleLessonFormChange}
                            placeholder='Write the lesson content here.'
                            rows={6}
                            required
                          />
                          {lessonErrors.contentBody ? <span className="fieldError">{lessonErrors.contentBody}</span> : null}
                        </div>
                      ) : null}

                      <div className="item">
                        <label>Resource link (optional)</label>
                        <input
                          type="text"
                          inputMode="url"
                          name='resourceUrl'
                          placeholder='https://example.com/slides.pdf'
                          value={lessonForm.resourceUrl}
                          onChange={handleLessonFormChange}
                        />
                        {lessonErrors.resourceUrl ? <span className="fieldError">{lessonErrors.resourceUrl}</span> : null}
                      </div>
                      {lessonErrors.form ? <span className="fieldError">{lessonErrors.form}</span> : null}
                      <div className="row">
                        <button type="button" onClick={() => saveLesson(module.key)} disabled={lessonBusy}>
                          {lessonBusy ? 'Saving...' : (editingLessonKey ? 'Update Lesson' : 'Save Lesson')}
                        </button>
                        <button type="button" className="secondaryBtn" onClick={closeLessonForm} disabled={lessonBusy}>
                          Cancel
                        </button>
                      </div>
                    </div>
                  ) : null}
                </div>
              ))}
            </div>
            {coreErrors.modules ? <span className="fieldError">{coreErrors.modules}</span> : null}
          </div>
        ) : null}

        {showDiv === "pricing" ? (
          <div className="headerItem">
            <div className="item">
              <label>Price (USD) {form.priceType === "paid" ? "*" : ""}</label>
              <input
                type="text"
                inputMode="decimal"
                placeholder='e.g. 3.9'
                name='priceDollars'
                value={form.priceDollars}
                onChange={handleCoreChange}
                disabled={form.priceType === 'free'}
              />
              {coreErrors.priceDollars ? <span className="fieldError">{coreErrors.priceDollars}</span> : null}
            </div>
            <div className="item">
              <label>Type *</label>
              <select name='priceType' value={form.priceType} onChange={handleCoreChange}>
                <option value='free'>Free</option>
                <option value='paid'>Paid</option>
              </select>
            </div>
            {isEdit ? (
              <button type="button" onClick={() => saveCourse(status, false)} disabled={saving}>
                {saving ? 'Saving...' : 'Save changes'}
              </button>
            ) : null}
          </div>
        ) : null}

        {showDiv === "publish" ? (
          <div className="publishItem">
            <h3>{form.title || 'Untitled course'}</h3>
            <p>{selectedCategory ? selectedCategory.name : 'No category selected'}</p>
            <p>{form.level}</p>
            <p>{form.description}</p>
            <p>{modules.length} {modules.length === 1 ? 'Module' : 'Modules'}</p>
            <h4>
              {form.priceType === "paid" && Number(form.priceDollars) > 0
                ? `$${Number(form.priceDollars).toFixed(2)}`
                : "Free"}
            </h4>
            {coreErrors.modules ? <span className="fieldError">{coreErrors.modules}</span> : null}

            {isEdit && status === 'published' ? (
              <div className="publishActions">
                <button type="button" onClick={() => saveCourse('published', false)} disabled={saving}>
                  {saving ? 'Saving...' : 'Update published course'}
                </button>
                <button type="button" className="secondaryBtn" onClick={() => saveCourse('draft', false)} disabled={saving}>
                  Unpublish to draft
                </button>
              </div>
            ) : (
              <div className="publishActions">
                <button type="button" className="secondaryBtn" onClick={() => saveCourse('draft', !isEdit)} disabled={saving}>
                  {saving ? 'Saving...' : 'Save draft'}
                </button>
                <button type="button" onClick={() => saveCourse('published', !isEdit)} disabled={saving}>
                  {saving ? 'Saving...' : (isEdit ? 'Publish course' : 'Publish course')}
                </button>
              </div>
            )}
            <p className="hint">
              Publishing requires a description, thumbnail, level, starting date, and at least one lesson in every module.
            </p>
          </div>
        ) : null}
      </div>
    </div>
  );
};

export default NewCourse;
