<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AssignmentService
{
    public function __construct(private readonly ActivityLogService $activity) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Course $course, User $instructor, array $data, ?UploadedFile $file = null): Assignment
    {
        $assignment = new Assignment();
        $assignment->course_id = $course->id;
        $assignment->created_by = $instructor->id;
        $this->fill($assignment, $data);

        if ($file !== null) {
            $this->storeAttachment($assignment, $file);
        }

        $assignment->save();

        $this->activity->log($instructor, 'assignment.created', $assignment, 'Assignment created.', [
            'courseId' => $course->public_id,
            'title' => $assignment->title,
        ]);

        return $assignment->fresh(['course']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Assignment $assignment, array $data, ?UploadedFile $file = null): Assignment
    {
        return DB::transaction(function () use ($assignment, $data, $file): Assignment {
            $locked = Assignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $this->fill($locked, $data);

            if (($data['remove_attachment'] ?? false) === true && $locked->attachment_path !== null) {
                Storage::disk('local')->delete($locked->attachment_path);
                $locked->attachment_path = null;
                $locked->attachment_name = null;
                $locked->attachment_size = null;
                $locked->attachment_mime = null;
            }

            if ($file !== null) {
                $oldPath = $locked->attachment_path;
                $this->storeAttachment($locked, $file);
                $locked->save();
                if ($oldPath !== null && $oldPath !== $locked->attachment_path) {
                    Storage::disk('local')->delete($oldPath);
                }
            } else {
                $locked->save();
            }

            return $locked->fresh(['course']);
        });
    }

    public function delete(Assignment $assignment): void
    {
        DB::transaction(function () use ($assignment): void {
            $submissionPaths = $assignment->submissions()->pluck('file_path')->filter()->all();
            if ($assignment->attachment_path !== null) {
                Storage::disk('local')->delete($assignment->attachment_path);
            }
            foreach ($submissionPaths as $path) {
                Storage::disk('local')->delete($path);
            }
            $assignment->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submit(User $student, Assignment $assignment, array $data, ?UploadedFile $file = null): AssignmentSubmission
    {
        return DB::transaction(function () use ($student, $assignment, $data, $file): AssignmentSubmission {
            $locked = Assignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $locked->loadMissing('course');

            if (! $locked->is_published || $locked->course === null || ! $locked->course->isPublished()) {
                abort(404);
            }

            $enrollment = Enrollment::query()
                ->where('user_id', $student->id)
                ->where('course_id', $locked->course_id)
                ->approved()
                ->lockForUpdate()
                ->first();

            if ($enrollment === null) {
                abort(403, 'You must have an approved enrollment in this course.');
            }

            $now = Carbon::now();
            $isLate = $now->greaterThan($locked->due_at);

            if ($isLate && ! $locked->allow_late) {
                throw ValidationException::withMessages([
                    'deadline' => 'The assignment deadline has passed and late submissions are not accepted.',
                ]);
            }

            $content = isset($data['content']) && trim((string) $data['content']) !== ''
                ? trim((string) $data['content'])
                : null;

            $existing = AssignmentSubmission::query()
                ->where('assignment_id', $locked->id)
                ->where('user_id', $student->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->status === 'graded') {
                throw ValidationException::withMessages([
                    'submission' => 'This submission has already been graded and can no longer be changed.',
                ]);
            }

            if ($content === null && $file === null && ($existing === null || $existing->file_path === null)) {
                throw ValidationException::withMessages([
                    'content' => 'Provide written work or attach a file before submitting.',
                ]);
            }

            $submission = $existing ?? new AssignmentSubmission();
            $submission->assignment_id = $locked->id;
            $submission->user_id = $student->id;
            $submission->enrollment_id = $enrollment->id;
            if ($content !== null) {
                $submission->content = $content;
            } elseif ($existing === null) {
                $submission->content = null;
            }
            $submission->submitted_at = $now;
            $submission->is_late = $isLate;
            $submission->status = 'submitted';
            $submission->score = null;
            $submission->feedback = null;
            $submission->graded_by = null;
            $submission->graded_at = null;

            $oldPath = $existing?->file_path;
            if ($file !== null) {
                $path = $file->store('assignments/submissions/'.$locked->id, 'local');
                if ($path === false) {
                    throw ValidationException::withMessages(['file' => 'The uploaded file could not be stored.']);
                }
                $submission->file_path = $path;
                $submission->file_name = $file->getClientOriginalName();
                $submission->file_size = $file->getSize();
                $submission->mime_type = $file->getClientMimeType();
            }

            $submission->save();

            if ($file !== null && $oldPath !== null && $oldPath !== $submission->file_path) {
                Storage::disk('local')->delete($oldPath);
            }

            $this->activity->log($student, 'assignment.submitted', $submission, 'Assignment submitted.', [
                'assignmentId' => $locked->public_id,
                'isLate' => $isLate,
            ]);

            return $submission->fresh(['assignment', 'student']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function grade(AssignmentSubmission $submission, array $data, User $instructor): AssignmentSubmission
    {
        return DB::transaction(function () use ($submission, $data, $instructor): AssignmentSubmission {
            $locked = AssignmentSubmission::query()->lockForUpdate()->findOrFail($submission->id);
            $locked->loadMissing('assignment');

            $rawScore = round((float) $data['score'], 2);
            $maxScore = (float) $locked->assignment->max_score;

            if ($rawScore < 0 || $rawScore > $maxScore) {
                throw ValidationException::withMessages([
                    'score' => 'The score must be between 0 and '.$maxScore.'.',
                ]);
            }

            $penalty = $locked->is_late ? (int) $locked->assignment->late_penalty_percent : 0;
            $finalScore = round($rawScore * (1 - ($penalty / 100)), 2);

            $locked->score = $finalScore;
            $locked->feedback = isset($data['feedback']) && trim((string) $data['feedback']) !== ''
                ? trim((string) $data['feedback'])
                : null;
            $locked->status = 'graded';
            $locked->graded_by = $instructor->id;
            $locked->graded_at = now();
            $locked->save();

            $this->activity->log($instructor, 'assignment.graded', $locked, 'Assignment submission graded.', [
                'assignmentId' => $locked->assignment?->public_id,
                'studentId' => $locked->user_id,
                'score' => $finalScore,
                'latePenaltyPercent' => $penalty,
            ]);

            return $locked->fresh(['assignment', 'student']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeAssignment(Assignment $assignment, bool $includeSubmission = false, string $urlPrefix = 'instructor'): array
    {
        $data = [
            'id' => $assignment->public_id,
            'title' => $assignment->title,
            'instructions' => $assignment->instructions,
            'dueAt' => $assignment->due_at?->toISOString(),
            'maxScore' => (float) $assignment->max_score,
            'allowLate' => (bool) $assignment->allow_late,
            'latePenaltyPercent' => (int) $assignment->late_penalty_percent,
            'isPublished' => (bool) $assignment->is_published,
            'attachment' => $assignment->attachment_path !== null ? [
                'name' => $assignment->attachment_name,
                'size' => $assignment->attachment_size,
                'downloadUrl' => '/'.$urlPrefix.'/assignments/'.$assignment->public_id.'/attachment',
            ] : null,
            'createdAt' => $assignment->created_at?->toISOString(),
            'updatedAt' => $assignment->updated_at?->toISOString(),
        ];

        if ($assignment->course !== null && $assignment->relationLoaded('course')) {
            $data['course'] = [
                'id' => $assignment->course->public_id,
                'title' => $assignment->course->title,
                'courseCode' => $assignment->course->course_code,
            ];
        }

        if ($assignment->relationLoaded('submissions')) {
            $data['submissionsCount'] = $assignment->submissions->count();
            $data['gradedCount'] = $assignment->submissions->where('status', 'graded')->count();
        } elseif (isset($assignment->submissions_count)) {
            $data['submissionsCount'] = (int) $assignment->submissions_count;
            $data['gradedCount'] = (int) ($assignment->graded_count ?? 0);
        }

        if ($includeSubmission && $assignment->relationLoaded('studentSubmission')) {
            $submission = $assignment->studentSubmission;
            $data['submission'] = $submission !== null ? $this->serializeSubmission($submission, $urlPrefix) : null;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeSubmission(AssignmentSubmission $submission, string $urlPrefix = 'instructor'): array
    {
        $submission->loadMissing(['assignment', 'student']);
        $maxScore = $submission->assignment !== null ? (float) $submission->assignment->max_score : 0.0;

        return [
            'id' => $submission->public_id,
            'assignmentId' => $submission->assignment?->public_id,
            'assignmentTitle' => $submission->assignment?->title,
            'student' => $submission->student !== null ? [
                'id' => $submission->student->public_id,
                'name' => $submission->student->name,
                'email' => $submission->student->email,
            ] : null,
            'content' => $submission->content,
            'submittedAt' => $submission->submitted_at?->toISOString(),
            'isLate' => (bool) $submission->is_late,
            'status' => $submission->status,
            'file' => $submission->file_path !== null ? [
                'name' => $submission->file_name,
                'size' => $submission->file_size,
                'mimeType' => $submission->mime_type,
                'downloadUrl' => '/'.$urlPrefix.'/submissions/'.$submission->public_id.'/file',
            ] : null,
            'score' => $submission->status === 'graded' ? $submission->score : null,
            'maxScore' => $maxScore,
            'percentage' => $submission->status === 'graded' && $maxScore > 0
                ? round(((float) $submission->score / $maxScore) * 100, 2)
                : null,
            'feedback' => $submission->status === 'graded' ? $submission->feedback : null,
            'gradedAt' => $submission->graded_at?->toISOString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(Assignment $assignment, array $data): void
    {
        if (array_key_exists('title', $data)) {
            $assignment->title = trim((string) $data['title']);
        }
        if (array_key_exists('instructions', $data)) {
            $assignment->instructions = $data['instructions'] !== null && trim((string) $data['instructions']) !== ''
                ? trim((string) $data['instructions'])
                : null;
        }
        if (array_key_exists('due_at', $data)) {
            $assignment->due_at = Carbon::parse((string) $data['due_at']);
        }
        if (array_key_exists('max_score', $data)) {
            $assignment->max_score = round((float) $data['max_score'], 2);
        }
        if (array_key_exists('allow_late', $data)) {
            $assignment->allow_late = filter_var($data['allow_late'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('late_penalty_percent', $data)) {
            $assignment->late_penalty_percent = (int) $data['late_penalty_percent'];
        }
        if (array_key_exists('is_published', $data)) {
            $assignment->is_published = filter_var($data['is_published'], FILTER_VALIDATE_BOOLEAN);
        }
    }

    private function storeAttachment(Assignment $assignment, UploadedFile $file): void
    {
        $path = $file->store('assignments/attachments', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['attachment' => 'The attachment could not be stored.']);
        }
        $assignment->attachment_path = $path;
        $assignment->attachment_name = $file->getClientOriginalName();
        $assignment->attachment_size = $file->getSize();
        $assignment->attachment_mime = $file->getClientMimeType();
    }
}
