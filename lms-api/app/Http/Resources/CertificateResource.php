<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Certificate
 */
class CertificateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'certificateNumber' => $this->certificate_number,
            'verificationCode' => $this->verification_code,
            'studentName' => $this->student_name,
            'courseId' => $this->course?->public_id,
            'courseTitle' => $this->course_title,
            'instructorName' => $this->instructor_name,
            'completionDate' => $this->completed_at?->toDateString(),
            'completedAt' => $this->completed_at?->toISOString(),
            'issuedAt' => $this->issued_at?->toISOString(),
            'downloadUrl' => route('api.v1.student.certificates.download', [
                'certificate' => $this->public_id,
            ]),
            'verificationUrl' => route('api.v1.certificates.verify', [
                'verificationCode' => $this->verification_code,
            ]),
        ];
    }
}
