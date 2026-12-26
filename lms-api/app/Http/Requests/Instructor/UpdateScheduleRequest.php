<?php

namespace App\Http\Requests\Instructor;

use App\Models\ClassSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $schedule = $this->route('schedule');

        if (! $schedule instanceof ClassSchedule) {
            return false;
        }
        $schedule->loadMissing('course');

        return $schedule->course !== null && Gate::allows('update', $schedule->course);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'day_of_week' => ['sometimes', 'required', 'integer', 'min:1', 'max:7'],
            'starts_at' => ['sometimes', 'required', 'date_format:H:i'],
            'ends_at' => ['sometimes', 'required', 'date_format:H:i'],
            'room' => ['sometimes', 'nullable', 'string', 'max:80'],
            'building' => ['sometimes', 'nullable', 'string', 'max:80'],
            'mode' => ['sometimes', 'required', 'string', 'in:on_campus,online,hybrid'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
            'semester_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
