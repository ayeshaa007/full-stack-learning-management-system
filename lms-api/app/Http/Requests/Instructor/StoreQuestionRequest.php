<?php

namespace App\Http\Requests\Instructor;

use App\Models\Question;
use App\Models\QuestionBank;
use App\Services\AssessmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->isMethod('post')) {
            $bank = $this->route('bank');

            return $bank instanceof QuestionBank && $bank->course !== null && Gate::allows('update', $bank->course);
        }

        $question = $this->route('question');

        if (! $question instanceof Question) {
            return false;
        }
        $question->loadMissing('bank.course');

        return $question->bank?->course !== null && Gate::allows('update', $question->bank->course);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'type' => [$required, 'required', 'string', Rule::in(AssessmentService::QUESTION_TYPES)],
            'prompt' => [$required, 'required', 'string', 'max:10000'],
            'explanation' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'points' => ['sometimes', 'numeric', 'min:0.1', 'max:1000'],
            'correct_answer' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'case_sensitive' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'options' => ['sometimes', 'nullable', 'array', 'min:2', 'max:20'],
            'options.*.label' => ['required_with:options', 'string', 'max:500'],
            'options.*.is_correct' => ['sometimes', 'boolean'],
        ];
    }
}
