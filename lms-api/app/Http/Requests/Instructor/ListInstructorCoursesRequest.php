<?php

namespace App\Http\Requests\Instructor;

use App\Enums\CourseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListInstructorCoursesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isInstructor() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(CourseStatus::values())],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in([
                'latest',
                'oldest',
                'price_asc',
                'price_desc',
                'title_asc',
                'title_desc',
            ])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
