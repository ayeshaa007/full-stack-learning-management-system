<?php

namespace App\Http\Requests\Instructor;

use App\Models\CourseModule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $module = $this->route('module');

        return $module instanceof CourseModule && Gate::allows('update', $module);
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
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'duration' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
