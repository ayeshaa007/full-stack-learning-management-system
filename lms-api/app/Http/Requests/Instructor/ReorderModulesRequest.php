<?php

namespace App\Http\Requests\Instructor;

use App\Models\Course;
use App\Models\CourseModule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class ReorderModulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && Gate::allows('reorder', [CourseModule::class, $course]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string', 'distinct'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $course = $this->route('course');
            if (! $course instanceof Course || $validator->errors()->isNotEmpty()) {
                return;
            }

            $existing = $course->modules()->pluck('public_id')->sort()->values()->all();
            $provided = collect($this->input('ids', []))->sort()->values()->all();

            if ($existing !== $provided) {
                $validator->errors()->add('ids', 'The module order must include every module of this course exactly once.');
            }
        });
    }
}
