<?php

namespace App\Http\Requests\Instructor;

use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class ReorderLessonsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $module = $this->route('module');

        return $module instanceof CourseModule && Gate::allows('reorder', [Lesson::class, $module]);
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
            $module = $this->route('module');
            if (! $module instanceof CourseModule || $validator->errors()->isNotEmpty()) {
                return;
            }

            $existing = $module->lessons()->pluck('public_id')->sort()->values()->all();
            $provided = collect($this->input('ids', []))->sort()->values()->all();

            if ($existing !== $provided) {
                $validator->errors()->add('ids', 'The lesson order must include every lesson of this module exactly once.');
            }
        });
    }
}
