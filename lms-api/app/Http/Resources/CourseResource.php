<?php

namespace App\Http\Resources;

use App\Enums\CourseStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Course
 */
class CourseResource extends JsonResource
{
    public function __construct($resource, private readonly bool $includeLessonContent = false)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->public_id,
            'title' => $this->title,
            'description' => $this->description,
            'thumbnail' => $this->resolvedThumbnail(),
            'level' => $this->level,
            'startDate' => $this->start_date?->format('Y-m-d'),
            'priceCents' => (int) $this->price_cents,
            'currency' => strtoupper((string) config('commerce.currency', 'USD')),
            'ratingAverage' => round((float) ($this->rating_average ?? 0), 2),
            'reviewsCount' => (int) ($this->reviews_count ?? 0),
            'status' => $this->status instanceof CourseStatus
                ? $this->status->value
                : (string) $this->status,
            'publishedAt' => $this->published_at?->toISOString(),
        ];

        if ($this->relationLoaded('category')) {
            $data['category'] = new CategoryResource($this->category);
        }

        if ($this->relationLoaded('instructor')) {
            $data['instructor'] = [
                'id' => $this->instructor->id,
                'name' => $this->instructor->name,
            ];
        }

        if ($this->relationLoaded('faculty') && $this->faculty !== null) {
            $data['faculty'] = [
                'id' => $this->faculty->public_id,
                'name' => $this->faculty->name,
                'code' => $this->faculty->code,
            ];
        }

        if ($this->relationLoaded('department') && $this->department !== null) {
            $data['department'] = [
                'id' => $this->department->public_id,
                'name' => $this->department->name,
                'code' => $this->department->code,
            ];
        }

        if ($this->relationLoaded('program') && $this->program !== null) {
            $data['program'] = [
                'id' => $this->program->public_id,
                'name' => $this->program->name,
                'code' => $this->program->code,
                'degreeType' => $this->program->degree_type,
            ];
        }

        if ($this->relationLoaded('semester') && $this->semester !== null) {
            $data['semester'] = [
                'id' => $this->semester->public_id,
                'name' => $this->semester->name,
                'sequence' => (int) $this->semester->sequence,
                'session' => $this->semester->relationLoaded('academicSession') && $this->semester->academicSession !== null
                    ? [
                        'id' => $this->semester->academicSession->public_id,
                        'name' => $this->semester->academicSession->name,
                    ]
                    : null,
            ];
        }

        if ($this->course_code !== null) {
            $data['courseCode'] = $this->course_code;
        }

        if ($this->credit_units !== null) {
            $data['creditUnits'] = (int) $this->credit_units;
        }

        $data['requiresEnrollmentApproval'] = (bool) ($this->requires_enrollment_approval ?? false);

        if ($this->modules_count !== null) {
            $data['modulesCount'] = (int) $this->modules_count;
        }

        if ($this->lessons_count !== null) {
            $data['lessonsCount'] = (int) $this->lessons_count;
        }

        if ($this->relationLoaded('modules')) {
            $data['modulesCount'] = $this->modules->count();
            $data['lessonsCount'] = $this->modules->sum(
                fn ($module) => $module->relationLoaded('lessons')
                    ? $module->lessons->count()
                    : (int) ($module->lessons_count ?? 0)
            );
            $data['modules'] = $this->modules
                ->map(fn ($module): array => (new CourseModuleResource($module, $this->includeLessonContent))->resolve($request))
                ->all();
        }

        return $data;
    }

    /**
     * Locally stored course photography uses a root-relative public path so it
     * resolves against the API host regardless of where the frontend is served.
     */
    private function resolvedThumbnail(): ?string
    {
        $thumbnail = $this->thumbnail;

        if (is_string($thumbnail) && str_starts_with($thumbnail, '/images/')) {
            return url($thumbnail);
        }

        return $thumbnail;
    }
}
