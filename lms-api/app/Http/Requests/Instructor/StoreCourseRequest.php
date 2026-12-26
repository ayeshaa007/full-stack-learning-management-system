<?php

namespace App\Http\Requests\Instructor;

use App\Enums\CourseStatus;
use App\Enums\LessonContentType;
use App\Models\Course;
use App\Rules\SafeThumbnail;
use App\Support\CourseLevel;
use App\Support\LessonContentValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Course::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge($this->normalizedCourseInput());

        $modules = $this->input('modules');
        if (is_array($modules)) {
            $this->merge([
                'modules' => array_map(function (mixed $module): mixed {
                    if (! is_array($module)) {
                        return $module;
                    }

                    if (isset($module['title']) && is_string($module['title'])) {
                        $module['title'] = trim($module['title']);
                    }
                    if (array_key_exists('description', $module) && is_string($module['description'])) {
                        $module['description'] = trim($module['description']);
                    }
                    if (isset($module['duration']) && is_string($module['duration'])) {
                        $module['duration'] = trim($module['duration']);
                    }
                    if (isset($module['lessons']) && is_array($module['lessons'])) {
                        $module['lessons'] = array_map(function (mixed $lesson): mixed {
                            if (! is_array($lesson)) {
                                return $lesson;
                            }

                            foreach (['title', 'description', 'content_url', 'content_body', 'resource_url', 'duration'] as $field) {
                                if (array_key_exists($field, $lesson) && is_string($lesson[$field])) {
                                    $lesson[$field] = trim($lesson[$field]);
                                }
                            }

                            return $lesson;
                        }, $module['lessons']);
                    }

                    return $module;
                }, $modules),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'thumbnail' => ['sometimes', 'nullable', 'string', 'max:2500000', new SafeThumbnail()],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'level' => ['sometimes', 'nullable', 'string', Rule::in(CourseLevel::values())],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'price_cents' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'status' => ['sometimes', 'required', 'string', Rule::in(CourseStatus::values())],
            'program_id' => ['sometimes', 'nullable', 'integer', Rule::exists('programs', 'id')],
            'semester_id' => ['sometimes', 'nullable', 'integer', Rule::exists('semesters', 'id')],
            'course_code' => ['sometimes', 'nullable', 'string', 'max:32'],
            'credit_units' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:60'],
            'modules' => ['sometimes', 'array', 'max:100'],
            'modules.*.title' => ['required', 'string', 'max:255'],
            'modules.*.description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'modules.*.duration' => ['sometimes', 'nullable', 'string', 'max:100'],
            'modules.*.lessons' => ['sometimes', 'array', 'max:200'],
            'modules.*.lessons.*.title' => ['required', 'string', 'max:255'],
            'modules.*.lessons.*.description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'modules.*.lessons.*.content_type' => ['required', 'string', Rule::in(LessonContentType::values())],
            'modules.*.lessons.*.content_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'modules.*.lessons.*.content_body' => ['sometimes', 'nullable', 'string', 'max:200000'],
            'modules.*.lessons.*.resource_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'modules.*.lessons.*.duration' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $modules = $this->input('modules');
            if (! is_array($modules)) {
                return;
            }

            foreach ($modules as $mi => $module) {
                $lessons = is_array($module) ? ($module['lessons'] ?? []) : [];
                if (! is_array($lessons)) {
                    continue;
                }

                foreach ($lessons as $li => $lesson) {
                    if (! is_array($lesson)) {
                        continue;
                    }

                    $violation = LessonContentValidator::violation(
                        isset($lesson['content_type']) && is_string($lesson['content_type']) ? $lesson['content_type'] : null,
                        isset($lesson['content_url']) && is_string($lesson['content_url']) ? $lesson['content_url'] : null,
                        isset($lesson['content_body']) && is_string($lesson['content_body']) ? $lesson['content_body'] : null,
                    );

                    if ($violation !== null) {
                        $field = str_contains($violation, 'content text') ? 'content_body' : 'content_url';
                        $validator->errors()->add("modules.{$mi}.lessons.{$li}.{$field}", $violation);
                    }
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizedCourseInput(): array
    {
        $input = [];

        foreach (['title', 'description', 'level', 'start_date'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $input[$field] = trim($this->input($field));
            }
        }

        if ($this->has('status') && is_string($this->input('status'))) {
            $input['status'] = strtolower(trim($this->input('status')));
        }

        if ($this->has('thumbnail') && is_string($this->input('thumbnail'))) {
            $input['thumbnail'] = trim($this->input('thumbnail'));
        }

        if ($this->has('category_id') && is_numeric($this->input('category_id'))) {
            $input['category_id'] = (int) $this->input('category_id');
        }

        if ($this->has('price_cents') && is_numeric($this->input('price_cents'))) {
            $input['price_cents'] = (int) $this->input('price_cents');
        }

        return $input;
    }
}
