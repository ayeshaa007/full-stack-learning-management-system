<?php

namespace App\Http\Requests\Student;

use App\Models\CourseQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateCourseQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $question = $this->route('question');

        return $question instanceof CourseQuestion && Gate::allows('update', $question);
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        if ($this->has('title') && is_string($this->input('title'))) {
            $title = trim($this->input('title'));
            $input['title'] = $title === '' ? null : $title;
        }

        if ($this->has('content') && is_string($this->input('content'))) {
            $input['content'] = trim($this->input('content'));
        }

        $this->merge($input);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'content' => ['sometimes', 'required', 'string', 'max:5000'],
        ];
    }
}
