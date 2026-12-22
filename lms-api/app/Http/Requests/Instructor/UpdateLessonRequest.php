<?php

namespace App\Http\Requests\Instructor;

use App\Enums\LessonContentType;
use App\Models\Lesson;
use App\Support\LessonContentValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateLessonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lesson = $this->route('lesson');

        return $lesson instanceof Lesson && Gate::allows('update', $lesson);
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
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'content_type' => ['sometimes', 'required', 'string', Rule::in(LessonContentType::values())],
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

            $lesson = $this->route('lesson');
            if (! $lesson instanceof Lesson) {
                return;
            }

            $contentType = $this->exists('content_type')
                ? $this->input('content_type')
                : $lesson->content_type?->value;

            $contentUrl = $this->exists('content_url')
                ? $this->input('content_url')
                : $lesson->content_url;

            $contentBody = $this->exists('content_body')
                ? $this->input('content_body')
                : $lesson->content_body;

            $violation = LessonContentValidator::violation(
                is_string($contentType) ? $contentType : null,
                is_string($contentUrl) ? $contentUrl : null,
                is_string($contentBody) ? $contentBody : null,
            );

            if ($violation !== null) {
                $field = str_contains($violation, 'content text') ? 'content_body' : 'content_url';
                $validator->errors()->add($field, $violation);
            }
        });
    }
}
