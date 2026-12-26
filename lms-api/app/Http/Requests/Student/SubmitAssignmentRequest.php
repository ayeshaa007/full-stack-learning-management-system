<?php

namespace App\Http\Requests\Student;

use App\Models\Assignment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SubmitAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof Assignment && Gate::allows('submit', $assignment);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('content') && is_string($this->input('content'))) {
            $this->merge(['content' => trim($this->input('content'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $mimes = implode(',', config('academics.uploads.mimes', ['pdf', 'doc', 'docx']));

        return [
            'content' => ['nullable', 'string', 'max:50000', 'required_without:file'],
            'file' => ['nullable', 'file', 'max:'.(int) config('academics.uploads.max_kb', 10240), 'mimes:'.$mimes],
        ];
    }
}
