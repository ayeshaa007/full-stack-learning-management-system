<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class ActivityLogService
{
    /**
     * Persist an administrative or academic activity record. Logging must
     * never prevent the underlying business operation from succeeding.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        ?User $actor,
        string $action,
        ?Model $subject = null,
        ?string $description = null,
        array $metadata = [],
    ): ?ActivityLog {
        try {
            $log = new ActivityLog();
            $log->user_id = $actor?->id;
            $log->action = $action;
            $log->subject_type = $subject !== null ? class_basename($subject) : null;
            $log->subject_public_id = $subject !== null && isset($subject->public_id)
                ? (string) $subject->public_id
                : ($subject !== null && isset($subject->id) ? (string) $subject->id : null);
            $log->description = $description;
            $log->metadata = $metadata !== [] ? $metadata : null;
            $log->ip_address = app()->runningInConsole() ? null : request()->ip();
            $log->save();

            return $log;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
