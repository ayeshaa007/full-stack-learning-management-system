<?php

namespace App\Http\Resources;

use App\Enums\CourseStatus;
use App\Enums\LessonContentType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Lesson
 */
class LessonResource extends JsonResource
{
    /**
     * Lesson content fields are paid course material and must only be exposed
     * to authorized contexts (enrolled learning and instructor management).
     */
    public function __construct($resource, private readonly bool $includeContent = false)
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
            'contentType' => $this->content_type instanceof LessonContentType
                ? $this->content_type->value
                : (string) $this->content_type,
            'duration' => $this->duration,
            'position' => (int) $this->position,
        ];

        if ($this->includeContent) {
            $data['contentUrl'] = $this->content_url;
            $data['contentBody'] = $this->content_body;
            $data['resourceUrl'] = $this->resource_url;
        }

        return $data;
    }
}
