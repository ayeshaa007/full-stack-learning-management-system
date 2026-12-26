<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\LessonContentType;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Program;
use App\Models\User;
use App\Notifications\CourseModeratedNotification;
use App\Notifications\CoursePublishedNotification;
use App\Notifications\CourseUnpublishedNotification;
use App\Support\CourseLevel;
use App\Support\LessonContentValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCourse(User $instructor, array $data): Course
    {
        return DB::transaction(function () use ($instructor, $data): Course {
            $course = new Course();
            $course->instructor_id = $instructor->id;
            $course->category_id = (int) $data['category_id'];
            $course->title = $data['title'];
            $course->description = $data['description'] ?? null;
            $course->thumbnail = $data['thumbnail'] ?? null;
            $course->level = $data['level'] ?? null;
            $course->start_date = $data['start_date'] ?? null;
            $course->price_cents = (int) ($data['price_cents'] ?? 0);
            $course->status = CourseStatus::from($data['status'] ?? CourseStatus::Draft->value);
            $course->published_at = null;
            $this->applyAcademicFields($course, $data, false);
            $course->save();

            foreach ($data['modules'] ?? [] as $moduleData) {
                $this->createModuleRecord($course, $moduleData);
            }

            if ($course->status === CourseStatus::Published) {
                $course->load('modules.lessons');
                $this->assertPublishable($course);
                $course->published_at = now();
                $course->save();
                $this->notifications->notify($instructor, CoursePublishedNotification::fromModel($course));
            }

            return $this->loadCourseDetail($course);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateCourse(Course $course, array $data, bool $moderated = false): Course
    {
        return DB::transaction(function () use ($course, $data, $moderated): Course {
            $locked = Course::query()->lockForUpdate()->findOrFail($course->id);
            $previousStatus = $locked->status;
            $moderationFields = [
                'title',
                'description',
                'thumbnail',
                'level',
                'start_date',
                'price_cents',
                'category_id',
            ];
            $originalValues = [];

            if ($moderated) {
                foreach ($moderationFields as $field) {
                    $originalValues[$field] = $this->comparableCourseValue($field, $locked->{$field});
                }
            }

            foreach (['title', 'description', 'thumbnail', 'level', 'start_date', 'price_cents', 'category_id'] as $field) {
                if (array_key_exists($field, $data)) {
                    $locked->{$field} = $field === 'price_cents' || $field === 'category_id'
                        ? (int) $data[$field]
                        : $data[$field];
                }
            }

            $this->applyAcademicFields($locked, $data, true);

            $targetStatus = array_key_exists('status', $data)
                ? CourseStatus::from($data['status'])
                : $locked->status;

            $locked->status = $targetStatus;

            if ($targetStatus === CourseStatus::Draft) {
                $locked->published_at = null;
            }

            $locked->save();

            if ($targetStatus === CourseStatus::Published) {
                $locked->load('modules.lessons');
                $this->assertPublishable($locked);

                if ($previousStatus !== CourseStatus::Published || $locked->published_at === null) {
                    $locked->published_at = now();
                    $locked->save();
                }
            }

            $instructor = User::query()->find($locked->instructor_id);

            if ($instructor !== null) {
                if ($previousStatus !== $targetStatus) {
                    if ($targetStatus === CourseStatus::Published) {
                        $this->notifications->notify(
                            $instructor,
                            CoursePublishedNotification::fromModel($locked),
                        );
                    } elseif ($previousStatus === CourseStatus::Published && $targetStatus === CourseStatus::Draft) {
                        $this->notifications->notify(
                            $instructor,
                            CourseUnpublishedNotification::fromModel($locked),
                        );
                    }
                }

                if ($moderated) {
                    $changedFields = [];

                    foreach ($moderationFields as $field) {
                        $current = $this->comparableCourseValue($field, $locked->{$field});

                        if ($current !== ($originalValues[$field] ?? null)) {
                            $changedFields[] = $field;
                        }
                    }

                    if ($changedFields !== []) {
                        $this->notifications->notify(
                            $instructor,
                            CourseModeratedNotification::fromModel(
                                $locked,
                                $changedFields,
                            ),
                        );
                    }
                }
            }

            return $this->loadCourseDetail($locked);
        });
    }

    /**
     * Keep the faculty/department in sync with the optional academic program.
     *
     * @param  array<string, mixed>  $data
     */
    private function applyAcademicFields(Course $course, array $data, bool $updating): void
    {
        if (array_key_exists('program_id', $data)) {
            $programId = $data['program_id'] !== null ? (int) $data['program_id'] : null;
            $program = $programId !== null ? Program::query()->with('department')->find($programId) : null;

            $course->program_id = $program?->id;
            $course->department_id = $program?->department_id;
            $course->faculty_id = $program?->department?->faculty_id;
        } elseif (! $updating && array_key_exists('semester_id', $data)) {
            // No program supplied; keep the existing null academic placement.
        }

        if (array_key_exists('semester_id', $data)) {
            $course->semester_id = $data['semester_id'] !== null ? (int) $data['semester_id'] : null;
        }

        if (array_key_exists('course_code', $data)) {
            $code = $data['course_code'];
            $course->course_code = $code !== null && trim((string) $code) !== ''
                ? strtoupper(trim((string) $code))
                : null;
        }

        if (array_key_exists('credit_units', $data)) {
            $course->credit_units = $data['credit_units'] !== null ? (int) $data['credit_units'] : null;
        }
    }

    private function comparableCourseValue(string $field, mixed $value): mixed
    {
        if ($field === 'start_date') {
            if ($value === null || $value === '') {
                return null;
            }

            return $value instanceof \DateTimeInterface
                ? $value->format('Y-m-d')
                : substr((string) $value, 0, 10);
        }

        if (in_array($field, ['price_cents', 'category_id'], true)) {
            return (int) $value;
        }

        return $value === null ? null : (string) $value;
    }

    public function deleteCourse(Course $course): void
    {
        DB::transaction(function () use ($course): void {
            $course->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createModule(Course $course, array $data): CourseModule
    {
        return DB::transaction(function () use ($course, $data): CourseModule {
            $locked = Course::query()->lockForUpdate()->findOrFail($course->id);

            if ($locked->status === CourseStatus::Published) {
                throw ValidationException::withMessages([
                    'course' => 'Unpublish the course before adding a new module.',
                ]);
            }

            $module = new CourseModule();
            $module->course_id = $locked->id;
            $module->title = $data['title'];
            $module->description = $data['description'] ?? null;
            $module->duration = $data['duration'] ?? null;
            $module->position = ((int) $locked->modules()->max('position')) + 1;
            if ($locked->modules()->doesntExist()) {
                $module->position = 0;
            }
            $module->save();

            return $module->fresh('lessons');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateModule(CourseModule $module, array $data): CourseModule
    {
        return DB::transaction(function () use ($module, $data): CourseModule {
            $module->loadMissing('course');
            $course = Course::query()->lockForUpdate()->findOrFail($module->course_id);

            foreach (['title', 'description', 'duration'] as $field) {
                if (array_key_exists($field, $data)) {
                    $module->{$field} = $data[$field];
                }
            }
            $module->save();

            if ($course->status === CourseStatus::Published) {
                $course->load('modules.lessons');
                $this->assertPublishable($course);
            }

            return $module->fresh('lessons');
        });
    }

    public function deleteModule(CourseModule $module): void
    {
        DB::transaction(function () use ($module): void {
            $module->loadMissing('course');
            $course = Course::query()->lockForUpdate()->findOrFail($module->course_id);

            $module->delete();

            if ($course->status === CourseStatus::Published) {
                $course->load('modules.lessons');
                $this->assertPublishable($course);
            }

            $this->normalizeModulePositions($course);
        });
    }

    /**
     * @param  list<string>  $ids
     * @return \Illuminate\Database\Eloquent\Collection<int, CourseModule>
     */
    public function reorderModules(Course $course, array $ids)
    {
        return DB::transaction(function () use ($course, $ids) {
            foreach (array_values($ids) as $position => $publicId) {
                CourseModule::query()
                    ->where('course_id', $course->id)
                    ->where('public_id', $publicId)
                    ->update(['position' => $position]);
            }

            return $course->modules()->with('lessons')->get();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createLesson(CourseModule $module, array $data): Lesson
    {
        return DB::transaction(function () use ($module, $data): Lesson {
            $module->loadMissing('course');
            $course = Course::query()->lockForUpdate()->findOrFail($module->course_id);

            $lesson = new Lesson();
            $lesson->course_module_id = $module->id;
            $lesson->title = $data['title'];
            $lesson->description = $data['description'] ?? null;
            $lesson->content_type = LessonContentType::from($data['content_type']);
            $lesson->content_url = $data['content_url'] ?? null;
            $lesson->content_body = $data['content_body'] ?? null;
            $lesson->resource_url = $data['resource_url'] ?? null;
            $lesson->duration = $data['duration'] ?? null;
            $lesson->position = ((int) $module->lessons()->max('position')) + 1;
            if ($module->lessons()->doesntExist()) {
                $lesson->position = 0;
            }
            $lesson->save();

            if ($course->status === CourseStatus::Published) {
                $course->load('modules.lessons');
                $this->assertPublishable($course);
            }

            return $lesson;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateLesson(Lesson $lesson, array $data): Lesson
    {
        return DB::transaction(function () use ($lesson, $data): Lesson {
            $lesson->loadMissing('module.course');
            $course = Course::query()->lockForUpdate()->findOrFail($lesson->module->course_id);

            foreach (['title', 'description', 'content_url', 'content_body', 'resource_url', 'duration'] as $field) {
                if (array_key_exists($field, $data)) {
                    $lesson->{$field} = $data[$field];
                }
            }

            if (array_key_exists('content_type', $data)) {
                $lesson->content_type = LessonContentType::from($data['content_type']);
            }

            $lesson->save();

            if ($course->status === CourseStatus::Published) {
                $course->load('modules.lessons');
                $this->assertPublishable($course);
            }

            return $lesson->fresh();
        });
    }

    public function deleteLesson(Lesson $lesson): void
    {
        DB::transaction(function () use ($lesson): void {
            $lesson->loadMissing('module.course');
            $module = $lesson->module;
            $course = Course::query()->lockForUpdate()->findOrFail($module->course_id);

            $lesson->delete();

            if ($course->status === CourseStatus::Published) {
                $course->load('modules.lessons');
                $this->assertPublishable($course);
            }

            $this->normalizeLessonPositions($module);
        });
    }

    /**
     * @param  list<string>  $ids
     * @return \Illuminate\Database\Eloquent\Collection<int, Lesson>
     */
    public function reorderLessons(CourseModule $module, array $ids)
    {
        return DB::transaction(function () use ($module, $ids) {
            foreach (array_values($ids) as $position => $publicId) {
                Lesson::query()
                    ->where('course_module_id', $module->id)
                    ->where('public_id', $publicId)
                    ->update(['position' => $position]);
            }

            return $module->lessons()->get();
        });
    }

    /**
     * @param  array<string, mixed>  $moduleData
     */
    private function createModuleRecord(Course $course, array $moduleData): CourseModule
    {
        $module = new CourseModule();
        $module->course_id = $course->id;
        $module->title = $moduleData['title'];
        $module->description = $moduleData['description'] ?? null;
        $module->duration = $moduleData['duration'] ?? null;
        $module->position = $course->modules()->count();
        $module->save();

        $position = 0;
        foreach (array_values($moduleData['lessons'] ?? []) as $lessonData) {
            $lesson = new Lesson();
            $lesson->course_module_id = $module->id;
            $lesson->title = $lessonData['title'];
            $lesson->description = $lessonData['description'] ?? null;
            $lesson->content_type = LessonContentType::from($lessonData['content_type']);
            $lesson->content_url = $lessonData['content_url'] ?? null;
            $lesson->content_body = $lessonData['content_body'] ?? null;
            $lesson->resource_url = $lessonData['resource_url'] ?? null;
            $lesson->duration = $lessonData['duration'] ?? null;
            $lesson->position = $position++;
            $lesson->save();
        }

        return $module;
    }

    private function normalizeModulePositions(Course $course): void
    {
        $modules = $course->modules()->get();
        foreach ($modules as $index => $module) {
            if ($module->position !== $index) {
                $module->position = $index;
                $module->save();
            }
        }
    }

    private function normalizeLessonPositions(CourseModule $module): void
    {
        $lessons = $module->lessons()->get();
        foreach ($lessons as $index => $lesson) {
            if ($lesson->position !== $index) {
                $lesson->position = $index;
                $lesson->save();
            }
        }
    }

    private function loadCourseDetail(Course $course): Course
    {
        return $course->fresh(['category', 'instructor', 'faculty', 'department', 'program', 'semester.academicSession', 'modules.lessons']);
    }

    private function assertPublishable(Course $course): void
    {
        if (blank($course->title)) {
            throw ValidationException::withMessages(['course' => 'A course title is required before publishing.']);
        }

        if (! $course->category_id) {
            throw ValidationException::withMessages(['course' => 'A category is required before publishing.']);
        }

        if (blank($course->description)) {
            throw ValidationException::withMessages(['course' => 'A course description is required before publishing.']);
        }

        if (blank($course->thumbnail)) {
            throw ValidationException::withMessages(['course' => 'A course thumbnail is required before publishing.']);
        }

        if (! in_array($course->level, CourseLevel::values(), true)) {
            throw ValidationException::withMessages(['course' => 'A valid course level is required before publishing.']);
        }

        if ($course->start_date === null) {
            throw ValidationException::withMessages(['course' => 'A course start date is required before publishing.']);
        }

        $course->loadMissing(['modules.lessons']);
        $modules = $course->modules;

        if ($modules->isEmpty()) {
            throw ValidationException::withMessages(['course' => 'Add at least one module before publishing.']);
        }

        foreach ($modules as $module) {
            if (blank($module->title)) {
                throw ValidationException::withMessages(['course' => 'Every module needs a title before publishing.']);
            }

            if ($module->lessons->isEmpty()) {
                $name = $module->title ?: 'Module';

                throw ValidationException::withMessages([
                    'course' => "Module \"{$name}\" needs at least one lesson before publishing.",
                ]);
            }

            foreach ($module->lessons as $lesson) {
                if (blank($lesson->title)) {
                    throw ValidationException::withMessages(['course' => 'Every lesson needs a title before publishing.']);
                }

                $violation = LessonContentValidator::violation(
                    $lesson->content_type instanceof LessonContentType
                        ? $lesson->content_type->value
                        : (is_string($lesson->content_type) ? $lesson->content_type : null),
                    $lesson->content_url,
                    $lesson->content_body,
                );

                if ($violation !== null) {
                    $name = $lesson->title ?: 'Lesson';

                    throw ValidationException::withMessages([
                        'course' => "Lesson \"{$name}\" is incomplete: {$violation}",
                    ]);
                }
            }
        }
    }
}
