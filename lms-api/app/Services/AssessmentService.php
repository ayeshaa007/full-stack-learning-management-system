<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AttemptAnswer;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionOption;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssessmentService
{
    public const QUESTION_TYPES = ['single_choice', 'multiple_choice', 'true_false', 'short_answer', 'essay'];

    public const OBJECTIVE_TYPES = ['single_choice', 'multiple_choice', 'true_false', 'short_answer'];

    public function __construct(private readonly ActivityLogService $activity) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createBank(Course $course, User $instructor, array $data): QuestionBank
    {
        $bank = new QuestionBank();
        $bank->course_id = $course->id;
        $bank->created_by = $instructor->id;
        $bank->title = trim((string) $data['title']);
        $bank->description = isset($data['description']) && trim((string) $data['description']) !== ''
            ? trim((string) $data['description'])
            : null;
        $bank->save();

        return $bank;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBank(QuestionBank $bank, array $data): QuestionBank
    {
        if (array_key_exists('title', $data)) {
            $bank->title = trim((string) $data['title']);
        }
        if (array_key_exists('description', $data)) {
            $bank->description = $data['description'] !== null && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null;
        }
        $bank->save();

        return $bank->fresh('questions.options');
    }

    public function deleteBank(QuestionBank $bank): void
    {
        $used = Question::query()
            ->where('question_bank_id', $bank->id)
            ->whereHas('assessments')
            ->exists();

        if ($used) {
            throw ValidationException::withMessages([
                'bank' => 'This question bank contains questions used by an assessment and cannot be deleted.',
            ]);
        }

        $bank->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createQuestion(QuestionBank $bank, array $data): Question
    {
        return DB::transaction(function () use ($bank, $data): Question {
            $question = new Question();
            $question->question_bank_id = $bank->id;
            $this->fillQuestion($question, $data);
            $question->save();
            $this->syncOptions($question, $data);

            return $question->fresh('options');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateQuestion(Question $question, array $data): Question
    {
        return DB::transaction(function () use ($question, $data): Question {
            $locked = Question::query()->lockForUpdate()->findOrFail($question->id);
            $this->fillQuestion($locked, $data, true);
            if ($locked->type === 'short_answer' && blank($locked->correct_answer)) {
                throw ValidationException::withMessages([
                    'correct_answer' => 'Short answer questions require an accepted correct answer.',
                ]);
            }
            $locked->save();

            $needsOptionSync = array_key_exists('options', $data)
                || array_key_exists('type', $data)
                || ($locked->type === 'true_false' && array_key_exists('correct_answer', $data));

            if ($needsOptionSync) {
                $this->syncOptions($locked, $data);
            }

            return $locked->fresh('options');
        });
    }

    public function deleteQuestion(Question $question): void
    {
        if ($question->assessments()->exists()) {
            throw ValidationException::withMessages([
                'question' => 'This question is attached to an assessment and cannot be deleted.',
            ]);
        }

        $question->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAssessment(Course $course, User $instructor, array $data): Assessment
    {
        return DB::transaction(function () use ($course, $instructor, $data): Assessment {
            $assessment = new Assessment();
            $assessment->course_id = $course->id;
            $assessment->created_by = $instructor->id;
            $this->fillAssessment($assessment, $data);
            $assessment->save();

            if (array_key_exists('questions', $data) || array_key_exists('question_ids', $data)) {
                $this->syncQuestions($assessment, $data);
            }

            $assessment->refresh();
            if ($assessment->status === 'published') {
                $this->assertPublishable($assessment);
            }

            $this->activity->log($instructor, 'assessment.created', $assessment, 'Assessment created.', [
                'courseId' => $course->public_id,
                'title' => $assessment->title,
            ]);

            return $assessment->load(['course', 'questions.options']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAssessment(Assessment $assessment, array $data): Assessment
    {
        return DB::transaction(function () use ($assessment, $data): Assessment {
            $locked = Assessment::query()->lockForUpdate()->findOrFail($assessment->id);
            $wantsQuestionSync = array_key_exists('questions', $data) || array_key_exists('question_ids', $data);

            if ($wantsQuestionSync && $locked->attempts()->exists()) {
                throw ValidationException::withMessages([
                    'questions' => 'Questions cannot be changed after students have started attempts.',
                ]);
            }

            $this->fillAssessment($locked, $data, true);
            $locked->save();

            if ($wantsQuestionSync) {
                $this->syncQuestions($locked, $data);
            }

            $locked->refresh();
            if ($locked->status === 'published') {
                $this->assertPublishable($locked);
            }

            return $locked->load(['course', 'questions.options']);
        });
    }

    public function deleteAssessment(Assessment $assessment): void
    {
        if ($assessment->attempts()->exists()) {
            throw ValidationException::withMessages([
                'assessment' => 'Assessments with recorded attempts cannot be deleted. Unpublish instead.',
            ]);
        }

        $assessment->delete();
    }

    /**
     * Start a timed attempt, resuming an active non-expired attempt when present.
     *
     * @return array{attempt: AssessmentAttempt, resumed: bool}
     */
    public function startAttempt(User $student, Assessment $assessment): array
    {
        return DB::transaction(function () use ($student, $assessment): array {
            $locked = Assessment::query()->lockForUpdate()->findOrFail($assessment->id);
            $locked->loadMissing('course');

            if ($locked->status !== 'published' || $locked->course === null || ! $locked->course->isPublished()) {
                abort(404);
            }

            $now = Carbon::now();
            if ($locked->starts_at !== null && $now->lessThan($locked->starts_at)) {
                throw ValidationException::withMessages([
                    'assessment' => 'This assessment has not opened yet.',
                ]);
            }
            if ($locked->ends_at !== null && $now->greaterThan($locked->ends_at)) {
                throw ValidationException::withMessages([
                    'assessment' => 'This assessment is closed.',
                ]);
            }

            $enrollment = Enrollment::query()
                ->where('user_id', $student->id)
                ->where('course_id', $locked->course_id)
                ->approved()
                ->first();

            if ($enrollment === null) {
                abort(403, 'You must have an approved enrollment in this course.');
            }

            $attempts = AssessmentAttempt::query()
                ->where('assessment_id', $locked->id)
                ->where('user_id', $student->id)
                ->orderBy('attempt_number')
                ->get();

            $active = $attempts->firstWhere('status', 'in_progress');
            if ($active !== null) {
                if ($active->expires_at !== null && $now->greaterThan($active->expires_at)) {
                    $active = $this->finalizeAttempt($active);
                } else {
                    return [
                        'attempt' => $active->load(['answers.question.options', 'assessment.questions.options']),
                        'resumed' => true,
                    ];
                }
            }

            if ($attempts->count() >= (int) $locked->max_attempts) {
                throw ValidationException::withMessages([
                    'attempts' => 'You have reached the maximum number of attempts for this assessment.',
                ]);
            }

            $attempt = new AssessmentAttempt();
            $attempt->assessment_id = $locked->id;
            $attempt->user_id = $student->id;
            $attempt->enrollment_id = $enrollment->id;
            $attempt->attempt_number = ((int) $attempts->max('attempt_number')) + 1;
            $attempt->status = 'in_progress';
            $attempt->started_at = $now;
            $expiresAt = null;
            if ($locked->duration_minutes !== null) {
                $expiresAt = $now->copy()->addMinutes((int) $locked->duration_minutes);
            }
            if ($locked->ends_at !== null && ($expiresAt === null || $expiresAt->greaterThan($locked->ends_at))) {
                $expiresAt = $locked->ends_at->copy();
            }
            $attempt->expires_at = $expiresAt;
            $attempt->save();

            return [
                'attempt' => $attempt->load(['answers.question.options', 'assessment.questions.options']),
                'resumed' => false,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveAnswer(User $student, AssessmentAttempt $attempt, array $data): AttemptAnswer
    {
        return DB::transaction(function () use ($student, $attempt, $data): AttemptAnswer {
            $locked = AssessmentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ((int) $locked->user_id !== (int) $student->id) {
                abort(403);
            }
            if ($locked->status !== 'in_progress') {
                throw ValidationException::withMessages([
                    'attempt' => 'This attempt has already been submitted.',
                ]);
            }
            if ($locked->expires_at !== null && Carbon::now()->greaterThan($locked->expires_at)) {
                throw ValidationException::withMessages([
                    'attempt' => 'The time limit for this attempt has expired. Submit your attempt to finalize saved answers.',
                ]);
            }

            $locked->loadMissing('assessment.questions.options');
            $assessment = $locked->assessment;
            $pivotQuestion = $assessment->questions->first(fn (Question $question): bool => $question->public_id === (string) ($data['question_id'] ?? ''));
            if ($pivotQuestion === null) {
                throw ValidationException::withMessages([
                    'question_id' => 'The selected question is not part of this assessment.',
                ]);
            }

            $question = $pivotQuestion;
            $optionIds = [];
            $answerText = null;

            if (in_array($question->type, ['single_choice', 'multiple_choice', 'true_false'], true)) {
                $submitted = $data['selected_option_ids'] ?? $data['selectedOptionIds'] ?? [];
                if (! is_array($submitted)) {
                    $submitted = [$submitted];
                }
                $validIds = $question->options->pluck('id')->map(fn ($id): int => (int) $id)->all();
                foreach ($submitted as $optionId) {
                    if (! is_numeric($optionId) || ! in_array((int) $optionId, $validIds, true)) {
                        throw ValidationException::withMessages([
                            'selected_option_ids' => 'An answer option does not belong to this question.',
                        ]);
                    }
                    $optionIds[] = (int) $optionId;
                }
                $optionIds = array_values(array_unique($optionIds));
                if (in_array($question->type, ['single_choice', 'true_false'], true) && count($optionIds) > 1) {
                    throw ValidationException::withMessages([
                        'selected_option_ids' => 'Select exactly one option for this question.',
                    ]);
                }
            } else {
                $raw = $data['answer_text'] ?? $data['answerText'] ?? null;
                $answerText = $raw !== null && trim((string) $raw) !== '' ? trim((string) $raw) : null;
            }

            $answer = AttemptAnswer::query()->firstOrNew([
                'attempt_id' => $locked->id,
                'question_id' => $question->id,
            ]);
            $answer->selected_option_ids = $optionIds !== [] ? $optionIds : null;
            $answer->answer_text = $answerText;
            $answer->awarded_points = null;
            $answer->is_correct = null;
            $answer->feedback = null;
            $answer->graded_by = null;
            $answer->graded_at = null;
            $answer->save();

            return $answer->fresh('question.options');
        });
    }

    public function submitAttempt(User $student, AssessmentAttempt $attempt): AssessmentAttempt
    {
        return DB::transaction(function () use ($student, $attempt): AssessmentAttempt {
            $locked = AssessmentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ((int) $locked->user_id !== (int) $student->id) {
                abort(403);
            }

            if ($locked->status !== 'in_progress') {
                return $locked->fresh(['answers.question.options', 'assessment']);
            }

            return $this->finalizeAttempt($locked);
        });
    }

    /**
     * Instructor manual grading for descriptive answers (and optional score
     * override for objective answers).
     *
     * @param  array<string, mixed>  $data
     */
    public function gradeAnswer(AssessmentAttempt $attempt, AttemptAnswer $answer, array $data, User $instructor): AssessmentAttempt
    {
        return DB::transaction(function () use ($attempt, $answer, $data, $instructor): AssessmentAttempt {
            $lockedAttempt = AssessmentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ((int) $answer->attempt_id !== (int) $lockedAttempt->id) {
                abort(404);
            }
            if ($lockedAttempt->status === 'in_progress') {
                throw ValidationException::withMessages([
                    'attempt' => 'Submit the attempt before grading its answers.',
                ]);
            }

            $lockedAttempt->loadMissing('assessment.questions');
            $question = $lockedAttempt->assessment->questions->firstWhere('id', $answer->question_id);
            if ($question === null) {
                abort(404);
            }

            $maxPoints = $this->pointsForPivot($question);
            $awarded = round((float) $data['awarded_points'], 2);
            if ($awarded < 0 || $awarded > $maxPoints) {
                throw ValidationException::withMessages([
                    'awarded_points' => 'Awarded points must be between 0 and '.$maxPoints.'.',
                ]);
            }

            $answer->awarded_points = $awarded;
            $answer->is_correct = $awarded >= $maxPoints && $maxPoints > 0;
            if (array_key_exists('feedback', $data)) {
                $answer->feedback = $data['feedback'] !== null && trim((string) $data['feedback']) !== ''
                    ? trim((string) $data['feedback'])
                    : null;
            }
            $answer->graded_by = $instructor->id;
            $answer->graded_at = now();
            $answer->save();

            $this->recalculateAttempt($lockedAttempt);

            return $lockedAttempt->fresh(['answers.question.options', 'assessment']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillQuestion(Question $question, array $data, bool $updating = false): void
    {
        if (! $updating || array_key_exists('type', $data)) {
            $question->type = (string) ($data['type'] ?? $question->type ?? 'single_choice');
        }
        if (! in_array($question->type, self::QUESTION_TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'Unsupported question type.']);
        }
        if (! $updating || array_key_exists('prompt', $data)) {
            $question->prompt = trim((string) ($data['prompt'] ?? ''));
        }
        if ($question->prompt === '') {
            throw ValidationException::withMessages(['prompt' => 'A question prompt is required.']);
        }
        if (array_key_exists('explanation', $data)) {
            $question->explanation = $data['explanation'] !== null && trim((string) $data['explanation']) !== ''
                ? trim((string) $data['explanation'])
                : null;
        }
        if (array_key_exists('points', $data)) {
            $question->points = round((float) $data['points'], 2);
        } else {
            $question->points = $question->points ?? 1;
        }
        if ($question->points <= 0) {
            throw ValidationException::withMessages(['points' => 'Points must be greater than zero.']);
        }
        if (array_key_exists('correct_answer', $data)) {
            $question->correct_answer = $data['correct_answer'] !== null && trim((string) $data['correct_answer']) !== ''
                ? trim((string) $data['correct_answer'])
                : null;
        }
        if (array_key_exists('case_sensitive', $data)) {
            $question->case_sensitive = filter_var($data['case_sensitive'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('position', $data)) {
            $question->position = (int) $data['position'];
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncOptions(Question $question, array $data): void
    {
        $type = $question->type;
        $options = $data['options'] ?? null;

        if ($type === 'short_answer' && blank($data['correct_answer'] ?? $question->correct_answer)) {
            throw ValidationException::withMessages([
                'correct_answer' => 'Short answer questions require an accepted correct answer.',
            ]);
        }

        if ($type === 'true_false' && (! is_array($options) || $options === [])) {
            $raw = strtolower(trim((string) ($data['correct_answer'] ?? $question->correct_answer ?? 'true')));
            $isTrue = ! in_array($raw, ['false', '0', 'no', 'f'], true);
            $options = [
                ['label' => 'True', 'is_correct' => $isTrue],
                ['label' => 'False', 'is_correct' => ! $isTrue],
            ];
        }

        $question->options()->delete();

        if (in_array($type, ['single_choice', 'multiple_choice', 'true_false'], true)) {
            if (! is_array($options) || count($options) < 2) {
                throw ValidationException::withMessages([
                    'options' => 'Choice questions need at least two options.',
                ]);
            }

            $correctCount = 0;
            $position = 0;
            foreach (array_values($options) as $index => $option) {
                $label = trim((string) (is_array($option) ? ($option['label'] ?? '') : $option));
                if ($label === '') {
                    throw ValidationException::withMessages([
                        "options.{$index}.label" => 'Each option needs a label.',
                    ]);
                }
                $isCorrect = is_array($option) && filter_var($option['is_correct'] ?? $option['isCorrect'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($isCorrect) {
                    $correctCount++;
                }
                $row = new QuestionOption();
                $row->question_id = $question->id;
                $row->label = $label;
                $row->is_correct = $isCorrect;
                $row->position = $position++;
                $row->save();
            }

            if ($correctCount === 0) {
                throw ValidationException::withMessages([
                    'options' => 'Mark at least one option as correct.',
                ]);
            }
            if ($type !== 'multiple_choice' && $correctCount !== 1) {
                throw ValidationException::withMessages([
                    'options' => 'This question type requires exactly one correct option.',
                ]);
            }
        } else {
            $question->options()->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillAssessment(Assessment $assessment, array $data, bool $updating = false): void
    {
        if (! $updating || array_key_exists('title', $data)) {
            $assessment->title = trim((string) ($data['title'] ?? ''));
        }
        if ($assessment->title === '') {
            throw ValidationException::withMessages(['title' => 'An assessment title is required.']);
        }
        if (array_key_exists('instructions', $data)) {
            $assessment->instructions = $data['instructions'] !== null && trim((string) $data['instructions']) !== ''
                ? trim((string) $data['instructions'])
                : null;
        }
        if (! $updating || array_key_exists('type', $data)) {
            $assessment->type = (string) ($data['type'] ?? $assessment->type ?? 'quiz');
        }
        if (! in_array($assessment->type, Assessment::TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'Assessment type must be quiz, exam, or practice.']);
        }
        if (array_key_exists('duration_minutes', $data)) {
            $assessment->duration_minutes = $data['duration_minutes'] !== null ? (int) $data['duration_minutes'] : null;
        }
        if (array_key_exists('starts_at', $data)) {
            $assessment->starts_at = $data['starts_at'] !== null && $data['starts_at'] !== '' ? Carbon::parse((string) $data['starts_at']) : null;
        }
        if (array_key_exists('ends_at', $data)) {
            $assessment->ends_at = $data['ends_at'] !== null && $data['ends_at'] !== '' ? Carbon::parse((string) $data['ends_at']) : null;
        }
        if ($assessment->starts_at !== null && $assessment->ends_at !== null && $assessment->ends_at->lessThanOrEqualTo($assessment->starts_at)) {
            throw ValidationException::withMessages(['ends_at' => 'The end time must be after the start time.']);
        }
        if (array_key_exists('max_attempts', $data)) {
            $assessment->max_attempts = (int) $data['max_attempts'];
        }
        if ($assessment->max_attempts === null) {
            $assessment->max_attempts = 1;
        }
        if ($assessment->max_attempts < 1) {
            throw ValidationException::withMessages(['max_attempts' => 'At least one attempt must be allowed.']);
        }
        if (array_key_exists('passing_percent', $data)) {
            $assessment->passing_percent = round((float) $data['passing_percent'], 2);
        }
        if ($assessment->passing_percent === null) {
            $assessment->passing_percent = 50;
        }
        if ($assessment->passing_percent < 0 || $assessment->passing_percent > 100) {
            throw ValidationException::withMessages(['passing_percent' => 'Passing percentage must be between 0 and 100.']);
        }
        if (array_key_exists('shuffle_questions', $data)) {
            $assessment->shuffle_questions = filter_var($data['shuffle_questions'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('show_results', $data)) {
            $assessment->show_results = filter_var($data['show_results'], FILTER_VALIDATE_BOOLEAN);
        }
        if (! $updating || array_key_exists('status', $data)) {
            $assessment->status = (string) ($data['status'] ?? $assessment->status ?? 'draft');
        }
        if (! in_array($assessment->status, Assessment::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Assessment status must be draft or published.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncQuestions(Assessment $assessment, array $data): void
    {
        $rawItems = $data['questions'] ?? null;
        if ($rawItems === null && isset($data['question_ids']) && is_array($data['question_ids'])) {
            $rawItems = array_map(fn ($id): array => ['question_id' => $id], $data['question_ids']);
        }
        if (! is_array($rawItems)) {
            return;
        }

        $assessment->loadMissing('questions');
        $existingIdsByPublic = $assessment->questions->pluck('id', 'public_id')->all();
        $sync = [];
        $position = 0;

        foreach (array_values($rawItems) as $index => $item) {
            $publicId = is_array($item) ? (string) ($item['question_id'] ?? $item['questionId'] ?? $item['id'] ?? '') : (string) $item;
            $question = Question::query()
                ->where('public_id', $publicId)
                ->whereHas('bank', fn ($query) => $query->where('course_id', $assessment->course_id))
                ->first();

            if ($question === null) {
                throw ValidationException::withMessages([
                    "questions.{$index}" => 'Each selected question must belong to a question bank in this course.',
                ]);
            }

            $points = null;
            if (is_array($item) && array_key_exists('points', $item) && $item['points'] !== null && $item['points'] !== '') {
                $points = round((float) $item['points'], 2);
                if ($points <= 0) {
                    throw ValidationException::withMessages([
                        "questions.{$index}.points" => 'Question points must be greater than zero.',
                    ]);
                }
            }

            $sync[$question->id] = [
                'points' => $points,
                'position' => $position++,
            ];
        }

        $assessment->questions()->sync($sync);
    }

    private function assertPublishable(Assessment $assessment): void
    {
        if (! $assessment->questions()->exists()) {
            throw ValidationException::withMessages([
                'questions' => 'Add at least one question before publishing this assessment.',
            ]);
        }
    }

    private function finalizeAttempt(AssessmentAttempt $attempt): AssessmentAttempt
    {
        $attempt->loadMissing('assessment.questions.options');
        $assessment = $attempt->assessment;
        $answers = AttemptAnswer::query()
            ->where('attempt_id', $attempt->id)
            ->get()
            ->keyBy('question_id');

        $now = Carbon::now();
        foreach ($assessment->questions as $question) {
            $answer = $answers->get($question->id);
            if ($answer === null) {
                $answer = new AttemptAnswer();
                $answer->attempt_id = $attempt->id;
                $answer->question_id = $question->id;
            }
            $points = $this->pointsForPivot($question);

            if (in_array($question->type, self::OBJECTIVE_TYPES, true)) {
                $this->autoGrade($question, $answer, $points, $now);
            } else {
                $hasText = $answer->answer_text !== null && trim((string) $answer->answer_text) !== '';
                if (! $hasText) {
                    $answer->awarded_points = 0;
                    $answer->is_correct = false;
                    $answer->graded_at = $now;
                } else {
                    $answer->awarded_points = null;
                    $answer->is_correct = null;
                }
            }
            $answer->save();
        }

        $attempt->submitted_at = $now;
        $this->recalculateAttempt($attempt);

        return $attempt->fresh(['answers.question.options', 'assessment']);
    }

    private function autoGrade(Question $question, AttemptAnswer $answer, float $maxPoints, Carbon $now): void
    {
        $selected = array_map('intval', $answer->selected_option_ids ?? []);
        sort($selected);
        $correctIds = $question->options->where('is_correct', true)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        sort($correctIds);

        $isCorrect = false;
        if (in_array($question->type, ['single_choice', 'true_false', 'multiple_choice'], true)) {
            $isCorrect = $correctIds !== [] && $selected === $correctIds;
        } elseif ($question->type === 'short_answer') {
            $answerText = trim((string) ($answer->answer_text ?? ''));
            $accepted = preg_split('/\r\n|\r|\n|\|/', (string) $question->correct_answer) ?: [];
            foreach ($accepted as $candidate) {
                $candidate = trim($candidate);
                if ($candidate === '') {
                    continue;
                }
                $match = $question->case_sensitive
                    ? $answerText === $candidate
                    : mb_strtolower($answerText) === mb_strtolower($candidate);
                if ($match && $answerText !== '') {
                    $isCorrect = true;
                    break;
                }
            }
        }

        $answer->awarded_points = $isCorrect ? $maxPoints : 0.0;
        $answer->is_correct = $isCorrect;
        $answer->graded_by = null;
        $answer->graded_at = $now;
    }

    private function recalculateAttempt(AssessmentAttempt $attempt): void
    {
        $attempt->loadMissing(['assessment.questions', 'answers']);
        $answers = $attempt->answers->keyBy('question_id');
        $maxScore = 0.0;
        $earned = 0.0;
        $pendingManual = false;

        foreach ($attempt->assessment->questions as $question) {
            $points = $this->pointsForPivot($question);
            $maxScore += $points;
            $answer = $answers->get($question->id);
            if ($answer === null || $answer->awarded_points === null) {
                if ($answer !== null && $question->type === 'essay' && trim((string) $answer->answer_text) !== '') {
                    $pendingManual = true;
                }
                continue;
            }
            $earned += (float) $answer->awarded_points;
        }

        $attempt->max_score = round($maxScore, 2);
        $attempt->score = round($earned, 2);
        $attempt->percentage = $maxScore > 0 ? round(($earned / $maxScore) * 100, 2) : 0.0;

        if ($pendingManual) {
            $attempt->status = 'submitted';
            $attempt->passed = null;
            $attempt->graded_at = null;
        } else {
            $attempt->status = 'graded';
            $attempt->passed = $attempt->percentage >= (float) $attempt->assessment->passing_percent;
            $attempt->graded_at = now();
        }
        $attempt->save();
    }

    private function pointsForPivot(Question $question): float
    {
        $pivot = $question->pivot;
        if ($pivot !== null && $pivot->points !== null) {
            return (float) $pivot->points;
        }

        return (float) $question->points;
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeQuestion(Question $question, bool $includeAnswers = true): array
    {
        $data = [
            'id' => $question->public_id,
            'bankId' => $question->bank?->public_id,
            'type' => $question->type,
            'prompt' => $question->prompt,
            'points' => (float) $question->points,
            'position' => (int) $question->position,
            'options' => $question->options->map(fn (QuestionOption $option): array => [
                'id' => (int) $option->id,
                'label' => $option->label,
                'position' => (int) $option->position,
                'isCorrect' => $includeAnswers ? (bool) $option->is_correct : null,
            ])->values()->all(),
        ];

        if ($includeAnswers) {
            $data['explanation'] = $question->explanation;
            $data['correctAnswer'] = $question->correct_answer;
            $data['caseSensitive'] = (bool) $question->case_sensitive;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeAssessment(Assessment $assessment, bool $forInstructor = false): array
    {
        $data = [
            'id' => $assessment->public_id,
            'title' => $assessment->title,
            'instructions' => $assessment->instructions,
            'type' => $assessment->type,
            'durationMinutes' => $assessment->duration_minutes !== null ? (int) $assessment->duration_minutes : null,
            'startsAt' => $assessment->starts_at?->toISOString(),
            'endsAt' => $assessment->ends_at?->toISOString(),
            'maxAttempts' => (int) $assessment->max_attempts,
            'passingPercent' => (float) $assessment->passing_percent,
            'shuffleQuestions' => (bool) $assessment->shuffle_questions,
            'showResults' => (bool) $assessment->show_results,
            'status' => $assessment->status,
            'createdAt' => $assessment->created_at?->toISOString(),
        ];

        if ($assessment->relationLoaded('course') && $assessment->course !== null) {
            $data['course'] = [
                'id' => $assessment->course->public_id,
                'title' => $assessment->course->title,
                'courseCode' => $assessment->course->course_code,
            ];
        }

        if ($assessment->relationLoaded('questions')) {
            $data['questionsCount'] = $assessment->questions->count();
            $data['totalPoints'] = round($assessment->questions->sum(
                fn (Question $question): float => $question->pivot?->points !== null ? (float) $question->pivot->points : (float) $question->points
            ), 2);
            if ($forInstructor) {
                $data['questions'] = $assessment->questions->map(fn (Question $question): array => array_merge(
                    $this->serializeQuestion($question),
                    ['assignedPoints' => $question->pivot?->points !== null ? (float) $question->pivot->points : null],
                ))->values()->all();
            }
        } elseif (isset($assessment->questions_count)) {
            $data['questionsCount'] = (int) $assessment->questions_count;
        }

        if (isset($assessment->attempts_count)) {
            $data['attemptsCount'] = (int) $assessment->attempts_count;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeAttempt(AssessmentAttempt $attempt, bool $revealResults, bool $forInstructor = false): array
    {
        $attempt->loadMissing(['assessment.questions.options', 'answers.question.options', 'user']);
        $show = $revealResults || $forInstructor;
        $questionsById = $attempt->assessment?->questions?->keyBy('id') ?? collect();

        $data = [
            'id' => $attempt->public_id,
            'assessmentId' => $attempt->assessment?->public_id,
            'assessmentTitle' => $attempt->assessment?->title,
            'attemptNumber' => (int) $attempt->attempt_number,
            'status' => $attempt->status,
            'startedAt' => $attempt->started_at?->toISOString(),
            'expiresAt' => $attempt->expires_at?->toISOString(),
            'submittedAt' => $attempt->submitted_at?->toISOString(),
            'score' => $show && $attempt->score !== null ? round((float) $attempt->score, 2) : null,
            'maxScore' => $show && $attempt->max_score !== null ? round((float) $attempt->max_score, 2) : null,
            'percentage' => $show && $attempt->percentage !== null ? round((float) $attempt->percentage, 2) : null,
            'passed' => $show ? $attempt->passed : null,
            'gradedAt' => $show ? $attempt->graded_at?->toISOString() : null,
            'showResults' => (bool) ($attempt->assessment?->show_results ?? false),
        ];

        if ($forInstructor && $attempt->user !== null) {
            $data['student'] = [
                'id' => $attempt->user->public_id,
                'name' => $attempt->user->name,
                'email' => $attempt->user->email,
            ];
        }

        $data['answers'] = $attempt->answers->map(function (AttemptAnswer $answer) use ($show, $forInstructor, $questionsById): array {
            $question = $answer->question ?? $questionsById->get($answer->question_id);
            $maxPoints = null;
            if ($question !== null) {
                $pivot = $question->pivot;
                $maxPoints = $pivot !== null && $pivot->points !== null
                    ? (float) $pivot->points
                    : (float) $question->points;
            }

            $row = [
                'id' => $answer->public_id,
                'questionId' => $question?->public_id,
                'questionType' => $question?->type,
                'prompt' => $question?->prompt,
                'selectedOptionIds' => $answer->selected_option_ids ?? [],
                'answerText' => $answer->answer_text,
            ];
            if ($show) {
                $row['awardedPoints'] = $answer->awarded_points !== null ? round((float) $answer->awarded_points, 2) : null;
                $row['isCorrect'] = $answer->is_correct;
                $row['feedback'] = $answer->feedback;
                $row['gradedAt'] = $answer->graded_at?->toISOString();
            }
            if ($forInstructor && $question !== null) {
                $row['maxPoints'] = $maxPoints;
                $row['explanation'] = $question->explanation;
                $row['correctAnswer'] = $question->correct_answer;
                $row['correctOptionIds'] = in_array($question->type, ['single_choice', 'multiple_choice', 'true_false'], true)
                    ? $question->options->where('is_correct', true)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all()
                    : [];
            }

            return $row;
        })->values()->all();

        return $data;
    }

    /**
     * Questions safe for a student during an active attempt: no answer keys.
     *
     * @return list<array<string, mixed>>
     */
    public function attemptQuestions(AssessmentAttempt $attempt): array
    {
        $attempt->loadMissing('assessment.questions.options');
        $questions = $attempt->assessment->questions;
        if ($attempt->assessment->shuffle_questions) {
            $questions = $questions->shuffle()->values();
        }

        return $questions->map(fn (Question $question): array => [
            'id' => $question->public_id,
            'type' => $question->type,
            'prompt' => $question->prompt,
            'points' => $question->pivot?->points !== null ? (float) $question->pivot->points : (float) $question->points,
            'position' => $question->pivot?->position ?? $question->position,
            'options' => $question->options->map(fn (QuestionOption $option): array => [
                'id' => (int) $option->id,
                'label' => $option->label,
                'position' => (int) $option->position,
            ])->values()->all(),
        ])->values()->all();
    }
}
