<?php

namespace App\Http\Requests\Instructor;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Rules\SafeThumbnail;
use App\Support\CourseLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && Gate::allows('update', $course);
    }

    protected function prepareForValidation(): void
    {
        $input = [];

        foreach (['title', 'description', 'level', 'start_date', 'thumbnail'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $input[$field] = trim($this->input($field));
            }
        }

        if ($this->has('status') && is_string($this->input('status'))) {
            $input['status'] = strtolower(trim($this->input('status')));
        }

        if ($this->has('category_id') && is_numeric($this->input('category_id'))) {
            $input['category_id'] = (int) $this->input('category_id');
        }

        if ($this->has('price_cents') && is_numeric($this->input('price_cents'))) {
            $input['price_cents'] = (int) $this->input('price_cents');
        }

        $this->merge($input);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'thumbnail' => ['sometimes', 'nullable', 'string', 'max:2500000', new SafeThumbnail()],
            'category_id' => ['sometimes', 'required', 'integer', Rule::exists('categories', 'id')],
            'level' => ['sometimes', 'nullable', 'string', Rule::in(CourseLevel::values())],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'price_cents' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'status' => ['sometimes', 'required', 'string', Rule::in(CourseStatus::values())],
            'program_id' => ['sometimes', 'nullable', 'integer', Rule::exists('programs', 'id')],
            'semester_id' => ['sometimes', 'nullable', 'integer', Rule::exists('semesters', 'id')],
            'course_code' => ['sometimes', 'nullable', 'string', 'max:32'],
            'credit_units' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:60'],
        ];
    }
}
