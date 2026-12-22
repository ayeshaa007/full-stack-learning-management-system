<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase4MigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_four_learning_tables_exist_with_expected_columns(): void
    {
        foreach ([
            'enrollments' => ['public_id', 'user_id', 'course_id', 'status', 'enrolled_at', 'completed_at', 'last_accessed_at'],
            'lesson_completions' => ['public_id', 'enrollment_id', 'lesson_id', 'completed_at'],
            'lesson_notes' => ['public_id', 'user_id', 'lesson_id', 'content'],
            'discussion_comments' => ['public_id', 'course_id', 'lesson_id', 'user_id', 'content'],
        ] as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");

            foreach ($columns as $column) {
                $this->assertTrue(
                    Schema::hasColumn($table, $column),
                    "Expected column [{$table}.{$column}] to exist."
                );
            }
        }

        // Existing Phase 1-3 tables remain intact.
        foreach (['users', 'categories', 'courses', 'course_modules', 'lessons'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected existing table [{$table}] to remain intact.");
        }
    }
}
