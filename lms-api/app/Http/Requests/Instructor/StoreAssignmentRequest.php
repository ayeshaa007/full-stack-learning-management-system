<?php

namespace App\Http\Requests\Instructor;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && Gate::allows('update', $course);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $mimes = implode(',', config('academics.uploads.mimes', ['pdf', 'doc', 'docx']));

        return [
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:20000'],
            'due_at' => ['required', 'date'],
            'max_score' => ['sometimes', 'numeric', 'min:0.1', 'max:1000'],
            'allow_late' => ['sometimes', 'boolean'],
            'late_penalty_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'is_published' => ['sometimes', 'boolean'],
            'attachment' => ['nullable', 'file', 'max:'.(int) config('academics.uploads.max_kb', 10240), 'mimes:'.$mimes],
        ];
    }
}
