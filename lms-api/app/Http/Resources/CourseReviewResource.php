<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

/**
 * @mixin \App\Models\CourseReview
 */
class CourseReviewResource extends JsonResource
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

        return [
            'id' => $this->public_id,
            'courseId' => $this->course?->public_id,
            'rating' => (int) $this->rating,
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
