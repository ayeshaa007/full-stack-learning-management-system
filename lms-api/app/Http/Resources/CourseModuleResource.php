<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\CourseModule
 */
class CourseModuleResource extends JsonResource
{
    public function __construct($resource, private readonly bool $includeLessonContent = false)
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
            'title' => $this->title,
            'description' => $this->description,
            'duration' => $this->duration,
            'position' => (int) $this->position,
        ];

        if ($this->relationLoaded('lessons')) {
            $data['lessonsCount'] = $this->lessons->count();
            $data['lessons'] = $this->lessons
                ->map(fn ($lesson): array => (new LessonResource($lesson, $this->includeLessonContent))->resolve($request))
                ->all();
        } elseif ($this->lessons_count !== null) {
            $data['lessonsCount'] = (int) $this->lessons_count;
        }

        return $data;
    }
}
