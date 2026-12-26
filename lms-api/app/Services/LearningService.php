<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LearningService
{
    public function __construct(private readonly CertificateService $certificateService)
    {
    }

    /**
     * Server-side progress for an enrollment. Progress is always derived from
     * persisted lesson completions and the current published course curriculum.
     *
     * @return array<string, mixed>
     */
    public function progressFor(Enrollment $enrollment, bool $syncStatus = true): array
    {
        $enrollment->loadMissing('course');
        $course = $enrollment->course;

        if ($course === null) {
            abort(404);
        }

        $modules = CourseModule::query()
            ->where('course_id', $course->id)
            ->with('lessons')
            ->orderBy('position')
            ->orderBy('id')
            ->get();
        $lessons = $modules->flatMap(fn ($module) => $module->lessons);
        $lessonIds = $lessons->pluck('id')->all();

        $completions = LessonCompletion::query()
            ->where('enrollment_id', $enrollment->id)
            ->whereIn('lesson_id', $lessonIds)
            ->get()
            ->keyBy('lesson_id');

        $completedLessonIds = $lessons
            ->filter(fn (Lesson $lesson) => $completions->has($lesson->id))
            ->map(fn (Lesson $lesson) => $lesson->public_id)
            ->values()
            ->all();

        $completed = count($completedLessonIds);
        $total = $lessons->count();

        if ($syncStatus) {
            $this->syncStatus($enrollment, $completed, $total);
        }

        return [
            'enrollmentId' => $enrollment->public_id,
            'status' => $enrollment->status instanceof EnrollmentStatus
                ? $enrollment->status->value
                : (string) $enrollment->status,
            'enrolledAt' => $enrollment->enrolled_at?->toISOString(),
            'completedAt' => $enrollment->completed_at?->toISOString(),
            'lastAccessedAt' => $enrollment->last_accessed_at?->toISOString(),
            'completedLessons' => $completed,
            'totalLessons' => $total,
            'totalModules' => $modules->count(),
            'progressPercent' => $total > 0 ? (int) round(($completed / $total) * 100) : 0,
            'completedLessonIds' => $completedLessonIds,
        ];
    }

    public function recordAccess(Enrollment $enrollment): void
    {
        $enrollment->last_accessed_at = now();
        $enrollment->save();
    }

    /**
     * Idempotently mark a lesson complete for an enrollment.
     *
     * @return array{completion: LessonCompletion, progress: array<string, mixed>, created: bool}
     */
    public function completeLesson(Enrollment $enrollment, Lesson $lesson): array
    {
        return DB::transaction(function () use ($enrollment, $lesson): array {
            $locked = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            $this->assertLessonBelongsToEnrollment($locked, $lesson);
            $this->assertPrerequisitesCompleted($locked, $lesson);

            $completion = LessonCompletion::query()
                ->where('enrollment_id', $locked->id)
                ->where('lesson_id', $lesson->id)
                ->first();

            $created = false;
            if ($completion === null) {
                $completion = new LessonCompletion();
                $completion->enrollment_id = $locked->id;
                $completion->lesson_id = $lesson->id;
                $completion->completed_at = now();
                $completion->save();
                $created = true;
            }

            $locked->last_accessed_at = now();
            $locked->save();

            $progress = $this->progressFor($locked->fresh());

            if (($progress['status'] ?? null) === EnrollmentStatus::Completed->value) {
                // Issue exactly once when the final required lesson is verified;
                // the certificate service re-checks eligibility and enrollment ownership.
                $this->certificateService->issueIfEligible($locked->fresh());
            }

            return [
                'completion' => $completion->fresh(),
                'progress' => $progress,
                'created' => $created,
            ];
        });
    }

    /**
     * Idempotently clear a lesson completion for an enrollment.
     *
     * @return array{deleted: bool, progress: array<string, mixed>}
     */
    public function uncompleteLesson(Enrollment $enrollment, Lesson $lesson): array
    {
        return DB::transaction(function () use ($enrollment, $lesson): array {
            $locked = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            $this->assertLessonBelongsToEnrollment($locked, $lesson);

            $completion = LessonCompletion::query()
                ->where('enrollment_id', $locked->id)
                ->where('lesson_id', $lesson->id)
                ->first();

            $deleted = false;
            if ($completion !== null) {
                $completion->delete();
                $deleted = true;
            }

            $locked->last_accessed_at = now();
            $locked->save();

            $progress = $this->progressFor($locked->fresh());

            return [
                'deleted' => $deleted,
                'progress' => $progress,
            ];
        });
    }

    /**
     * Keep enrollment status/timestamps aligned with computed completion.
     */
    private function syncStatus(Enrollment $enrollment, int $completed, int $total): void
    {
        $target = ($total > 0 && $completed === $total)
            ? EnrollmentStatus::Completed
            : EnrollmentStatus::Active;

        $dirty = false;

        if ($enrollment->status !== $target) {
            $enrollment->status = $target;
            $dirty = true;
        }

        if ($target === EnrollmentStatus::Completed) {
            if ($enrollment->completed_at === null) {
                $enrollment->completed_at = now();
                $dirty = true;
            }
        } elseif ($enrollment->completed_at !== null) {
            $enrollment->completed_at = null;
            $dirty = true;
        }

        if ($dirty) {
            $enrollment->save();
        }
    }

    private function assertPrerequisitesCompleted(Enrollment $enrollment, Lesson $lesson): void
    {
        $prerequisiteIds = DB::table('lesson_prerequisites')
            ->where('lesson_id', $lesson->id)
            ->pluck('prerequisite_lesson_id')
            ->all();

        if ($prerequisiteIds === []) {
            return;
        }

        $completed = LessonCompletion::query()
            ->where('enrollment_id', $enrollment->id)
            ->whereIn('lesson_id', $prerequisiteIds)
            ->count();

        if ($completed < count($prerequisiteIds)) {
            throw ValidationException::withMessages([
                'lesson' => 'Complete all prerequisite lessons before marking this lesson complete.',
            ]);
        }
    }

    private function assertLessonBelongsToEnrollment(Enrollment $enrollment, Lesson $lesson): void
    {
        $lesson->loadMissing('module');

        if ($lesson->module === null || (int) $lesson->module->course_id !== (int) $enrollment->course_id) {
            abort(422, 'The lesson does not belong to this enrollment.');
        }
    }
}
