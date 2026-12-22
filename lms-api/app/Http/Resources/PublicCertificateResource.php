<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public verification payload: only certificate details intended for public
 * verification. Internal IDs, account info and enrollment data are excluded.
 *
 * @mixin \App\Models\Certificate
 */
class PublicCertificateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'verified' => true,
            'certificateNumber' => $this->certificate_number,
            'studentName' => $this->student_name,
            'courseTitle' => $this->course_title,
            'instructorName' => $this->instructor_name,
            'completionDate' => $this->completed_at?->toDateString(),
            'completedAt' => $this->completed_at?->toISOString(),
            'issuedAt' => $this->issued_at?->toISOString(),
        ];
    }
}
