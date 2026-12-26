<?php

namespace App\Http\Requests\Instructor;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MarkAttendanceRequest extends FormRequest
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
            'records' => ['required', 'array', 'min:1', 'max:500'],
            'records.*.enrollmentId' => ['required', 'string', 'max:64'],
            'records.*.status' => ['required', 'string', Rule::in(AttendanceRecord::STATUSES)],
            'records.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
