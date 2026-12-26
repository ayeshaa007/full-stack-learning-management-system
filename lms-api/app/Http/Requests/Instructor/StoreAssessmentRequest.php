<?php

namespace App\Http\Requests\Instructor;

use App\Models\Assessment;
use App\Models\Course;
use App\Services\AssessmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->isMethod('post')) {
            $course = $this->route('course');

            return $course instanceof Course && Gate::allows('update', $course);
        }

        $assessment = $this->route('assessment');

        return $assessment instanceof Assessment && Gate::allows('manage', $assessment);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';
        $statusRequired = $this->isMethod('post') ? 'sometimes' : 'sometimes';

        return [
            'title' => [$required, 'required', 'string', 'max:255'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'type' => ['sometimes', 'string', Rule::in(Assessment::TYPES)],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:600'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
            'max_attempts' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'passing_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'shuffle_questions' => ['sometimes', 'boolean'],
            'show_results' => ['sometimes', 'boolean'],
            'status' => [$statusRequired, 'string', Rule::in(Assessment::STATUSES)],
            'questions' => ['sometimes', 'nullable', 'array'],
            'questions.*.question_id' => ['required_with:questions', 'string', 'max:64'],
            'questions.*.points' => ['sometimes', 'nullable', 'numeric', 'min:0.1', 'max:1000'],
            'question_ids' => ['sometimes', 'nullable', 'array'],
            'question_ids.*' => ['string', 'max:64'],
        ];
    }
}
