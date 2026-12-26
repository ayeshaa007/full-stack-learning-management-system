<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AcademicUnitRequest extends FormRequest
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
        $resource = (string) $this->route('resource');
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return match ($resource) {
            'faculties' => [
                'name' => [$required, 'required', 'string', 'max:255'],
                'code' => [$required, 'required', 'string', 'max:16', 'alpha_dash'],
                'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            ],
            'departments' => [
                'faculty_id' => [$required, 'required', 'string', 'max:64'],
                'name' => [$required, 'required', 'string', 'max:255'],
                'code' => [$required, 'required', 'string', 'max:16', 'alpha_dash'],
                'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            ],
            'programs' => [
                'department_id' => [$required, 'required', 'string', 'max:64'],
                'name' => [$required, 'required', 'string', 'max:255'],
                'code' => [$required, 'required', 'string', 'max:24', 'alpha_dash'],
                'degree_type' => ['sometimes', 'nullable', 'string', Rule::in(['Bachelor', 'Master', 'Doctorate', 'Diploma', 'Certificate'])],
                'duration_years' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10'],
                'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            ],
            'sessions' => [
                'name' => [$required, 'required', 'string', 'max:60'],
                'starts_on' => [$required, 'required', 'date_format:Y-m-d'],
                'ends_on' => [$required, 'required', 'date_format:Y-m-d', 'after:starts_on'],
                'status' => ['sometimes', 'string', Rule::in(['active', 'upcoming', 'completed'])],
                'is_current' => ['sometimes', 'boolean'],
            ],
            'semesters' => [
                'academic_session_id' => [$required, 'required', 'string', 'max:64'],
                'name' => [$required, 'required', 'string', 'max:60'],
                'sequence' => [$required, 'required', 'integer', 'min:1', 'max:10'],
                'starts_on' => [$required, 'required', 'date_format:Y-m-d'],
                'ends_on' => [$required, 'required', 'date_format:Y-m-d', 'after:starts_on'],
                'is_current' => ['sometimes', 'boolean'],
            ],
            default => [],
        };
    }
}
