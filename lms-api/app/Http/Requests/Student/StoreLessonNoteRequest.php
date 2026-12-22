<?php

namespace App\Http\Requests\Student;

use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreLessonNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lesson = $this->route('lesson');

        if (! $lesson instanceof Lesson) {
            return false;
        }

        $lesson->loadMissing('module.course');
        $course = $lesson->module?->course;

        if ($course === null) {
            return false;
        }

        if (! $course->isPublished()) {
            abort(404);
        }

        return Gate::allows('learn', $course);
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
            'content' => ['required', 'string', 'max:5000'],
        ];
    }
}
