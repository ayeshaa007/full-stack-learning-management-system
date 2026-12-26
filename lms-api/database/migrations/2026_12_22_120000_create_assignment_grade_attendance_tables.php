<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Additive assignments, grading, attendance, enrollment approvals and
     * institutional administration tables. Existing enrollments default to
     * approved and existing courses do not require approval.
     */
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->dateTime('due_at');
            $table->decimal('max_score', 6, 2)->default(100);
            $table->boolean('allow_late')->default(false);
            $table->unsignedTinyInteger('late_penalty_percent')->default(0);
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->unsignedBigInteger('attachment_size')->nullable();
            $table->string('attachment_mime', 120)->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->index(['course_id', 'due_at']);
            $table->index(['course_id', 'is_published']);
        });

        Schema::create('assignment_submissions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('assignment_id')->constrained('assignments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->longText('content')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->dateTime('submitted_at');
            $table->boolean('is_late')->default(false);
            $table->string('status', 20)->default('submitted');
            $table->decimal('score', 6, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('graded_at')->nullable();
            $table->timestamps();

            $table->unique(['assignment_id', 'user_id'], 'assignment_submission_unique');
            $table->index(['assignment_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('grade_scale_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->cascadeOnDelete();
            $table->string('letter', 8);
            $table->decimal('min_percent', 5, 2);
            $table->decimal('max_percent', 5, 2);
            $table->decimal('grade_points', 3, 2);
            $table->boolean('is_passing')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['institution_id', 'letter']);
        });

        Schema::create('course_grades', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->decimal('score_percent', 5, 2)->nullable();
            $table->string('letter_grade', 8)->nullable();
            $table->decimal('grade_points', 3, 2)->nullable();
            $table->unsignedTinyInteger('credit_units')->default(0);
            $table->string('status', 20)->default('draft');
            $table->text('remarks')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('finalized_at')->nullable();
            $table->timestamps();

            $table->unique('enrollment_id');
            $table->index(['user_id', 'status']);
            $table->index(['course_id', 'status']);
        });

        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('topic', 255)->nullable();
            $table->date('session_date');
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamps();

            $table->index(['course_id', 'session_date']);
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('present');
            $table->string('remarks', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at')->nullable();
            $table->timestamps();

            $table->unique(['attendance_session_id', 'enrollment_id'], 'attendance_record_unique');
            $table->index(['user_id', 'status']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role', 20);
            $table->string('permission', 80);
            $table->boolean('allowed')->default(true);
            $table->timestamps();

            $table->unique(['role', 'permission']);
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('subject_type', 120)->nullable();
            $table->string('subject_public_id', 64)->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['action', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('approved');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->index(['approval_status', 'course_id']);
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('requires_enrollment_approval')->default(false);
        });

        $now = now();
        $scale = [
            ['A', 90, 100, 4.0, true],
            ['B', 80, 89.99, 3.0, true],
            ['C', 70, 79.99, 2.0, true],
            ['D', 60, 69.99, 1.0, true],
            ['F', 0, 59.99, 0.0, false],
        ];

        foreach ($scale as $index => [$letter, $min, $max, $points, $passing]) {
            DB::table('grade_scale_entries')->insert([
                'institution_id' => null,
                'letter' => $letter,
                'min_percent' => $min,
                'max_percent' => $max,
                'grade_points' => $points,
                'is_passing' => $passing,
                'sort_order' => $index,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $permissions = [
            'student' => [
                'view_academics', 'submit_assignments', 'take_assessments', 'view_grades',
            ],
            'instructor' => [
                'view_academics', 'manage_announcements', 'manage_assignments', 'grade_assignments',
                'manage_assessments', 'grade_assessments', 'manage_attendance', 'manage_gradebook',
                'upload_resources', 'manage_schedules', 'manage_curriculum', 'view_reports',
            ],
            'admin' => [
                'view_academics', 'manage_academics', 'allocate_courses', 'approve_enrollments',
                'manage_calendar', 'manage_roles', 'view_reports', 'view_activity', 'view_grades',
            ],
        ];

        foreach ($permissions as $role => $names) {
            foreach ($names as $permission) {
                DB::table('role_permissions')->insert([
                    'role' => $role,
                    'permission' => $permission,
                    'allowed' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('requires_enrollment_approval');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropIndex(['approval_status', 'course_id']);
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval_status', 'approved_at', 'decision_note']);
        });

        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_sessions');
        Schema::dropIfExists('course_grades');
        Schema::dropIfExists('grade_scale_entries');
        Schema::dropIfExists('assignment_submissions');
        Schema::dropIfExists('assignments');
    }
};
