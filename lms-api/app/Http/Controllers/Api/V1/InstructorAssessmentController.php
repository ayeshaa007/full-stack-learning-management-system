<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\GradeAttemptAnswerRequest;
use App\Http\Requests\Instructor\StoreAssessmentRequest;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Services\AssessmentService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InstructorAssessmentController extends Controller
{
    public function index(Request $request, AssessmentService $assessments): JsonResponse
    {
        $filters = $request->validate([
            'course' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', 'in:draft,published'],
            'type' => ['nullable', 'string', 'in:quiz,exam,practice'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Assessment::query()
            ->whereHas('course', fn ($courseQuery) => $courseQuery->where('instructor_id', $request->user()->id))
            ->with(['course:id,public_id,title,course_code', 'questions'])
            ->withCount('attempts');

        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }
        if (isset($filters['status']) && $filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['type']) && $filters['type'] !== null) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $query->where('title', 'like', '%'.trim((string) $filters['search']).'%');
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (Assessment $assessment): array => $assessments->serializeAssessment($assessment, false))
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Assessments retrieved successfully.');
    }

    public function store(
        StoreAssessmentRequest $request,
        Course $course,
        AssessmentService $assessments,
    ): JsonResponse {
        Gate::authorize('update', $course);

        $assessment = $assessments->createAssessment($course, $request->user(), $request->validated());
        $assessment->load(['course:id,public_id,title,course_code', 'questions.options']);
        $assessment->setAttribute('attempts_count', 0);

        return ApiResponse::success(
            $assessments->serializeAssessment($assessment, true),
            'Assessment created successfully.',
            201
        );
    }

    public function show(Assessment $assessment, AssessmentService $assessments): JsonResponse
    {
        Gate::authorize('manage', $assessment);

        $assessment->load(['course:id,public_id,title,course_code', 'questions.options']);
        $assessment->loadCount('attempts');

        return ApiResponse::success(
            $assessments->serializeAssessment($assessment, true),
            'Assessment retrieved successfully.'
        );
    }

    public function update(
        StoreAssessmentRequest $request,
        Assessment $assessment,
        AssessmentService $assessments,
    ): JsonResponse {
        $assessment = $assessments->updateAssessment($assessment, $request->validated());
        $assessment->load(['course:id,public_id,title,course_code', 'questions.options']);
        $assessment->loadCount('attempts');

        return ApiResponse::success(
            $assessments->serializeAssessment($assessment, true),
            'Assessment updated successfully.'
        );
    }

    public function destroy(Assessment $assessment, AssessmentService $assessments): JsonResponse
    {
        Gate::authorize('manage', $assessment);

        $assessments->deleteAssessment($assessment);

        return ApiResponse::success(null, 'Assessment deleted successfully.');
    }

    public function attempts(Request $request, Assessment $assessment, AssessmentService $assessments): JsonResponse
    {
        Gate::authorize('manage', $assessment);

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:all,in_progress,submitted,graded'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = AssessmentAttempt::query()
            ->where('assessment_id', $assessment->id)
            ->with(['user:id,name,email', 'assessment', 'answers.question.options']);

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
            ->map(fn (AssessmentAttempt $attempt): array => $assessments->serializeAttempt($attempt, true, true))
            ->values()
            ->all();

        $assessment->load(['course:id,public_id,title,course_code', 'questions']);
        $assessment->loadCount('attempts');

        return ApiResponse::success([
            'assessment' => $assessments->serializeAssessment($assessment, false),
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Assessment attempts retrieved successfully.');
    }

    public function showAttempt(AssessmentAttempt $attempt, AssessmentService $assessments): JsonResponse
    {
        Gate::authorize('gradeAttempt', $attempt);

        $attempt->loadMissing(['assessment.course', 'assessment.questions.options', 'answers.question.options', 'user']);

        return ApiResponse::success([
            'attempt' => $assessments->serializeAttempt($attempt, true, true),
            'questions' => $assessments->attemptQuestions($attempt),
        ], 'Assessment attempt retrieved successfully.');
    }

    public function gradeAnswer(
        GradeAttemptAnswerRequest $request,
        AssessmentAttempt $attempt,
        AttemptAnswer $answer,
        AssessmentService $assessments,
    ): JsonResponse {
        Gate::authorize('gradeAttempt', $attempt);

        $result = $assessments->gradeAnswer($attempt, $answer, $request->validated(), $request->user());

        return ApiResponse::success(
            $assessments->serializeAttempt($result, true, true),
            'Answer graded successfully.'
        );
    }
}
