<?php

namespace App\Http\Requests\Instructor;

use App\Models\AttendanceSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateAttendanceSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $session = $this->route('session');

        return $session instanceof AttendanceSession && Gate::allows('manage', $session);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'topic' => ['sometimes', 'nullable', 'string', 'max:255'],
            'session_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'starts_at' => ['sometimes', 'nullable', 'date_format:H:i'],
            'ends_at' => ['sometimes', 'nullable', 'date_format:H:i'],
            'status' => ['sometimes', 'required', 'string', 'in:open,completed'],
        ];
    }
}
