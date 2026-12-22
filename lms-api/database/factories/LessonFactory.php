<?php

namespace Database\Factories;

use App\Enums\LessonContentType;
use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lesson>
 */
class LessonFactory extends Factory
{
    protected $model = Lesson::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_module_id' => CourseModule::factory(),
            'title' => fake()->sentence(3),
            'description' => fake()->optional()->sentence(),
            'content_type' => LessonContentType::Video,
            'content_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'content_body' => null,
            'resource_url' => null,
            'duration' => fake()->randomElement(['5 min', '10 min', '20 min']),
            'position' => 0,
        ];
    }

    public function article(): static
    {
        return $this->state(fn (array $attributes) => [
            'content_type' => LessonContentType::Article,
            'content_url' => null,
            'content_body' => fake()->paragraph(),
        ]);
    }

    public function link(): static
    {
        return $this->state(fn (array $attributes) => [
            'content_type' => LessonContentType::Link,
            'content_url' => 'https://example.com/lesson-resource',
            'content_body' => null,
        ]);
    }
}
