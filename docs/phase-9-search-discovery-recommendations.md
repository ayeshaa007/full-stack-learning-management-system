# Phase 9 — Search, Discovery & Recommendations

Phase 9 adds API-backed **course discovery** and **recommendations** on top of the completed Phases 1–8 LMS API and React app. It extends the existing public catalog with broader search, filters, sorting and suggestions, adds related courses to the public course detail API/UI, and adds an authenticated student recommendations API/UI driven only by persisted enrollments and lesson completions. No tables, rows, endpoints, roles or earlier flows were removed or migrated, no database reset/seed/truncation was used, and no commit, push or deployment was performed.

---

## Backend schema and indexes

**No migration was added in Phase 9.** The existing schema and indexes already support discovery:

- `courses` has indexes on `(status, published_at)`, `(category_id, status)`, `(instructor_id, status)`, `price_cents` and `rating_average` (`courses_status_published_at_index`, `courses_category_id_status_index`, `courses_instructor_id_status_index`, `courses_price_cents_index`, `courses_rating_average_index`).
- `enrollments` has `enrollments_course_id_status_index` and the unique `(user_id, course_id)` index, used for real enrollment/popularity counts and student activity.
- `lesson_completions`, `categories`, `users` and existing course review columns support the remaining joins, filters and aggregates.

Local MySQL verification (no mutations): all 26 existing migrations remain applied, the clean data counts are unchanged (`categories=6`; `courses`, `users`, `enrollments`, `lessons` and `course_reviews` are all `0`), and the existing discovery-related indexes above are present.

---

## Backend architecture

- **Discovery service**: `App\Services\CourseDiscoveryService` centralizes all Phase 9 queries:
  - `basePublishedQuery()` starts from published courses only, eager loads `category` and `instructor`, and eager-loads real `modules_count`/`lessons_count` to avoid N+1 queries.
  - `applyCatalogFilters()` adds search across title, description, instructor name and category name/slug, plus category/level/price/free-paid/min-rating filters.
  - `applyCatalogSort()` supports `relevance`, `newest`, `latest`, `oldest`, `rating`, `popularity`, `price_asc`, `price_desc`, `title_asc` and `title_desc`. With a search term and no explicit sort, relevance is used; without a search term, the existing newest-first default remains.
  - `suggestions()` returns actual published course titles/categories matching the query; categories require at least one published course.
  - `relatedCourses()` ranks other published courses by shared category, shared level then shared instructor, followed by real rating, review count, publication date and ID.
  - `recommendations()` derives preferences only from the signed-in student's own enrollments and lesson completions, excluding already-enrolled courses.
- **Validation**: Form Requests enforce `price_type` (`free|paid`), `min_rating` (`0–5`), `search` max 255, `sort` allow-list, `per_page` (`1–50`), suggestion `q` max 100 with `limit` (`1–10`), related/recommendation `limit` (`1–12`) and existing min/max price validation.
- **Routes** (`lms-api/routes/api.php`):
  - Public: `GET /api/v1/search/suggestions?q=&limit=`
  - Public: `GET /api/v1/courses?search=&category=&categories[]=&level=&levels[]=&min_price=&max_price=&price_type=&min_rating=&sort=&per_page=&page=`
  - Public: `GET /api/v1/courses/{course}/related?limit=` (draft/unknown courses return `404`)
  - Student-only (`auth:sanctum` + `account.active` + `role:student`): `GET /api/v1/student/recommendations?limit=`
- **Resources**: `App\Http\Resources\MatchedCourseResource` wraps the existing `CourseResource` payload and adds optional `matchReasons` only when real reasons exist. Public discovery never exposes student emails, names, enrollment rows or private metrics; `CourseResource` remains unchanged.

### Discovery and ranking rules

| Feature | Rule |
| --- | --- |
| Search matching | Case-insensitive SQL `LIKE` across `courses.title`, `courses.description`, instructor `users.name`, and category `name`/`slug`; draft courses are always excluded. |
| Relevance sort | Exact title, title prefix, title contains, description contains, instructor match, category match, then real rating/publication date/ID. |
| Filters | Category/categories by slug, single/multiple levels, min/max price in integer cents, `price_type=free` (`0`) or `paid` (`>0`), and `min_rating` (`>0` requires persisted reviews so unreviewed courses are not treated as high-rated). |
| Popularity sort | Real persisted enrollment count (`enrollments_count`), then rating, publication date and ID. |
| Suggestions | Published courses whose title/instructor/category matches, plus categories with published courses matching by name/slug. Response items are `{type, label, value, courseId?}` for courses and `{type, label, value, slug?}` for categories. Blank queries return an empty list. |
| Related courses | Excludes the source course; requires published courses; ranks shared category, shared level, shared instructor, then real rating/reviews/publication. `matchReasons` can contain `sameCategory`, `sameLevel`, `sameInstructor`; unrelated fallback candidates omit the field. |
| Personalized recommendations | Uses the student's own enrollment records; each enrollment contributes `1 + min(completed lessons, 10)` weight to preferred categories, levels and instructors. Candidates exclude already-enrolled courses and rank by preferred category/level/instructor order, then real rating/reviews/popularity/publication. Signals report `enrolledCourses`, `completedLessons`, `preferredCategories` and `preferredLevels`. |
| Insufficient activity fallback | With no enrollments, returns `personalized=false`, `strategy=popular`, real general popularity/rating-ordered published courses, and real reasons `popular`/`topRated` where applicable. If the student has enrollments but no other published course is available, returns `personalized=false`, `strategy=no_unenrolled_courses` with an empty list. |

