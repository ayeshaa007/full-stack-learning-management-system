<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\StoreCourseResourceRequest;
use App\Models\Course;
use App\Models\CourseResource;
use App\Services\CourseContentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstructorResourceController extends Controller
{
    public function index(Course $course, CourseContentService $content): JsonResponse
    {
        Gate::authorize('update', $course);

        $resources = $course->resources()
            ->with('course:id,public_id,title')
            ->get()
            ->map(fn (CourseResource $resource): array => $content->serializeResource($resource, 'instructor'))
            ->values()
            ->all();

        return ApiResponse::success(['items' => $resources], 'Course resources retrieved successfully.');
    }

    public function store(
        StoreCourseResourceRequest $request,
        Course $course,
        CourseContentService $content,
    ): JsonResponse {
        Gate::authorize('update', $course);

        $data = $request->validated();
        $file = $request->file('file');
        unset($data['file']);

        $resource = $content->createResource($course, $request->user(), $data, $file);
        $resource->load('course:id,public_id,title');

        return ApiResponse::success(
            $content->serializeResource($resource, 'instructor'),
            'Course resource uploaded successfully.',
            201
        );
    }

    public function destroy(CourseResource $resource, CourseContentService $content, Request $request): JsonResponse
    {
        $resource->loadMissing('course');
        if ($resource->course === null) {
            abort(404);
        }
        Gate::authorize('update', $resource->course);

        $content->deleteResource($resource, $request->user());

        return ApiResponse::success(null, 'Course resource deleted successfully.');
    }

    public function download(CourseResource $resource): StreamedResponse
    {
        Gate::authorize('manage', $resource);

        if ($resource->file_path === null || ! Storage::disk('local')->exists($resource->file_path)) {
            abort(404, 'Resource file not found.');
        }

        return Storage::disk('local')->download(
            $resource->file_path,
            $resource->file_name ?? 'course-resource',
        );
    }
}
