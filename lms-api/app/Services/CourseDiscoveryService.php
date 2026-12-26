<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Models\Category;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CourseDiscoveryService
{
    /**
     * Base query for public discovery: only published courses are visible and
     * catalog relations/counts are eager loaded to avoid per-course queries.
     *
     * @return Builder<Course>
     */
    public function basePublishedQuery(): Builder
    {
        return Course::query()
            ->where('courses.status', CourseStatus::Published)
            ->with(['category', 'instructor', 'faculty', 'department', 'program', 'semester.academicSession'])
            ->withCount(['modules as modules_count', 'lessons as lessons_count']);
    }

    /**
     * Apply validated catalog search and filters to a published-course query.
     *
     * @param  array<string, mixed>  $filters
     */
    public function applyCatalogFilters(Builder $query, array $filters): void
    {
        if (isset($filters['search']) && is_string($filters['search'])) {
            $search = trim($filters['search']);

            if ($search !== '') {
                $this->applySearch($query, $search);
            }
        }

        $categorySlugs = [];
        if (isset($filters['category']) && is_string($filters['category'])) {
            $categorySlugs[] = $filters['category'];
        }
        foreach ($filters['categories'] ?? [] as $slug) {
            if (is_string($slug)) {
                $categorySlugs[] = $slug;
            }
        }
        $categorySlugs = array_values(array_unique($categorySlugs));
        if ($categorySlugs !== []) {
            $query->whereHas('category', fn (Builder $categoryQuery) => $categoryQuery->whereIn('slug', $categorySlugs));
        }

        $levels = [];
        if (isset($filters['level']) && is_string($filters['level'])) {
            $levels[] = $filters['level'];
        }
        foreach ($filters['levels'] ?? [] as $level) {
            if (is_string($level)) {
                $levels[] = $level;
            }
        }
        $levels = array_values(array_unique($levels));
        if ($levels !== []) {
            $query->whereIn('courses.level', $levels);
        }

        if (isset($filters['min_price']) && $filters['min_price'] !== null && $filters['min_price'] !== '') {
            $query->where('courses.price_cents', '>=', (int) $filters['min_price']);
        }
        if (isset($filters['max_price']) && $filters['max_price'] !== null && $filters['max_price'] !== '') {
            $query->where('courses.price_cents', '<=', (int) $filters['max_price']);
        }

        if (isset($filters['price_type']) && is_string($filters['price_type'])) {
            if ($filters['price_type'] === 'free') {
                $query->where('courses.price_cents', 0);
            } elseif ($filters['price_type'] === 'paid') {
                $query->where('courses.price_cents', '>', 0);
            }
        }

        if (isset($filters['min_rating']) && $filters['min_rating'] !== null && $filters['min_rating'] !== '') {
            $minRating = (float) $filters['min_rating'];
            if ($minRating > 0) {
                $query->where('courses.rating_average', '>=', $minRating)
                    ->where('courses.reviews_count', '>', 0);
            }
        }
    }

    /**
     * Apply catalog sorting. Relevance is the default only when a search term
     * is present; otherwise the existing newest-first default is preserved.
     */
    public function applyCatalogSort(Builder $query, ?string $sort, ?string $search = null): void
    {
        $effectiveSort = $sort;
        if ($effectiveSort === null || $effectiveSort === '') {
            $effectiveSort = ($search !== null && trim($search) !== '') ? 'relevance' : 'latest';
        }

        match ($effectiveSort) {
            'relevance' => $this->applyRelevanceSort($query, $search),
            'newest', 'latest' => $query->orderByDesc('courses.published_at')->orderByDesc('courses.id'),
            'oldest' => $query->orderBy('courses.published_at')->orderBy('courses.id'),
            'rating' => $query
                ->orderByDesc('courses.rating_average')
                ->orderByDesc('courses.reviews_count')
                ->orderByDesc('courses.published_at')
                ->orderByDesc('courses.id'),
            'popularity' => $query
                ->withCount(['enrollments as enrollments_count'])
                ->orderByDesc('enrollments_count')
                ->orderByDesc('courses.rating_average')
                ->orderByDesc('courses.published_at')
                ->orderByDesc('courses.id'),
            'price_asc' => $query->orderBy('courses.price_cents')->orderByDesc('courses.id'),
            'price_desc' => $query->orderByDesc('courses.price_cents')->orderByDesc('courses.id'),
            'title_asc' => $query->orderBy('courses.title')->orderBy('courses.id'),
            'title_desc' => $query->orderByDesc('courses.title')->orderByDesc('courses.id'),
            default => $query->orderByDesc('courses.published_at')->orderByDesc('courses.id'),
        };
    }

    /**
     * Published-course suggestions matching the query. Every suggestion comes
     * from an actual published course or a category with published courses.
     *
     * @return list<array<string, string>>
     */
    public function suggestions(string $q, int $limit): array
    {
        $q = trim($q);
        if ($q === '' || $limit < 1) {
            return [];
        }

        $like = '%'.$q.'%';
        $lowerPrefix = mb_strtolower($q).'%';
        $lowerLike = mb_strtolower($like);
        $categoryCap = min(3, $limit);

        $categories = Category::query()
            ->whereHas('publishedCourses')
            ->where(function (Builder $query) use ($like): void {
                $query->where('name', 'like', $like)->orWhere('slug', 'like', $like);
            })
            ->orderByRaw(
                'CASE WHEN LOWER(name) LIKE ? THEN 0 WHEN LOWER(slug) LIKE ? THEN 1 ELSE 2 END',
                [$lowerPrefix, $lowerPrefix],
            )
            ->orderBy('name')
            ->orderBy('id')
            ->limit($categoryCap)
            ->get();

        $remaining = $limit - $categories->count();
        $courses = collect();
        if ($remaining > 0) {
            $courses = Course::query()
                ->where('status', CourseStatus::Published)
                ->where(function (Builder $query) use ($like): void {
                    $query->where('title', 'like', $like)
                        ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery
                            ->where('name', 'like', $like)
                            ->orWhere('slug', 'like', $like))
                        ->orWhereHas('instructor', fn (Builder $instructorQuery) => $instructorQuery->where('name', 'like', $like));
                })
                ->orderByRaw(
                    'CASE WHEN LOWER(title) LIKE ? THEN 0 WHEN LOWER(title) LIKE ? THEN 1 ELSE 2 END',
                    [$lowerPrefix, $lowerLike],
                )
                ->orderBy('title')
                ->orderBy('id')
                ->limit($remaining)
                ->get(['id', 'public_id', 'title']);

            $courses = $courses->map(fn (Course $course): array => [
                'type' => 'course',
                'label' => $course->title,
                'value' => $course->title,
                'courseId' => $course->public_id,
            ]);
        }

        $categoryItems = $categories->map(fn (Category $category): array => [
            'type' => 'category',
            'label' => $category->name,
            'value' => $category->name,
            'slug' => $category->slug,
        ]);

        return $courses->concat($categoryItems)->values()->all();
    }

    /**
     * Deterministic related-course ranking for a published course: shared
     * category first, then shared level, then shared instructor, followed by
     * real rating/review/publication signals. The source course is excluded.
     *
     * @return list<array{course: Course, reasons: list<string>}>
     */
    public function relatedCourses(Course $course, int $limit): array
    {
        $query = $this->basePublishedQuery()
            ->where('courses.id', '!=', $course->id)
            ->orderByRaw('CASE WHEN courses.category_id = ? THEN 0 ELSE 1 END', [$course->category_id]);

        if ($course->level !== null && $course->level !== '') {
            $query->orderByRaw('CASE WHEN courses.level = ? THEN 0 ELSE 1 END', [$course->level]);
        }

        $query->orderByRaw('CASE WHEN courses.instructor_id = ? THEN 0 ELSE 1 END', [$course->instructor_id])
            ->orderByDesc('courses.rating_average')
            ->orderByDesc('courses.reviews_count')
            ->orderByDesc('courses.published_at')
            ->orderByDesc('courses.id')
            ->limit($limit);

        return $query->get()->map(function (Course $candidate) use ($course): array {
            $reasons = [];
            if ((int) $candidate->category_id === (int) $course->category_id) {
                $reasons[] = 'sameCategory';
            }
            if ($course->level !== null && $candidate->level === $course->level) {
                $reasons[] = 'sameLevel';
            }
            if ((int) $candidate->instructor_id === (int) $course->instructor_id) {
                $reasons[] = 'sameInstructor';
            }

            return ['course' => $candidate, 'reasons' => $reasons];
        })->all();
    }

    /**
     * Student recommendations derived only from the student's persisted
     * enrollments and lesson completions. With no enrollment activity the
     * result explicitly falls back to real general popularity/rating signals
     * instead of pretending to be personalized.
     *
     * @return array{
     *     personalized: bool,
     *     strategy: string,
     *     signals: array{enrolledCourses: int, completedLessons: int, preferredCategories: list<string>, preferredLevels: list<string>},
     *     items: list<array{course: Course, reasons: list<string>}>
     * }
     */
    public function recommendations(User $student, int $limit): array
    {
        $enrollments = Enrollment::query()
            ->where('user_id', $student->id)
            ->with(['course.category:id,name,slug', 'course:id,title,level,category_id,instructor_id'])
            ->withCount('lessonCompletions')
            ->orderBy('id')
            ->get();

        $enrolledCourseIds = [];
        $categoryWeights = [];
        $levelWeights = [];
        $instructorWeights = [];
        $categoryNames = [];
        $completedLessons = 0;

        foreach ($enrollments as $enrollment) {
            $enrolledCourseIds[] = (int) $enrollment->course_id;
            $course = $enrollment->course;
            if ($course === null) {
                continue;
            }

            $completionCount = (int) ($enrollment->lesson_completions_count ?? 0);
            $completedLessons += $completionCount;
            $weight = 1 + min($completionCount, 10);

            $categoryId = (int) $course->category_id;
            $categoryWeights[$categoryId] = ($categoryWeights[$categoryId] ?? 0) + $weight;
            if ($course->category !== null) {
                $categoryNames[$categoryId] = $course->category->name;
            }

            if ($course->level !== null && $course->level !== '') {
                $levelWeights[$course->level] = ($levelWeights[$course->level] ?? 0) + $weight;
            }

            $instructorWeights[(int) $course->instructor_id] = ($instructorWeights[(int) $course->instructor_id] ?? 0) + $weight;
        }

        $enrolledCourseIds = array_values(array_unique($enrolledCourseIds));
        $preferredCategoryIds = $this->rankWeightKeys($categoryWeights);
        $preferredLevels = $this->rankWeightKeys($levelWeights);
        $preferredInstructorIds = $this->rankWeightKeys($instructorWeights);

        $signals = [
            'enrolledCourses' => count($enrolledCourseIds),
            'completedLessons' => $completedLessons,
            'preferredCategories' => array_values(array_filter(array_map(
                fn (int $id): ?string => $categoryNames[$id] ?? null,
                $preferredCategoryIds,
            ))),
            'preferredLevels' => $preferredLevels,
        ];

        if ($enrolledCourseIds === []) {
            $general = $this->generalRecommendationQuery($limit)->get();

            return [
                'personalized' => false,
                'strategy' => 'popular',
                'signals' => $signals,
                'items' => $general->map(fn (Course $course): array => [
                    'course' => $course,
                    'reasons' => $this->generalReasons($course),
                ])->all(),
            ];
        }

        $query = $this->basePublishedQuery()
            ->withCount(['enrollments as enrollments_count'])
            ->whereNotIn('courses.id', $enrolledCourseIds);

        $this->applyPreferredOrder($query, 'courses.category_id', $preferredCategoryIds);
        $this->applyPreferredOrder($query, 'courses.level', $preferredLevels);
        $this->applyPreferredOrder($query, 'courses.instructor_id', $preferredInstructorIds);

        $candidates = $query
            ->orderByDesc('courses.rating_average')
            ->orderByDesc('courses.reviews_count')
            ->orderByDesc('enrollments_count')
            ->orderByDesc('courses.published_at')
            ->orderByDesc('courses.id')
            ->limit($limit)
            ->get();

        if ($candidates->isEmpty()) {
            return [
                'personalized' => false,
                'strategy' => 'no_unenrolled_courses',
                'signals' => $signals,
                'items' => [],
            ];
        }

        return [
            'personalized' => true,
            'strategy' => 'activity_based',
            'signals' => $signals,
            'items' => $candidates->map(function (Course $course) use ($preferredCategoryIds, $preferredLevels, $preferredInstructorIds): array {
                $reasons = [];
                if (in_array((int) $course->category_id, $preferredCategoryIds, true)) {
                    $reasons[] = 'preferredCategory';
                }
                if ($course->level !== null && in_array($course->level, $preferredLevels, true)) {
                    $reasons[] = 'preferredLevel';
                }
                if (in_array((int) $course->instructor_id, $preferredInstructorIds, true)) {
                    $reasons[] = 'preferredInstructor';
                }

                if ($reasons === []) {
                    $reasons = $this->generalReasons($course);
                }

                return ['course' => $course, 'reasons' => $reasons];
            })->all(),
        ];
    }

    private function applySearch(Builder $query, string $search): void
    {
        $pattern = '%'.$search.'%';

        $query->where(function (Builder $searchQuery) use ($pattern): void {
            $searchQuery->where('courses.title', 'like', $pattern)
                ->orWhere('courses.description', 'like', $pattern)
                ->orWhereHas('instructor', fn (Builder $instructorQuery) => $instructorQuery->where('name', 'like', $pattern))
                ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery
                    ->where('name', 'like', $pattern)
                    ->orWhere('slug', 'like', $pattern));
        });
    }

    private function applyRelevanceSort(Builder $query, ?string $search): void
    {
        if ($search === null || trim($search) === '') {
            $query->orderByDesc('courses.published_at')->orderByDesc('courses.id');

            return;
        }

        $needle = mb_strtolower(trim($search));
        $prefix = $needle.'%';
        $like = '%'.$needle.'%';

        $query->orderByRaw(
            "CASE
                WHEN LOWER(courses.title) = ? THEN 0
                WHEN LOWER(courses.title) LIKE ? THEN 1
                WHEN LOWER(courses.title) LIKE ? THEN 2
                WHEN LOWER(COALESCE(courses.description, '')) LIKE ? THEN 3
                WHEN EXISTS (
                    SELECT 1 FROM users
                    WHERE users.id = courses.instructor_id AND LOWER(users.name) LIKE ?
                ) THEN 4
                WHEN EXISTS (
                    SELECT 1 FROM categories
                    WHERE categories.id = courses.category_id
                      AND (LOWER(categories.name) LIKE ? OR LOWER(categories.slug) LIKE ?)
                ) THEN 5
                ELSE 6
            END",
            [$needle, $prefix, $like, $like, $like, $like, $like],
        )
            ->orderByDesc('courses.rating_average')
            ->orderByDesc('courses.published_at')
            ->orderByDesc('courses.id');
    }

    /**
     * @return Builder<Course>
     */
    private function generalRecommendationQuery(int $limit): Builder
    {
        return $this->basePublishedQuery()
            ->withCount(['enrollments as enrollments_count'])
            ->orderByDesc('enrollments_count')
            ->orderByDesc('courses.rating_average')
            ->orderByDesc('courses.reviews_count')
            ->orderByDesc('courses.published_at')
            ->orderByDesc('courses.id')
            ->limit($limit);
    }

    /**
     * @param  list<int|string>  $preferredValues
     */
    private function applyPreferredOrder(Builder $query, string $column, array $preferredValues): void
    {
        if ($preferredValues === []) {
            return;
        }

        $parts = [];
        $bindings = [];
        foreach (array_values($preferredValues) as $rank => $value) {
            $parts[] = 'WHEN ? THEN '.$rank;
            $bindings[] = $value;
        }

        $sql = 'CASE '.$column.' '.implode(' ', $parts).' ELSE '.count($preferredValues).' END';
        $query->orderByRaw($sql, $bindings);
    }

    /**
     * @param  array<int|string, int>  $weights
     * @return list<int|string>
     */
    private function rankWeightKeys(array $weights): array
    {
        $keys = array_keys($weights);

        usort($keys, function (int|string $a, int|string $b) use ($weights): int {
            $byWeight = $weights[$b] <=> $weights[$a];
            if ($byWeight !== 0) {
                return $byWeight;
            }

            if (is_int($a) && is_int($b)) {
                return $a <=> $b;
            }

            return strcmp((string) $a, (string) $b);
        });

        return array_values($keys);
    }

    /**
     * @return list<string>
     */
    private function generalReasons(Course $course): array
    {
        $reasons = [];

        if ((int) ($course->enrollments_count ?? 0) > 0) {
            $reasons[] = 'popular';
        }
        if ((int) ($course->reviews_count ?? 0) > 0 && (float) $course->rating_average >= 4.0) {
            $reasons[] = 'topRated';
        }

        return $reasons;
    }
}
