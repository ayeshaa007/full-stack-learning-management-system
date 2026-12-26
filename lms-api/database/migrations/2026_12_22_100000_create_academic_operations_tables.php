<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive academic operations: calendar events, class timetable,
     * downloadable course resources, announcements and lesson prerequisites.
     * Existing records remain valid without any data rewrite.
     */
    public function up(): void
    {
        Schema::create('academic_calendar_events', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type', 24)->default('event');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->boolean('all_day')->default(false);
            $table->string('location', 255)->nullable();
            $table->string('audience', 24)->default('all');
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['starts_at', 'is_published']);
            $table->index(['course_id', 'starts_at']);
            $table->index(['institution_id', 'starts_at']);
        });

        Schema::create('class_schedules', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('instructor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room', 80)->nullable();
            $table->string('building', 80)->nullable();
            $table->string('mode', 20)->default('on_campus');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['course_id', 'day_of_week']);
            $table->index(['instructor_id', 'day_of_week']);
        });

        Schema::create('course_resources', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type', 24)->default('document');
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->string('external_url', 2048)->nullable();
            $table->boolean('is_downloadable')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['course_id', 'position']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('course_id')->nullable()->constrained('courses')->cascadeOnDelete();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->nullOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->string('audience', 24)->default('course');
            $table->boolean('is_pinned')->default(false);
            $table->dateTime('published_at')->nullable();
            $table->timestamps();

            $table->index(['course_id', 'published_at']);
            $table->index(['institution_id', 'published_at']);
        });

        Schema::create('lesson_prerequisites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->foreignId('prerequisite_lesson_id')->constrained('lessons')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['lesson_id', 'prerequisite_lesson_id'], 'lesson_prereq_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_prerequisites');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('course_resources');
        Schema::dropIfExists('class_schedules');
        Schema::dropIfExists('academic_calendar_events');
    }
};
