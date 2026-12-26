<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Institution;
use App\Models\Lesson;
use App\Models\Semester;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CourseContentService
{
    public function __construct(private readonly ActivityLogService $activity) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createResource(Course $course, User $instructor, array $data, ?UploadedFile $file = null): CourseResource
    {
        $resource = new CourseResource();
        $resource->course_id = $course->id;
        $resource->uploaded_by = $instructor->id;
        $resource->title = trim((string) $data['title']);
        $resource->description = isset($data['description']) && trim((string) $data['description']) !== ''
            ? trim((string) $data['description'])
            : null;
        $resource->type = (string) ($data['type'] ?? ($file !== null ? 'document' : 'link'));
        $resource->is_downloadable = filter_var($data['is_downloadable'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $resource->position = isset($data['position'])
            ? (int) $data['position']
            : ((int) $course->resources()->max('position')) + 1;

        if ($file !== null) {
            $path = $file->store('courses/resources/'.$course->id, 'local');
            if ($path === false) {
                throw ValidationException::withMessages(['file' => 'The resource file could not be stored.']);
            }
            $resource->file_path = $path;
            $resource->file_name = $file->getClientOriginalName();
            $resource->file_size = $file->getSize();
            $resource->mime_type = $file->getClientMimeType();
        } else {
            $resource->external_url = trim((string) ($data['external_url'] ?? ''));
        }

        $resource->save();
        $this->activity->log($instructor, 'resource.created', $resource, 'Course resource added.', [
            'courseId' => $course->public_id,
            'title' => $resource->title,
        ]);

        return $resource->fresh('course');
    }

    public function deleteResource(CourseResource $resource, User $instructor): void
    {
        if ($resource->file_path !== null) {
            Storage::disk('local')->delete($resource->file_path);
        }
        $resource->delete();
        $this->activity->log($instructor, 'resource.deleted', null, 'Course resource deleted.', [
            'resourceId' => $resource->public_id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSchedule(Course $course, User $instructor, array $data): ClassSchedule
    {
        $schedule = new ClassSchedule();
        $schedule->course_id = $course->id;
        $schedule->instructor_id = $course->instructor_id;
        $this->fillSchedule($schedule, $course, $data);
        $schedule->save();

        $this->activity->log($instructor, 'schedule.created', $schedule, 'Class schedule added.', [
            'courseId' => $course->public_id,
            'dayOfWeek' => (int) $schedule->day_of_week,
        ]);

        return $schedule->fresh(['course', 'instructor', 'semester']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSchedule(ClassSchedule $schedule, array $data): ClassSchedule
    {
        $schedule->loadMissing('course');
        $this->fillSchedule($schedule, $schedule->course, $data);

        $startsAt = substr((string) $schedule->starts_at, 0, 5);
        $endsAt = substr((string) $schedule->ends_at, 0, 5);
        if ($startsAt !== '' && $endsAt !== '' && strcmp($endsAt, $startsAt) <= 0) {
            throw ValidationException::withMessages([
                'ends_at' => 'The end time must be after the start time.',
            ]);
        }

        $schedule->save();

        return $schedule->fresh(['course', 'instructor', 'semester']);
    }

    public function deleteSchedule(ClassSchedule $schedule): void
    {
        $schedule->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAnnouncement(Course $course, User $instructor, array $data): Announcement
    {
        $course->loadMissing('faculty');
        $announcement = new Announcement();
        $announcement->course_id = $course->id;
        $announcement->institution_id = $course->faculty?->institution_id
            ?? Institution::query()->orderBy('id')->value('id');
        $announcement->author_id = $instructor->id;
        $this->fillAnnouncement($announcement, $data);
        if ($announcement->published_at === null && ! array_key_exists('published_at', $data)) {
            $announcement->published_at = Carbon::now();
        }
        $announcement->save();
        $this->activity->log($instructor, 'announcement.created', $announcement, 'Course announcement published.', [
            'courseId' => $course->public_id,
            'title' => $announcement->title,
        ]);

        return $announcement->fresh(['author', 'course']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAnnouncement(Announcement $announcement, array $data): Announcement
    {
        $this->fillAnnouncement($announcement, $data);
        $announcement->save();

        return $announcement->fresh(['author', 'course']);
    }

    public function deleteAnnouncement(Announcement $announcement): void
    {
        $announcement->delete();
    }

    /**
     * Replace a lesson's prerequisites after validating ownership and cycles.
     *
     * @param  list<string>  $publicIds
     * @return list<array<string, mixed>>
     */
    public function syncPrerequisites(Lesson $lesson, array $publicIds, User $instructor): array
    {
        return DB::transaction(function () use ($lesson, $publicIds, $instructor): array {
            $lesson->loadMissing('module.course');
            $course = $lesson->module?->course;
            if ($course === null) {
                abort(404);
            }

            $candidateIds = [];
            foreach ($publicIds as $publicId) {
                $candidate = Lesson::query()
                    ->where('public_id', (string) $publicId)
                    ->whereHas('module', fn ($query) => $query->where('course_id', $course->id))
                    ->first();

                if ($candidate === null) {
                    throw ValidationException::withMessages([
                        'prerequisite_ids' => 'Every prerequisite must be a lesson in the same course.',
                    ]);
                }
                if ((int) $candidate->id === (int) $lesson->id) {
                    throw ValidationException::withMessages([
                        'prerequisite_ids' => 'A lesson cannot be its own prerequisite.',
                    ]);
                }
                $candidateIds[] = (int) $candidate->id;
            }

            $existingEdges = DB::table('lesson_prerequisites')
                ->join('lessons', 'lessons.id', '=', 'lesson_prerequisites.lesson_id')
                ->join('course_modules', 'course_modules.id', '=', 'lessons.course_module_id')
                ->where('course_modules.course_id', $course->id)
                ->where('lesson_prerequisites.lesson_id', '!=', $lesson->id)
                ->get(['lesson_prerequisites.lesson_id', 'lesson_prerequisites.prerequisite_lesson_id']);

            $adjacency = [];
            foreach ($existingEdges as $edge) {
                $adjacency[(int) $edge->lesson_id][] = (int) $edge->prerequisite_lesson_id;
            }

            foreach ($candidateIds as $candidateId) {
                $stack = [$candidateId];
                $visited = [];
                while ($stack !== []) {
                    $current = array_pop($stack);
                    if ($current === (int) $lesson->id) {
                        throw ValidationException::withMessages([
                            'prerequisite_ids' => 'This prerequisite would create a circular learning path.',
                        ]);
                    }
                    if (isset($visited[$current])) {
                        continue;
                    }
                    $visited[$current] = true;
                    foreach ($adjacency[$current] ?? [] as $next) {
                        $stack[] = $next;
                    }
                }
            }

            DB::table('lesson_prerequisites')->where('lesson_id', $lesson->id)->delete();
            $now = now();
            foreach (array_unique($candidateIds) as $candidateId) {
                DB::table('lesson_prerequisites')->insert([
                    'lesson_id' => $lesson->id,
                    'prerequisite_lesson_id' => $candidateId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->activity->log($instructor, 'curriculum.prerequisites_updated', $lesson, 'Lesson prerequisites updated.', [
                'lessonId' => $lesson->public_id,
                'prerequisites' => $publicIds,
            ]);

            $lesson->load('prerequisites');

            return $lesson->prerequisites->map(fn (Lesson $prerequisite): array => [
                'id' => $prerequisite->public_id,
                'title' => $prerequisite->title,
            ])->values()->all();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeResource(CourseResource $resource, string $urlPrefix = 'instructor'): array
    {
        return [
            'id' => $resource->public_id,
            'title' => $resource->title,
            'description' => $resource->description,
            'type' => $resource->type,
            'isDownloadable' => (bool) $resource->is_downloadable,
            'position' => (int) $resource->position,
            'externalUrl' => $resource->external_url,
            'downloadUrl' => $resource->file_path !== null
                ? '/'.$urlPrefix.'/resources/'.$resource->public_id.'/download'
                : null,
            'fileName' => $resource->file_name,
            'fileSize' => $resource->file_size,
            'mimeType' => $resource->mime_type,
            'hasFile' => $resource->file_path !== null,
            'courseId' => $resource->course?->public_id,
            'courseTitle' => $resource->course?->title,
            'createdAt' => $resource->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeSchedule(ClassSchedule $schedule): array
    {
        return [
            'id' => $schedule->public_id,
            'courseId' => $schedule->course?->public_id,
            'courseTitle' => $schedule->course?->title,
            'dayOfWeek' => (int) $schedule->day_of_week,
            'startsAt' => substr((string) $schedule->starts_at, 0, 5),
            'endsAt' => substr((string) $schedule->ends_at, 0, 5),
            'room' => $schedule->room,
            'building' => $schedule->building,
            'mode' => $schedule->mode,
            'notes' => $schedule->notes,
            'semester' => $schedule->semester !== null ? [
                'id' => $schedule->semester->public_id,
                'name' => $schedule->semester->name,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeAnnouncement(Announcement $announcement): array
    {
        return [
            'id' => $announcement->public_id,
            'title' => $announcement->title,
            'body' => $announcement->body,
            'isPinned' => (bool) $announcement->is_pinned,
            'courseId' => $announcement->course?->public_id,
            'courseTitle' => $announcement->course?->title,
            'publishedAt' => $announcement->published_at?->toISOString(),
            'createdAt' => $announcement->created_at?->toISOString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillSchedule(ClassSchedule $schedule, ?Course $course, array $data): void
    {
        foreach (['day_of_week', 'starts_at', 'ends_at', 'room', 'building', 'mode', 'notes'] as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                if (in_array($field, ['room', 'building', 'notes'], true) && $value !== null) {
                    $value = trim((string) $value) !== '' ? trim((string) $value) : null;
                }
                $schedule->{$field} = $field === 'day_of_week' ? (int) $value : $value;
            }
        }
        if (! array_key_exists('mode', $data) && $schedule->mode === null) {
            $schedule->mode = 'on_campus';
        }

        if (array_key_exists('semester_id', $data)) {
            if ($data['semester_id'] === null || $data['semester_id'] === '') {
                $schedule->semester_id = $course?->semester_id;
            } else {
                $semester = is_numeric($data['semester_id'])
                    ? Semester::query()->find((int) $data['semester_id'])
                    : Semester::query()->where('public_id', (string) $data['semester_id'])->first();
                if ($semester === null) {
                    throw ValidationException::withMessages(['semester_id' => 'The selected semester does not exist.']);
                }
                $schedule->semester_id = $semester->id;
            }
        }
        if ($schedule->semester_id === null && $course !== null) {
            $schedule->semester_id = $course->semester_id;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillAnnouncement(Announcement $announcement, array $data): void
    {
        if (array_key_exists('title', $data)) {
            $announcement->title = trim((string) $data['title']);
        }
        if (array_key_exists('body', $data)) {
            $announcement->body = trim((string) $data['body']);
        }
        if (array_key_exists('is_pinned', $data)) {
            $announcement->is_pinned = filter_var($data['is_pinned'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('published_at', $data)) {
            $announcement->published_at = $data['published_at'] !== null && $data['published_at'] !== ''
                ? Carbon::parse((string) $data['published_at'])
                : null;
        }
        if ($announcement->audience === null) {
            $announcement->audience = 'course';
        }
    }
}
