<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\CourseReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseReview>
 */
class CourseReviewFactory extends Factory
{
    protected $model = CourseReview::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->published()->for(User::factory()->instructor(), 'instructor'),
            'user_id' => User::factory()->student(),
            'rating' => fake()->numberBetween(1, 5),
            'content' => fake()->paragraph(),
        ];
    }
}
