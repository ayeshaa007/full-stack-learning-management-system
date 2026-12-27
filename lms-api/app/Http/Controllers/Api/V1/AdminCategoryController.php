<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminCategoriesRequest;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Http\Resources\AdminCategoryResource;
use App\Models\Category;
use App\Models\User;
use App\Services\CategoryService;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminCategoryController extends Controller
{
    public function index(ListAdminCategoriesRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);

        $filters = $request->validated();
        $query = Category::query()
            ->withCount($this->scopedCountDefinitions($request->user()));

        if (isset($filters['search']) && is_string($filters['search']) && $filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', $search)
                    ->orWhere('slug', 'like', $search);
            });
        }

        $paginator = $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        return ApiResponse::success([
            'items' => AdminCategoryResource::collection($paginator->items())->resolve($request),
            'pagination' => Pagination::meta($paginator),
        ], 'Categories retrieved successfully.');
    }

    public function store(StoreCategoryRequest $request, CategoryService $categoryService): JsonResponse
    {
        Gate::authorize('create', Category::class);

        $category = $categoryService->create($request->validated());
        $category->loadCount(['courses', 'publishedCourses as published_courses_count']);

        return ApiResponse::success(
            new AdminCategoryResource($category),
            'Category created successfully.',
            201
        );
    }

    public function show(Request $request, Category $category): JsonResponse
    {
        Gate::authorize('view', $category);

        $category->loadCount($this->scopedCountDefinitions($request->user()));

        return ApiResponse::success(
            new AdminCategoryResource($category),
            'Category retrieved successfully.'
        );
    }

    /**
     * Demo administrators only see counts for shared demonstration courses.
     *
     * @return array<string, \Closure>
     */
    private function scopedCountDefinitions(User $actor): array
    {
        $scope = function ($builder) use ($actor): void {
            if ($actor->isDemoAdmin()) {
                $builder->whereIn('instructor_id', User::demoAccountIds());
            }
        };

        return [
            'courses' => $scope,
            'publishedCourses as published_courses_count' => $scope,
        ];
    }

    public function update(
        UpdateCategoryRequest $request,
        Category $category,
        CategoryService $categoryService
    ): JsonResponse {
        Gate::authorize('update', $category);

        $category = $categoryService->update($category, $request->validated());
        $category->loadCount(['courses', 'publishedCourses as published_courses_count']);

        return ApiResponse::success(
            new AdminCategoryResource($category),
            'Category updated successfully.'
        );
    }

    public function destroy(Category $category, CategoryService $categoryService): JsonResponse
    {
        Gate::authorize('delete', $category);

        $categoryService->delete($category);

        return ApiResponse::success(null, 'Category deleted successfully.');
    }
}
