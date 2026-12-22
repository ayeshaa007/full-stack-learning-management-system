<?php

namespace App\Http\Requests\Student;

use App\Models\DiscussionComment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateDiscussionCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $discussion = $this->route('discussion');

        return $discussion instanceof DiscussionComment && Gate::allows('update', $discussion);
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
        return [
            'content' => ['required', 'string', 'max:5000'],
        ];
    }
}