---

## Frontend integration

- **API client**: `src/services/courseApi.js` adds `getSearchSuggestions`, `getRelatedCourses` and `getStudentRecommendations` using the existing `apiClient` and bearer-token pattern.
- **Catalog state**: `src/Context/CatalogProvider.jsx` adds a 300 ms search debounce, abortable suggestion requests, `minRating` and `free|paid` `price_type`/price range query parameters, `relevance|newest|rating|popularity` sorting, clear-filter support and request cancellation. Existing catalog responses and category loading remain intact.
- **Courses page**: `src/Components/CoursesList/CoursesList.jsx` + `.css` adds a suggestions dropdown with loading/empty/error states; course suggestions navigate to the published course detail and category suggestions apply the category filter. Sort controls include Relevance, Newest, Oldest, Top Rated, Most Popular, price and title options, with existing search, pagination and loading/empty/error states preserved.
- **Sidebar**: `src/Components/CourseSidebar/CourseSidebar.jsx` + `.css` extends existing category/level/price filters with minimum-rating and price-range controls and a Clear action, retaining the established styles and responsive behavior.
- **Course detail**: `src/Components/CourseDetail/CourseDetail.jsx` + `.css` fetches related courses for published API courses and displays cards with thumbnails, price, rating/review count, instructor/category and real reason badges, plus loading, empty, error and retry states. Legacy/local courses are unaffected.
- **Student dashboard**: `src/Components/StudentDashboard/StudentDashboard.jsx` + `.css` adds a “Recommended for you” section on the overview tab with card links, an honest personalized/general badge, learning signal summary, general-fallback explanation, and loading/empty/error/retry states. Existing dashboard tabs, orders, certificates and course cards are unchanged.

---

## Verification performed

- **Phase 9 backend tests**: `tests/Feature/Api/DiscoveryTest.php` — **12 tests, 264 assertions** covering:
  - Search matching across title, description, instructor name, category name/slug, trimming and draft exclusion.
  - Category/level/price/free-paid/min-rating filters and combinations.
  - Relevance/newest/rating/price/popularity sorts, default behavior with/without search, and real enrollment-count popularity.
  - Pagination metadata with combined search/filters.
  - Suggestion accuracy, limit, blank query, published-category-only rules and response shape.
  - Related-course ranking/reasons, limit, published-only visibility, draft 404, empty results and privacy (no emails/enrollment fields).
  - Recommendation authentication/roles (guest 401, non-student 403), general fallback for no activity, activity-based ranking/signals/reasons, own-enrollment isolation, lesson-completion weighting, already-enrolled exclusion and `no_unenrolled_courses`.
  - Request validation for invalid filters/sorts/pagination/limits.
  - Constant query-count assertions as candidate result size grows for related courses and recommendations.
- **Full backend suite** (`php artisan test`, from `lms-api/`): **149 passed, 2792 assertions**. Existing `CatalogTest` (6 tests, 79 assertions) remains green alongside all Phase 1–8 tests.
- **MySQL**: `php artisan migrate:status` shows all 26 existing migrations `Ran`; schema/index inspection confirmed the discovery-relevant indexes and unchanged clean local data. No Phase 9 migration or data mutation was needed.
- **Frontend checks**: `npm run lint` reports **no errors**, only the four pre-existing warnings (`src/main.jsx` unused `UserProvider`, `src/App.jsx` unused `Navbar`/`CoursesList`, `src/Context/CourseProvider.jsx` exhaustive-deps). `npm run build` succeeds (`vite v8.1.5`, production bundle generated).
- **Limitations**: search uses SQL `LIKE` matching rather than an external search engine/full-text index; recommendations are deterministic heuristics based on persisted enrollments and completions, not machine learning, and correctly fall back to general real popularity/ratings when a student has no activity. There is no frontend unit-test framework in this repository, so frontend verification is lint/build plus backend API contract tests.

---

## Key files

- Backend: `lms-api/app/Services/CourseDiscoveryService.php`, `app/Http/Controllers/Api/V1/CourseController.php`, `app/Http/Controllers/Api/V1/SearchSuggestionController.php`, `app/Http/Controllers/Api/V1/StudentRecommendationController.php`, `app/Http/Requests/Catalog/ListCoursesRequest.php`, `app/Http/Requests/Discovery/*`, `app/Http/Resources/MatchedCourseResource.php`, `routes/api.php`.
- Backend tests: `lms-api/tests/Feature/Api/DiscoveryTest.php`.
- Frontend: `src/services/courseApi.js`, `src/Context/CatalogProvider.jsx`, `src/Components/CoursesList/CoursesList.jsx` + `.css`, `src/Components/CourseSidebar/CourseSidebar.jsx` + `.css`, `src/Components/CourseDetail/CourseDetail.jsx` + `.css`, `src/Components/StudentDashboard/StudentDashboard.jsx` + `.css`.
