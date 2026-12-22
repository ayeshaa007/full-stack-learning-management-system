<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\CourseQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseQuestion>
 */
class CourseQuestionFactory extends Factory
{
    protected $model = CourseQuestion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->published()->for(User::factory()->instructor(), 'instructor'),
            'user_id' => User::factory()->student(),
            'title' => fake()->sentence(5),
            'content' => fake()->paragraph(),
        ];
    }
}
