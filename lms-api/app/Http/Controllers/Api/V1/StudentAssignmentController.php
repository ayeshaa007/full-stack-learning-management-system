<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\SubmitAssignmentRequest;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\AssignmentService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentAssignmentController extends Controller
{
    public function index(Request $request, AssignmentService $assignments): JsonResponse
    {
        $filters = $request->validate([
            'course' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', 'in:all,pending,submitted,graded'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();
        $courseIds = Enrollment::query()
            ->where('user_id', $user->id)
            ->approved()
            ->pluck('course_id')
            ->all();

        $query = Assignment::query()
            ->whereIn('course_id', $courseIds)
            ->where('is_published', true)
            ->whereHas('course', fn ($courseQuery) => $courseQuery->where('status', 'published'))
            ->with([
                'course:id,public_id,title,course_code',
                'studentSubmission' => fn ($submissionQuery) => $submissionQuery->where('user_id', $user->id),
            ]);

        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }

        $status = $filters['status'] ?? 'all';
        if ($status === 'pending') {
            $query->whereDoesntHave('submissions', fn ($submissionQuery) => $submissionQuery->where('user_id', $user->id));
        } elseif ($status === 'submitted') {
            $query->whereHas('submissions', fn ($submissionQuery) => $submissionQuery
                ->where('user_id', $user->id)
                ->where('status', 'submitted'));
        } elseif ($status === 'graded') {
            $query->whereHas('submissions', fn ($submissionQuery) => $submissionQuery
                ->where('user_id', $user->id)
                ->where('status', 'graded'));
        }

        $paginator = $query
            ->orderBy('due_at')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (Assignment $assignment): array => $assignments->serializeAssignment($assignment, true, 'student'))
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Assignments retrieved successfully.');
    }

    public function show(Request $request, Assignment $assignment, AssignmentService $assignments): JsonResponse
    {
        Gate::authorize('view', $assignment);

        $assignment->load([
            'course:id,public_id,title,course_code',
            'studentSubmission' => fn ($submissionQuery) => $submissionQuery->where('user_id', $request->user()->id),
        ]);

        return ApiResponse::success(
            $assignments->serializeAssignment($assignment, true, 'student'),
            'Assignment retrieved successfully.'
        );
    }

    public function submit(
        SubmitAssignmentRequest $request,
        Assignment $assignment,
        AssignmentService $assignments,
    ): JsonResponse {
        $data = $request->validated();
        $file = $request->file('file');
        unset($data['file']);

        $submission = $assignments->submit($request->user(), $assignment, $data, $file);

        return ApiResponse::success(
            $assignments->serializeSubmission($submission, 'student'),
            'Assignment submitted successfully.',
            201
        );
    }

    public function attachment(Assignment $assignment): StreamedResponse
    {
        Gate::authorize('view', $assignment);

        if ($assignment->attachment_path === null || ! Storage::disk('local')->exists($assignment->attachment_path)) {
            abort(404, 'Attachment not found.');
        }

        return Storage::disk('local')->download(
            $assignment->attachment_path,
            $assignment->attachment_name ?? 'assignment-attachment',
        );
    }

    public function submissionFile(Request $request, AssignmentSubmission $submission): StreamedResponse
    {
        if ((int) $submission->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $submission->loadMissing('assignment.course');
        if ($submission->assignment === null || $submission->assignment->course === null) {
            abort(404);
        }
        if (! $submission->assignment->course->isPublished()) {
            abort(404);
        }

        if ($submission->file_path === null || ! Storage::disk('local')->exists($submission->file_path)) {
            abort(404, 'Submission file not found.');
        }

        return Storage::disk('local')->download(
            $submission->file_path,
            $submission->file_name ?? 'submission-file',
        );
    }
}
