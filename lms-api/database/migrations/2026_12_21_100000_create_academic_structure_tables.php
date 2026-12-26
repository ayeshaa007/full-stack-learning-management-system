<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive university academic hierarchy. Existing identity, catalog and
     * enrollment records remain valid because every new reference is nullable.
     */
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name');
            $table->string('short_name', 40)->nullable();
            $table->string('slug')->unique();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->timestamps();
        });

        Schema::create('faculties', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 16);
            $table->string('slug');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['institution_id', 'code']);
            $table->unique(['institution_id', 'slug']);
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('faculty_id')->constrained('faculties')->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 16);
            $table->string('slug');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['faculty_id', 'code']);
            $table->unique(['faculty_id', 'slug']);
        });

        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 24);
            $table->string('slug');
            $table->string('degree_type', 40)->default('Bachelor');
            $table->unsignedTinyInteger('duration_years')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['department_id', 'code']);
            $table->unique(['department_id', 'slug']);
        });

        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->string('name', 60);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('active');
            $table->boolean('is_current')->default(false);
            $table->timestamps();

            $table->unique(['institution_id', 'name']);
            $table->index(['institution_id', 'is_current']);
        });

        Schema::create('semesters', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedTinyInteger('sequence')->default(1);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false);
            $table->timestamps();

            $table->unique(['academic_session_id', 'sequence']);
            $table->index(['academic_session_id', 'is_current']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('faculty_id')->nullable()->constrained('faculties')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->string('academic_identifier', 40)->nullable();
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->foreignId('faculty_id')->nullable()->constrained('faculties')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->string('course_code', 32)->nullable();
            $table->unsignedTinyInteger('credit_units')->nullable();

            $table->index('course_code');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropIndex(['course_code']);
            $table->dropConstrainedForeignId('semester_id');
            $table->dropConstrainedForeignId('program_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('faculty_id');
            $table->dropColumn(['course_code', 'credit_units']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('program_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('faculty_id');
            $table->dropColumn('academic_identifier');
        });

        Schema::dropIfExists('semesters');
        Schema::dropIfExists('academic_sessions');
        Schema::dropIfExists('programs');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('faculties');
        Schema::dropIfExists('institutions');
    }
};
