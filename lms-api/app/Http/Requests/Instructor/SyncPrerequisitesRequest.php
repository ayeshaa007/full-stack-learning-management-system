<?php

namespace App\Http\Requests\Instructor;

use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SyncPrerequisitesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lesson = $this->route('lesson');

        return $lesson instanceof Lesson && Gate::allows('update', $lesson);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prerequisite_ids' => ['present', 'array', 'max:20'],
            'prerequisite_ids.*' => ['string', 'distinct', 'max:64'],
        ];
    }
}
