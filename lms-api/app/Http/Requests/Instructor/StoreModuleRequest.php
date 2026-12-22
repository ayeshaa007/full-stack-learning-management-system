<?php

namespace App\Http\Requests\Instructor;

use App\Models\Course;
use App\Models\CourseModule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && Gate::allows('create', [CourseModule::class, $course]);
    }

    protected function prepareForValidation(): void
    {
        $input = [];
        foreach (['title', 'description', 'duration'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $input[$field] = trim($this->input($field));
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
            'title' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'duration' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
