<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase6MigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_six_reviews_qa_and_certificate_tables_exist_with_expected_columns(): void
    {
        foreach ([
            'course_reviews' => [
                'id', 'public_id', 'course_id', 'user_id', 'rating', 'content', 'created_at', 'updated_at',
            ],
            'course_questions' => [
                'id', 'public_id', 'course_id', 'user_id', 'title', 'content', 'created_at', 'updated_at',
            ],
            'course_answers' => [
                'id', 'public_id', 'question_id', 'user_id', 'content', 'created_at', 'updated_at',
            ],
            'certificates' => [
                'id', 'public_id', 'certificate_number', 'verification_code', 'enrollment_id', 'user_id',
                'course_id', 'student_name', 'course_title', 'instructor_name', 'completed_at', 'issued_at',
                'created_at', 'updated_at',
            ],
        ] as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");

            foreach ($columns as $column) {
                $this->assertTrue(
                    Schema::hasColumn($table, $column),
                    "Expected column [{$table}.{$column}] to exist."
                );
            }
        }

        $this->assertTrue(Schema::hasColumn('courses', 'rating_average'));
        $this->assertTrue(Schema::hasColumn('courses', 'reviews_count'));
    }

    public function test_phase_six_unique_constraints_and_indexes_exist(): void
    {
        $this->assertTrue($this->hasUniqueIndex('course_reviews', ['user_id', 'course_id']));
        $this->assertTrue($this->hasUniqueIndex('certificates', ['enrollment_id']));
        $this->assertTrue($this->hasUniqueIndex('certificates', ['certificate_number']));
        $this->assertTrue($this->hasUniqueIndex('certificates', ['verification_code']));

        $this->assertTrue($this->hasIndex('course_reviews', ['course_id', 'created_at']));
        $this->assertTrue($this->hasIndex('course_questions', ['course_id', 'created_at']));
        $this->assertTrue($this->hasIndex('course_answers', ['question_id', 'created_at']));
        $this->assertTrue($this->hasIndex('certificates', ['user_id', 'issued_at']));
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasUniqueIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['unique'] ?? false) && $index['columns'] === $columns) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['columns'] === $columns) {
                return true;
            }
        }

        return false;
    }
}
