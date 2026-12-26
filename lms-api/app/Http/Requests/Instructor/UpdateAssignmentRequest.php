<?php

namespace App\Http\Requests\Instructor;

use App\Models\Assignment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof Assignment && Gate::allows('manage', $assignment);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $mimes = implode(',', config('academics.uploads.mimes', ['pdf', 'doc', 'docx']));

        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'due_at' => ['sometimes', 'required', 'date'],
            'max_score' => ['sometimes', 'numeric', 'min:0.1', 'max:1000'],
            'allow_late' => ['sometimes', 'boolean'],
            'late_penalty_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'is_published' => ['sometimes', 'boolean'],
            'remove_attachment' => ['sometimes', 'boolean'],
            'attachment' => ['nullable', 'file', 'max:'.(int) config('academics.uploads.max_kb', 10240), 'mimes:'.$mimes],
        ];
    }
}
