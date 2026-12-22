<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\ListDiscussionsRequest;
use App\Http\Requests\Student\StoreDiscussionCommentRequest;
use App\Http\Requests\Student\UpdateDiscussionCommentRequest;
use App\Http\Resources\DiscussionCommentResource;
use App\Models\Course;
use App\Models\DiscussionComment;
use App\Models\Lesson;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DiscussionController extends Controller
{
    public function index(ListDiscussionsRequest $request, Course $course): JsonResponse
    {
        $filters = $request->validated();

        $query = DiscussionComment::query()
            ->where('course_id', $course->id)
            ->with(['course', 'lesson', 'user']);

        if (! empty($filters['lesson'])) {
            $lesson = $this->lessonInCourse((string) $filters['lesson'], $course, 'lesson');
            $query->where('lesson_id', $lesson->id);
        }

        $comments = $query
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(
            DiscussionCommentResource::collection($comments)->resolve($request),
            'Course discussions retrieved successfully.'
        );
    }

    public function store(StoreDiscussionCommentRequest $request, Course $course): JsonResponse
    {
        $data = $request->validated();
        $lessonId = null;

        if (! empty($data['lesson_id'])) {
            $lesson = $this->lessonInCourse((string) $data['lesson_id'], $course, 'lesson_id');
            $lessonId = $lesson->id;
        }

        $comment = new DiscussionComment();
        $comment->course_id = $course->id;
        $comment->lesson_id = $lessonId;
        $comment->user_id = $request->user()->id;
        $comment->content = (string) $data['content'];
        $comment->save();
        $comment->load(['course', 'lesson', 'user']);

        return ApiResponse::success(
            new DiscussionCommentResource($comment),
            'Comment posted successfully.',
            201
        );
    }

    public function update(UpdateDiscussionCommentRequest $request, DiscussionComment $discussion): JsonResponse
    {
        Gate::authorize('update', $discussion);

        $discussion->content = (string) $request->validated('content');
        $discussion->save();
        $discussion->load(['course', 'lesson', 'user']);

        return ApiResponse::success(
            new DiscussionCommentResource($discussion),
            'Comment updated successfully.'
        );
    }

    public function destroy(Request $request, DiscussionComment $discussion): JsonResponse
    {
        Gate::authorize('delete', $discussion);

        $discussion->delete();

        return ApiResponse::success(null, 'Comment deleted successfully.');
    }

    private function lessonInCourse(string $publicId, Course $course, string $field): Lesson
    {
        $lesson = Lesson::query()
            ->where('public_id', $publicId)
            ->whereHas('module', fn ($query) => $query->where('course_id', $course->id))
            ->first();

        if ($lesson === null) {
            throw ValidationException::withMessages([
                $field => 'The selected lesson does not belong to this course.',
            ]);
        }

        return $lesson;
    }
}
