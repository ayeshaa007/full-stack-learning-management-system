<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Category
 */
class AdminCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'icon' => $this->icon,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];

        if (array_key_exists('courses_count', $this->resource->getAttributes()) || $this->courses_count !== null) {
            $data['coursesCount'] = (int) ($this->courses_count ?? 0);
        }

        if (array_key_exists('published_courses_count', $this->resource->getAttributes()) || $this->published_courses_count !== null) {
            $data['publishedCoursesCount'] = (int) ($this->published_courses_count ?? 0);
        }

        return $data;
    }
}
