<?php

namespace App\Http\Requests\Admin;

use App\Enums\CourseStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListAdminCoursesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        if ($this->has('search') && is_string($this->input('search'))) {
            $input['search'] = trim($this->input('search'));
        }

        foreach (['status', 'sort'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $input[$field] = strtolower(trim($this->input($field)));
            }
        }

        $this->merge($input);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(CourseStatus::values())],
            'category_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'instructor_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in([
                'latest',
                'oldest',
                'title_asc',
                'title_desc',
                'price_asc',
                'price_desc',
            ])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
