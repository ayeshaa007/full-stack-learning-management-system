<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Course
 */
class MatchedCourseResource extends JsonResource
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(mixed $resource, private readonly array $reasons = [], private readonly string $reasonKey = 'matchReasons')
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = (new CourseResource($this->resource))->toArray($request);

        if ($this->reasons !== []) {
            $data[$this->reasonKey] = array_values($this->reasons);
        }

        return $data;
    }
}
