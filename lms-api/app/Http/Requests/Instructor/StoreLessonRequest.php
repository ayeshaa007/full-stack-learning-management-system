<?php

namespace App\Http\Requests\Instructor;

use App\Enums\LessonContentType;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Support\LessonContentValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLessonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $module = $this->route('module');

        return $module instanceof CourseModule && Gate::allows('create', [Lesson::class, $module]);
    }

    protected function prepareForValidation(): void
    {
        $input = [];
        foreach (['title', 'description', 'content_url', 'content_body', 'resource_url', 'duration'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $input[$field] = trim($this->input($field));
            }
        }
        if ($this->has('content_type') && is_string($this->input('content_type'))) {
            $input['content_type'] = strtolower(trim($this->input('content_type')));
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
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'content_type' => ['required', 'string', Rule::in(LessonContentType::values())],
            'content_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'content_body' => ['sometimes', 'nullable', 'string', 'max:200000'],
            'resource_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'duration' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $violation = LessonContentValidator::violation(
                is_string($this->input('content_type')) ? $this->input('content_type') : null,
                is_string($this->input('content_url')) ? $this->input('content_url') : null,
                is_string($this->input('content_body')) ? $this->input('content_body') : null,
            );

            if ($violation !== null) {
                $field = str_contains($violation, 'content text') ? 'content_body' : 'content_url';
                $validator->errors()->add($field, $violation);
            }
        });
    }
}
