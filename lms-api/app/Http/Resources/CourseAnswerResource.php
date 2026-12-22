<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

/**
 * @mixin \App\Models\CourseAnswer
 */
class CourseAnswerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $currentUser = $request->user() ?? Auth::guard('sanctum')->user();
        $canEdit = $currentUser !== null
            && $currentUser->isInstructor()
            && (int) $currentUser->id === (int) $this->user_id;

        return [
            'id' => $this->public_id,
            'questionId' => $this->question?->public_id,
            'content' => $this->content,
            'author' => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
            ],
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
            'canEdit' => $canEdit,
            'canDelete' => $canEdit,
        ];
    }
}
