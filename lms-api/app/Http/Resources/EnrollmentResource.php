<?php

namespace App\Http\Resources;

use App\Enums\EnrollmentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Enrollment
 */
class EnrollmentResource extends JsonResource
{
    /**
     * @param  array<string, mixed>|null  $progress
     */
    public function __construct($resource, private ?array $progress = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->public_id,
            'status' => $this->status instanceof EnrollmentStatus
                ? $this->status->value
                : (string) $this->status,
            'enrolledAt' => $this->enrolled_at?->toISOString(),
            'completedAt' => $this->completed_at?->toISOString(),
            'lastAccessedAt' => $this->last_accessed_at?->toISOString(),
            'approvalStatus' => $this->approval_status ?? 'approved',
            'approvedAt' => $this->approved_at?->toISOString(),
            'decisionNote' => $this->decision_note,
        ];

        if ($this->progress !== null) {
            $data['progress'] = $this->progress;
        }

        if ($this->relationLoaded('course') && $this->course !== null) {
            $data['course'] = new CourseResource($this->course);
        }

        return $data;
    }
}
