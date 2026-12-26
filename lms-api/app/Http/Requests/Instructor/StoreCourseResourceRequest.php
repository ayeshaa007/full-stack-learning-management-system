<?php

namespace App\Http\Requests\Instructor;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class StoreCourseResourceRequest extends FormRequest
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
            'description' => ['nullable', 'string', 'max:5000'],
            'type' => ['sometimes', 'string', 'in:document,link,video,slides,other'],
            'external_url' => ['nullable', 'url', 'max:2048'],
            'is_downloadable' => ['sometimes', 'boolean'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'file' => ['nullable', 'file', 'max:'.(int) config('academics.uploads.max_kb', 10240), 'mimes:'.$mimes],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasFile('file') && blank($this->input('external_url'))) {
                    $validator->errors()->add('file', 'Upload a file or provide an external URL.');
                }
                if ($this->hasFile('file') && filled($this->input('external_url'))) {
                    $validator->errors()->add('external_url', 'Provide either an uploaded file or an external URL, not both.');
                }
            },
        ];
    }
}
