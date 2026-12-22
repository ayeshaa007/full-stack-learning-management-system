<?php

namespace App\Http\Requests\Instructor;

use App\Models\CourseAnswer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateCourseAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $answer = $this->route('answer');

        return $answer instanceof CourseAnswer && Gate::allows('update', $answer);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('content') && is_string($this->input('content'))) {
            $this->merge(['content' => trim($this->input('content'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content' => ['sometimes', 'required', 'string', 'max:5000'],
        ];
    }
}
