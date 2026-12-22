<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\DiscussionComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiscussionComment>
 */
class DiscussionCommentFactory extends Factory
{
    protected $model = DiscussionComment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->published()->free(),
            'lesson_id' => null,
            'user_id' => User::factory()->student(),
            'content' => fake()->sentence(),
        ];
    }
}
