<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use App\Models\Concerns\HasPublicId;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'status',
    'completed_at',
    'last_accessed_at',
    'approval_status',
    'approved_by',
    'approved_at',
    'decision_note',
])]
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use HasFactory, HasPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'enrolled_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_accessed_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * Only approved enrollments grant access to course learning content.
     */
    public function isApproved(): bool
    {
        return $this->approval_status === null || $this->approval_status === 'approved';
    }

    public function scopeApproved($query)
    {
        return $query->where(function ($builder): void {
            $builder->where('approval_status', 'approved')->orWhereNull('approval_status');
        });
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function courseGrade(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CourseGrade::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    public function assessmentAttempts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return HasMany<LessonCompletion, $this>
     */
    public function lessonCompletions(): HasMany
    {
        return $this->hasMany(LessonCompletion::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<Certificate, $this>
     */
    public function certificate(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Certificate::class);
    }
}
