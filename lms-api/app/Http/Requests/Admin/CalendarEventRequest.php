<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalendarEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'type' => ['sometimes', 'string', Rule::in(['event', 'holiday', 'exam', 'deadline', 'registration', 'lecture', 'other'])],
            'starts_at' => [$required, 'required', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
            'all_day' => ['sometimes', 'boolean'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'audience' => ['sometimes', 'string', Rule::in(['all', 'students', 'instructors'])],
            'is_published' => ['sometimes', 'boolean'],
            'course_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'semester_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'academic_session_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
