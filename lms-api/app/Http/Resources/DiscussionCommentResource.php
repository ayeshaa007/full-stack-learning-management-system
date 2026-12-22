<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\DiscussionComment
 */
class DiscussionCommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $currentUser = $request->user();

        return [
            'id' => $this->public_id,
            'courseId' => $this->course?->public_id,
            'lessonId' => $this->lesson?->public_id,
            'content' => $this->content,
            'author' => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
            ],
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
            'canEdit' => $currentUser !== null && (int) $currentUser->id === (int) $this->user_id,
        ];
    }
}
