<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CourseResource;
use App\Models\Enrollment;
use App\Services\CourseContentService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentResourceController extends Controller
{
    public function index(Request $request, CourseContentService $content): JsonResponse
    {
        $filters = $request->validate([
            'course' => ['nullable', 'string', 'max:64'],
            'type' => ['nullable', 'string', 'max:24'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $courseIds = Enrollment::query()
            ->where('user_id', $request->user()->id)
            ->approved()
            ->pluck('course_id')
            ->all();

        $query = CourseResource::query()
            ->whereIn('course_id', $courseIds)
            ->whereHas('course', fn ($courseQuery) => $courseQuery->where('status', 'published'))
            ->with('course:id,public_id,title,course_code');

        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }
        if (isset($filters['type']) && $filters['type'] !== null) {
            $query->where('type', $filters['type']);
        }

        $paginator = $query
            ->orderBy('course_id')
            ->orderBy('position')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 30))
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (CourseResource $resource): array => $content->serializeResource($resource, 'student'))
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Course resources retrieved successfully.');
    }

    public function download(CourseResource $resource): StreamedResponse
    {
        Gate::authorize('view', $resource);

        if (! $resource->is_downloadable) {
            abort(403, 'This resource is not downloadable.');
        }
        if ($resource->file_path === null || ! Storage::disk('local')->exists($resource->file_path)) {
            abort(404, 'Resource file not found.');
        }

        return Storage::disk('local')->download(
            $resource->file_path,
            $resource->file_name ?? 'course-resource',
        );
    }
}
