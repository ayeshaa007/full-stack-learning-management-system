<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Instructor\StoreAnnouncementRequest;
use App\Http\Requests\Instructor\UpdateAnnouncementRequest;
use App\Models\Announcement;
use App\Models\Course;
use App\Services\CourseContentService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InstructorAnnouncementController extends Controller
{
    public function index(Request $request, CourseContentService $content): JsonResponse
    {
        $filters = $request->validate([
            'course' => ['nullable', 'string', 'max:64'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $userId = $request->user()->id;
        $courseIds = Course::query()->where('instructor_id', $userId)->pluck('id')->all();

        $query = Announcement::query()
            ->where(function ($scope) use ($userId, $courseIds): void {
                $scope->where('author_id', $userId)->orWhereIn('course_id', $courseIds);
            })
            ->with(['course:id,public_id,title', 'author:id,name']);

        if (isset($filters['course']) && $filters['course'] !== null) {
            $query->whereHas('course', fn ($courseQuery) => $courseQuery->where('public_id', $filters['course']));
        }

        $paginator = $query
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(fn (Announcement $announcement): array => $content->serializeAnnouncement($announcement))
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'pagination' => Pagination::meta($paginator),
        ], 'Announcements retrieved successfully.');
    }

    public function store(
        StoreAnnouncementRequest $request,
        Course $course,
        CourseContentService $content,
    ): JsonResponse {
        Gate::authorize('update', $course);

        $announcement = $content->createAnnouncement($course, $request->user(), $request->validated());

        return ApiResponse::success(
            $content->serializeAnnouncement($announcement),
            'Announcement created successfully.',
            201
        );
    }

    public function update(
        UpdateAnnouncementRequest $request,
        Announcement $announcement,
        CourseContentService $content,
    ): JsonResponse {
        $announcement = $content->updateAnnouncement($announcement, $request->validated());

        return ApiResponse::success(
            $content->serializeAnnouncement($announcement),
            'Announcement updated successfully.'
        );
    }

    public function destroy(Announcement $announcement, CourseContentService $content): JsonResponse
    {
        Gate::authorize('manage', $announcement);

        $content->deleteAnnouncement($announcement);

        return ApiResponse::success(null, 'Announcement deleted successfully.');
    }
}
