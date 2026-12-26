<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\SaveAssessmentAnswerRequest;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Enrollment;
use App\Services\AssessmentService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudentAssessmentController extends Controller
{
    public function index(Request $request, AssessmentService $assessments): JsonResponse
    {
        $filters = $request->validate([
            'course' => ['nullable', 'string', 'max:64'],
            'availability' => ['nullable', 'string', 'in:all,available,upcoming,closed'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();
        $courseIds = Enrollment::query()
            ->where('user_id', $user->id)
            ->approved()
            ->pluck('course_id')
            ->all();

        $query = Assessment::query()
            ->whereIn('course_id', $courseIds)
            ->where('status', 'published')
            ->whereHas('course', fn ($courseQuery) => $courseQuery->where('status', 'published'))
            ->with([
                'course:id,public_id,title,course_code',
                'questions',
                'attempts' => fn ($attemptQuery) => $attemptQuery
                    ->where('user_id', $user->id)
                    ->orderBy('attempt_number'),
            ]);

        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }

        $now = Carbon::now();
        $availability = $filters['availability'] ?? 'all';
        if ($availability === 'available') {
            $query->where(fn ($window) => $window->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
                ->where(fn ($window) => $window->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
        } elseif ($availability === 'upcoming') {
            $query->whereNotNull('starts_at')->where('starts_at', '>', $now);
        } elseif ($availability === 'closed') {
            $query->whereNotNull('ends_at')->where('ends_at', '<', $now);
        }

        $paginator = $query
            ->orderByRaw('COALESCE(starts_at, ends_at, created_at) asc')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        $items = collect($paginator->items())->map(function (Assessment $assessment) use ($assessments, $now): array {
            $serialized = $assessments->serializeAssessment($assessment, false);
            $serialized['userState'] = $this->userState($assessment, $now);

            return $serialized;
        })->values()->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Assessments retrieved successfully.');
    }

    public function show(Request $request, Assessment $assessment, AssessmentService $assessments): JsonResponse
    {
        Gate::authorize('attempt', $assessment);

        $assessment->load([
            'course:id,public_id,title,course_code',
            'questions',
            'attempts' => fn ($attemptQuery) => $attemptQuery
                ->where('user_id', $request->user()->id)
                ->with('answers')
                ->orderBy('attempt_number'),
        ]);

        $payload = $assessments->serializeAssessment($assessment, false);
        $payload['userState'] = $this->userState($assessment, Carbon::now());
        $payload['attempts'] = $assessment->attempts->map(
            fn (AssessmentAttempt $attempt): array => $assessments->serializeAttempt(
                $attempt,
                (bool) $assessment->show_results && $attempt->status !== 'in_progress',
                false,
            )
        )->values()->all();

        return ApiResponse::success($payload, 'Assessment retrieved successfully.');
    }

    public function startAttempt(Request $request, Assessment $assessment, AssessmentService $assessments): JsonResponse
    {
        Gate::authorize('attempt', $assessment);

        $result = $assessments->startAttempt($request->user(), $assessment);
        $attempt = $result['attempt'];
        $resumed = $result['resumed'];

        return ApiResponse::success([
            'attempt' => $assessments->serializeAttempt($attempt, false, false),
            'questions' => $assessments->attemptQuestions($attempt),
            'resumed' => $resumed,
        ], $resumed ? 'Attempt resumed successfully.' : 'Attempt started successfully.', $resumed ? 200 : 201);
    }

    public function showAttempt(Request $request, AssessmentAttempt $attempt, AssessmentService $assessments): JsonResponse
    {
        Gate::authorize('viewAttempt', $attempt);
        $attempt->load(['assessment.course', 'assessment.questions.options', 'answers']);

        $autoSubmitted = false;
        if ($attempt->status === 'in_progress' && $attempt->expires_at !== null && Carbon::now()->greaterThan($attempt->expires_at)) {
            $attempt = $assessments->submitAttempt($request->user(), $attempt);
            $autoSubmitted = true;
        }

        $reveal = (bool) $attempt->assessment?->show_results && $attempt->status !== 'in_progress';
        $payload = [
            'attempt' => $assessments->serializeAttempt($attempt, $reveal, false),
            'autoSubmitted' => $autoSubmitted,
        ];
        if ($attempt->status === 'in_progress') {
            $payload['questions'] = $assessments->attemptQuestions($attempt);
        }

        return ApiResponse::success($payload, 'Assessment attempt retrieved successfully.');
    }

    public function saveAnswer(
        SaveAssessmentAnswerRequest $request,
        AssessmentAttempt $attempt,
        AssessmentService $assessments,
    ): JsonResponse {
        $answer = $assessments->saveAnswer($request->user(), $attempt, $request->validated());
        $answer->loadMissing('question');

        return ApiResponse::success([
            'questionId' => $answer->question?->public_id,
            'selectedOptionIds' => $answer->selected_option_ids ?? [],
            'answerText' => $answer->answer_text,
            'savedAt' => $answer->updated_at?->toISOString(),
        ], 'Answer saved successfully.');
    }

    public function submitAttempt(Request $request, AssessmentAttempt $attempt, AssessmentService $assessments): JsonResponse
    {
        Gate::authorize('viewAttempt', $attempt);

        $attempt = $assessments->submitAttempt($request->user(), $attempt);
        $attempt->loadMissing('assessment');

        return ApiResponse::success(
            $assessments->serializeAttempt($attempt, (bool) $attempt->assessment?->show_results, false),
            'Assessment submitted successfully.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function userState(Assessment $assessment, Carbon $now): array
    {
        $attempts = $assessment->relationLoaded('attempts') ? $assessment->attempts : collect();
        $active = $attempts->firstWhere('status', 'in_progress');
        $graded = $attempts->where('status', 'graded');
        $awaitingManual = $attempts->where('status', 'submitted');
        $canAttempt = $attempts->count() < (int) $assessment->max_attempts;

        $state = [
            'attemptsCount' => $attempts->count(),
            'remainingAttempts' => max(0, (int) $assessment->max_attempts - $attempts->count()),
            'canAttempt' => $canAttempt && ($assessment->starts_at === null || $now->greaterThanOrEqualTo($assessment->starts_at))
                && ($assessment->ends_at === null || $now->lessThanOrEqualTo($assessment->ends_at)),
            'hasActiveAttempt' => $active !== null,
            'activeAttemptId' => $active?->public_id,
            'pendingManualGrading' => $awaitingManual->count(),
            'bestPercentage' => null,
            'latestPercentage' => null,
        ];

        if ((bool) $assessment->show_results) {
            $state['bestPercentage'] = $graded->isNotEmpty()
                ? round((float) $graded->max('percentage'), 2)
                : null;
            $latest = $graded->sortByDesc('attempt_number')->first();
            $state['latestPercentage'] = $latest !== null && $latest->percentage !== null
                ? round((float) $latest->percentage, 2)
                : null;
        }

        return $state;
    }
}
