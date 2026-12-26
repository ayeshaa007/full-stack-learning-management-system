<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AssignUserAcademicRequest extends FormRequest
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
        return [
            'faculty_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'department_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'program_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'academic_identifier' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
