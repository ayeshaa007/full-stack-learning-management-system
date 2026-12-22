<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\OrderItem
 */
class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'courseId' => $this->course_public_id,
            'courseTitle' => $this->course_title,
            'instructorName' => $this->instructor_name,
            'courseLevel' => $this->course_level,
            'courseStartDate' => $this->course_start_date?->format('Y-m-d'),
            'unitPriceCents' => (int) $this->unit_price_cents,
            'quantity' => (int) $this->quantity,
            'lineTotalCents' => (int) $this->line_total_cents,
            'currency' => $this->currency,
        ];
    }
}
