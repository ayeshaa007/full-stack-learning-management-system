<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Course
 */
class AdminCourseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = (new CourseResource($this->resource))->resolve($request);

        if ($this->enrollments_count !== null) {
            $data['enrollmentsCount'] = (int) $this->enrollments_count;
        }

        if ($this->orders_count !== null) {
            $data['ordersCount'] = (int) $this->orders_count;
        }

        return $data;
    }
}
