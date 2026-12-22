<?php

namespace Database\Factories;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Certificate>
 */
class CertificateFactory extends Factory
{
    protected $model = Certificate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $student = User::factory()->student();
        $course = Course::factory()->published()->free();

        return [
            'certificate_number' => 'CERT-'.Str::ulid(),
            'verification_code' => bin2hex(random_bytes(24)),
            'enrollment_id' => Enrollment::factory()->completed(),
            'user_id' => $student,
            'course_id' => $course,
            'student_name' => fake()->name(),
            'course_title' => fake()->sentence(4),
            'instructor_name' => fake()->name(),
            'completed_at' => now()->subDay(),
            'issued_at' => now(),
        ];
    }
}
