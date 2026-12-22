<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\StoreLessonNoteRequest;
use App\Http\Requests\Student\UpdateLessonNoteRequest;
use App\Http\Resources\LessonNoteResource;
use App\Models\Lesson;
use App\Models\LessonNote;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LessonNoteController extends Controller
{
    public function index(Request $request, Lesson $lesson): JsonResponse
    {
        $lesson->loadMissing('module.course');
        $course = $lesson->module?->course;

        if ($course === null || ! $course->isPublished()) {
            abort(404);
        }

        Gate::authorize('learn', $course);

        $notes = LessonNote::query()
            ->where('user_id', $request->user()->id)
            ->where('lesson_id', $lesson->id)
            ->with('lesson')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(
            LessonNoteResource::collection($notes)->resolve($request),
            'Lesson notes retrieved successfully.'
        );
    }

    public function store(StoreLessonNoteRequest $request, Lesson $lesson): JsonResponse
    {
        $note = new LessonNote();
        $note->user_id = $request->user()->id;
        $note->lesson_id = $lesson->id;
        $note->content = (string) $request->validated('content');
        $note->save();
        $note->load('lesson');

        return ApiResponse::success(
            new LessonNoteResource($note),
            'Note created successfully.',
            201
        );
    }

    public function update(UpdateLessonNoteRequest $request, LessonNote $note): JsonResponse
    {
        Gate::authorize('update', $note);

        $note->content = (string) $request->validated('content');
        $note->save();
        $note->load('lesson');

        return ApiResponse::success(
            new LessonNoteResource($note),
            'Note updated successfully.'
        );
    }

    public function destroy(Request $request, LessonNote $note): JsonResponse
    {
        Gate::authorize('delete', $note);

        $note->delete();

        return ApiResponse::success(null, 'Note deleted successfully.');
    }
}
