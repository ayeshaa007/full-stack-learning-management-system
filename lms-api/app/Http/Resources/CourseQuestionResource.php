<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

/**
 * @mixin \App\Models\CourseQuestion
 */
class CourseQuestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $currentUser = $request->user() ?? Auth::guard('sanctum')->user();
        $canEdit = $currentUser !== null
            && $currentUser->isStudent()
            && (int) $currentUser->id === (int) $this->user_id;

        $data = [
            'id' => $this->public_id,
            'courseId' => $this->course?->public_id,
            'title' => $this->title,
            'content' => $this->content,
            'author' => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
            ],
            'answersCount' => $this->relationLoaded('answers')
                ? $this->answers->count()
                : (int) ($this->answers_count ?? 0),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
            'canEdit' => $canEdit,
            'canDelete' => $canEdit,
        ];

        if ($this->relationLoaded('answers')) {
            $this->answers->each->setRelation('question', $this->resource);
            $data['answers'] = CourseAnswerResource::collection($this->answers)->resolve($request);
        }

        return $data;
    }
}
