<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\GradeSubmissionRequest;
use App\Http\Requests\Instructor\StoreAssignmentRequest;
use App\Http\Requests\Instructor\UpdateAssignmentRequest;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Services\AssignmentService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstructorAssignmentController extends Controller
{
    public function index(Request $request, AssignmentService $assignments): JsonResponse
    {
        $filters = $request->validate([
            'course' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', 'in:published,draft'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Assignment::query()
            ->whereHas('course', fn ($courseQuery) => $courseQuery->where('instructor_id', $request->user()->id))
            ->with('course:id,public_id,title,course_code')
            ->withCount([
                'submissions',
                'submissions as graded_count' => fn ($submissionQuery) => $submissionQuery->where('status', 'graded'),
            ]);

        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }
        if (isset($filters['status']) && $filters['status'] !== null) {
            $query->where('is_published', $filters['status'] === 'published');
        }
        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $query->where('title', 'like', '%'.trim((string) $filters['search']).'%');
        }

        $paginator = $query
            ->orderByDesc('due_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (Assignment $assignment): array => $assignments->serializeAssignment($assignment, false, 'instructor'))
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Assignments retrieved successfully.');
    }

    public function store(
        StoreAssignmentRequest $request,
        Course $course,
        AssignmentService $assignments,
    ): JsonResponse {
        Gate::authorize('update', $course);

        $data = $request->validated();
        $file = $request->file('attachment');
        unset($data['attachment']);

        $assignment = $assignments->create($course, $request->user(), $data, $file);
        $assignment->loadCount([
            'submissions',
            'submissions as graded_count' => fn ($submissionQuery) => $submissionQuery->where('status', 'graded'),
        ]);

        return ApiResponse::success(
            $assignments->serializeAssignment($assignment, false, 'instructor'),
            'Assignment created successfully.',
            201
        );
    }

    public function show(Assignment $assignment, AssignmentService $assignments): JsonResponse
    {
        Gate::authorize('manage', $assignment);

        $assignment->load('course:id,public_id,title,course_code');
        $assignment->loadCount([
            'submissions',
            'submissions as graded_count' => fn ($submissionQuery) => $submissionQuery->where('status', 'graded'),
        ]);

        return ApiResponse::success(
            $assignments->serializeAssignment($assignment, false, 'instructor'),
            'Assignment retrieved successfully.'
        );
    }

    public function update(
        UpdateAssignmentRequest $request,
        Assignment $assignment,
        AssignmentService $assignments,
    ): JsonResponse {
        $data = $request->validated();
        $file = $request->file('attachment');
        unset($data['attachment']);

        $assignment = $assignments->update($assignment, $data, $file);
        $assignment->loadCount([
            'submissions',
            'submissions as graded_count' => fn ($submissionQuery) => $submissionQuery->where('status', 'graded'),
        ]);

        return ApiResponse::success(
            $assignments->serializeAssignment($assignment, false, 'instructor'),
            'Assignment updated successfully.'
        );
    }

    public function destroy(Assignment $assignment, AssignmentService $assignments): JsonResponse
    {
        Gate::authorize('manage', $assignment);

        $assignments->delete($assignment);

        return ApiResponse::success(null, 'Assignment deleted successfully.');
    }

    public function attachment(Assignment $assignment): StreamedResponse
    {
        Gate::authorize('manage', $assignment);

        if ($assignment->attachment_path === null || ! Storage::disk('local')->exists($assignment->attachment_path)) {
            abort(404, 'Attachment not found.');
        }

        return Storage::disk('local')->download(
            $assignment->attachment_path,
            $assignment->attachment_name ?? 'assignment-attachment',
        );
    }

    public function submissions(
        Request $request,
        Assignment $assignment,
        AssignmentService $assignments,
    ): JsonResponse {
        Gate::authorize('manage', $assignment);

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:all,submitted,graded'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = AssignmentSubmission::query()
            ->where('assignment_id', $assignment->id)
            ->with(['student:id,name,email', 'assignment']);

        $status = $filters['status'] ?? 'all';
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $paginator = $query
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (AssignmentSubmission $submission): array => $assignments->serializeSubmission($submission, 'instructor'))
            ->values()
            ->all();

        return ApiResponse::success([
            'assignment' => $assignments->serializeAssignment($assignment->load('course:id,public_id,title,course_code'), false, 'instructor'),
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Assignment submissions retrieved successfully.');
    }

    public function grade(
        GradeSubmissionRequest $request,
        AssignmentSubmission $submission,
        AssignmentService $assignments,
    ): JsonResponse {
        $graded = $assignments->grade($submission, $request->validated(), $request->user());

        return ApiResponse::success(
            $assignments->serializeSubmission($graded, 'instructor'),
            'Submission graded successfully.'
        );
    }

    public function submissionFile(AssignmentSubmission $submission): StreamedResponse
    {
        $submission->loadMissing('assignment');
        if ($submission->assignment === null) {
            abort(404);
        }
        Gate::authorize('grade', $submission->assignment);

        if ($submission->file_path === null || ! Storage::disk('local')->exists($submission->file_path)) {
            abort(404, 'Submission file not found.');
        }

        return Storage::disk('local')->download(
            $submission->file_path,
            $submission->file_name ?? 'submission-file',
        );
    }
}
