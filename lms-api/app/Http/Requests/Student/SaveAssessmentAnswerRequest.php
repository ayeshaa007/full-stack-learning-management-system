<?php

namespace App\Http\Requests\Student;

use App\Models\AssessmentAttempt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveAssessmentAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $attempt = $this->route('attempt');

        return $attempt instanceof AssessmentAttempt && Gate::allows('viewAttempt', $attempt);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question_id' => ['required', 'string', 'max:64'],
            'selected_option_ids' => ['nullable', 'array'],
            'selected_option_ids.*' => ['integer', 'min:1'],
            'answer_text' => ['nullable', 'string', 'max:20000'],
        ];
    }
}
