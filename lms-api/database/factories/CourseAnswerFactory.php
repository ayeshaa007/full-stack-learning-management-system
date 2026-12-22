<?php

namespace Database\Factories;

use App\Models\CourseAnswer;
use App\Models\CourseQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseAnswer>
 */
class CourseAnswerFactory extends Factory
{
    protected $model = CourseAnswer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'question_id' => CourseQuestion::factory(),
            'user_id' => User::factory()->instructor(),
            'content' => fake()->paragraph(),
        ];
    }
}
