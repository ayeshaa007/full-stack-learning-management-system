<?php

namespace App\Http\Requests\Admin;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AllocateCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && Gate::allows('moderate', $course);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'program_id' => ['required', 'string', 'max:64'],
            'semester_id' => ['required', 'string', 'max:64'],
            'course_code' => ['nullable', 'string', 'max:32'],
            'credit_units' => ['required', 'integer', 'min:1', 'max:12'],
            'requires_enrollment_approval' => ['sometimes', 'boolean'],
        ];
    }
}
