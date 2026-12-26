<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReviewService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $student, Course $course, array $data): CourseReview
    {
        return DB::transaction(function () use ($student, $course, $data): CourseReview {
            $lockedCourse = Course::query()->lockForUpdate()->findOrFail($course->id);

            if (! $lockedCourse->isPublished()) {
                abort(404);
            }

            $enrolled = Enrollment::query()
                ->where('user_id', $student->id)
                ->where('course_id', $lockedCourse->id)
                ->approved()
                ->exists();

            if (! $enrolled) {
                abort(403);
            }

            $duplicate = CourseReview::query()
                ->where('user_id', $student->id)
                ->where('course_id', $lockedCourse->id)
                ->exists();

            if ($duplicate) {
                abort(409, 'You have already reviewed this course.');
            }

            $review = new CourseReview();
            $review->course_id = $lockedCourse->id;
            $review->user_id = $student->id;
            $review->rating = (int) $data['rating'];
            $review->content = (string) $data['content'];
            $review->save();

            $this->recalculateCourseRating($lockedCourse);

            return $review->load(['course', 'user']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CourseReview $review, array $data): CourseReview
    {
        return DB::transaction(function () use ($review, $data): CourseReview {
            $locked = CourseReview::query()->lockForUpdate()->findOrFail($review->id);
            $course = Course::query()->lockForUpdate()->findOrFail($locked->course_id);

            if (array_key_exists('rating', $data)) {
                $locked->rating = (int) $data['rating'];
            }

            if (array_key_exists('content', $data)) {
                $locked->content = (string) $data['content'];
            }

            $locked->save();
            $this->recalculateCourseRating($course);

            return $locked->load(['course', 'user']);
        });
    }

    public function delete(CourseReview $review): void
    {
        DB::transaction(function () use ($review): void {
            $locked = CourseReview::query()->lockForUpdate()->find($review->id);

            if ($locked === null) {
                return;
            }

            $course = Course::query()->lockForUpdate()->find($locked->course_id);
            $locked->delete();

            if ($course !== null) {
                $this->recalculateCourseRating($course);
            }
        });
    }

    private function recalculateCourseRating(Course $course): void
    {
        $aggregates = CourseReview::query()
            ->where('course_id', $course->id)
            ->selectRaw('COUNT(*) as review_count, AVG(rating) as rating_avg')
            ->first();

        $count = (int) ($aggregates->review_count ?? 0);
        $average = $count > 0 ? round((float) $aggregates->rating_avg, 2) : 0.0;

        Course::query()->whereKey($course->id)->update([
            'rating_average' => $average,
            'reviews_count' => $count,
        ]);

        $course->rating_average = $average;
        $course->reviews_count = $count;
    }
}
