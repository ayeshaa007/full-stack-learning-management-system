<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\StoreQuestionBankRequest;
use App\Http\Requests\Instructor\StoreQuestionRequest;
use App\Models\Course;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Services\AssessmentService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InstructorQuestionBankController extends Controller
{
    public function index(Request $request, AssessmentService $assessments): JsonResponse
    {
        $filters = $request->validate([
            'course' => ['nullable', 'string', 'max:64'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = QuestionBank::query()
            ->whereHas('course', fn ($courseQuery) => $courseQuery->where('instructor_id', $request->user()->id))
            ->with('course:id,public_id,title,course_code')
            ->withCount('questions');

        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }
        if (isset($filters['search']) && trim((string) $filters['search']) !== '') {
            $query->where('title', 'like', '%'.trim((string) $filters['search']).'%');
        }

        $paginator = $query
            ->orderBy('title')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        $items = collect($paginator->items())->map(function (QuestionBank $bank) use ($assessments): array {
            $bank->load(['questions.options']);
            $bank->questions->each(fn (Question $question) => $question->setRelation('bank', $bank));

            return $this->serializeBank($bank, true, $assessments);
        })->values()->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Question banks retrieved successfully.');
    }

    public function show(QuestionBank $bank, AssessmentService $assessments): JsonResponse
    {
        $bank->loadMissing('course');
        if ($bank->course === null) {
            abort(404);
        }
        Gate::authorize('update', $bank->course);

        $bank->load(['course:id,public_id,title,course_code', 'questions.options']);
        $bank->questions->each(fn (Question $question) => $question->setRelation('bank', $bank));

        return ApiResponse::success(
            $this->serializeBank($bank, true, $assessments),
            'Question bank retrieved successfully.'
        );
    }

    public function store(
        StoreQuestionBankRequest $request,
        Course $course,
        AssessmentService $assessments,
    ): JsonResponse {
        Gate::authorize('update', $course);

        $bank = $assessments->createBank($course, $request->user(), $request->validated());
        $bank->load('course:id,public_id,title,course_code');
        $bank->setAttribute('questions_count', 0);

        return ApiResponse::success(
            $this->serializeBank($bank, false, $assessments),
            'Question bank created successfully.',
            201
        );
    }

    public function update(
        StoreQuestionBankRequest $request,
        QuestionBank $bank,
        AssessmentService $assessments,
    ): JsonResponse {
        $bank = $assessments->updateBank($bank, $request->validated());
        $bank->load(['course:id,public_id,title,course_code', 'questions.options']);
        $bank->questions->each(fn (Question $question) => $question->setRelation('bank', $bank));

        return ApiResponse::success(
            $this->serializeBank($bank, true, $assessments),
            'Question bank updated successfully.'
        );
    }

    public function destroy(QuestionBank $bank, AssessmentService $assessments): JsonResponse
    {
        $bank->loadMissing('course');
        if ($bank->course === null) {
            abort(404);
        }
        Gate::authorize('update', $bank->course);

        $assessments->deleteBank($bank);

        return ApiResponse::success(null, 'Question bank deleted successfully.');
    }

    public function storeQuestion(
        StoreQuestionRequest $request,
        QuestionBank $bank,
        AssessmentService $assessments,
    ): JsonResponse {
        $question = $assessments->createQuestion($bank, $request->validated());
        $question->setRelation('bank', $bank);

        return ApiResponse::success(
            $assessments->serializeQuestion($question, true),
            'Question created successfully.',
            201
        );
    }

    public function updateQuestion(
        StoreQuestionRequest $request,
        Question $question,
        AssessmentService $assessments,
    ): JsonResponse {
        $question = $assessments->updateQuestion($question, $request->validated());

        return ApiResponse::success(
            $assessments->serializeQuestion($question, true),
            'Question updated successfully.'
        );
    }

    public function destroyQuestion(Question $question, AssessmentService $assessments): JsonResponse
    {
        $question->loadMissing('bank.course');
        if ($question->bank?->course === null) {
            abort(404);
        }
        Gate::authorize('update', $question->bank->course);

        $assessments->deleteQuestion($question);

        return ApiResponse::success(null, 'Question deleted successfully.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBank(QuestionBank $bank, bool $withQuestions, AssessmentService $assessments): array
    {
        $data = [
            'id' => $bank->public_id,
            'title' => $bank->title,
            'description' => $bank->description,
            'courseId' => $bank->course?->public_id,
            'courseTitle' => $bank->course?->title,
            'courseCode' => $bank->course?->course_code,
            'questionsCount' => isset($bank->questions_count)
                ? (int) $bank->questions_count
                : ($bank->relationLoaded('questions') ? $bank->questions->count() : 0),
            'createdAt' => $bank->created_at?->toISOString(),
            'updatedAt' => $bank->updated_at?->toISOString(),
        ];

        if ($withQuestions) {
            $data['questions'] = $bank->questions
                ->map(fn (Question $question): array => $assessments->serializeQuestion($question, true))
                ->values()
                ->all();
        }

        return $data;
    }
}
