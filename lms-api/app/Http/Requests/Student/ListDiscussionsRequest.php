<?php

namespace App\Http\Requests\Student;

use App\Models\Course;
use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class ListDiscussionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        if (! $course instanceof Course) {
            return false;
        }

        if (! $course->isPublished()) {
            abort(404);
        }

        return Gate::allows('viewDiscussions', $course);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lesson' => ['sometimes', 'nullable', 'string', 'max:26'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $lessonId = $this->input('lesson');
            $course = $this->route('course');

            if (blank($lessonId) || ! $course instanceof Course) {
                return;
            }

            $belongs = Lesson::query()
                ->where('public_id', $lessonId)
                ->whereHas('module', fn ($query) => $query->where('course_id', $course->id))
                ->exists();

            if (! $belongs) {
                $validator->errors()->add('lesson', 'The selected lesson does not belong to this course.');
            }
        });
    }
}
