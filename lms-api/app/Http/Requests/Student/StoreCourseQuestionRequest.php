<?php

namespace App\Http\Requests\Student;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreCourseQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        if (! $course instanceof Course) {
            return false;
        }

        if (! $course->isPublished()) {
            abort(404);
        }

        return Gate::allows('askQuestion', $course);
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        if ($this->has('title')) {
            if (is_string($this->input('title'))) {
                $title = trim($this->input('title'));
                $input['title'] = $title === '' ? null : $title;
            }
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
            'content' => ['required', 'string', 'max:5000'],
        ];
    }
}
