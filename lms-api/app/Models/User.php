<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'password',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const DEMO_STUDENT_EMAIL = 'student.demo@example.com';

    public const DEMO_TEACHER_EMAIL = 'teacher.demo@example.com';

    public const DEMO_ADMIN_EMAIL = 'admin.demo@example.com';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * Stable public identifier for user references. The legacy users table
     * uses numeric primary keys, so expose the primary key as a string rather
     * than returning null in newer academic resources.
     */
    public function getPublicIdAttribute(): string
    {
        return (string) $this->getKey();
    }

    public function isActive(): bool
    {
        return $this->is_active === null ? true : (bool) $this->is_active;
    }

    public function hasRole(UserRole|string $role): bool
    {
        $value = $role instanceof UserRole ? $role->value : $role;

        return $this->role instanceof UserRole
            ? $this->role->value === $value
            : (string) $this->role === $value;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(UserRole::Admin);
    }

    public function isInstructor(): bool
    {
        return $this->hasRole(UserRole::Instructor);
    }

    public function isStudent(): bool
    {
        return $this->hasRole(UserRole::Student);
    }

    /**
     * Shared portfolio demonstration addresses. These are intentionally not
     * secrets; the public showcase accounts are restricted by role policies.
     *
     * @return list<string>
     */
    public static function demoEmails(): array
    {
        return [
            self::DEMO_STUDENT_EMAIL,
            self::DEMO_TEACHER_EMAIL,
            self::DEMO_ADMIN_EMAIL,
        ];
    }

    public function isDemoAccount(): bool
    {
        return in_array(strtolower((string) $this->email), self::demoEmails(), true);
    }

    public function isDemoAdmin(): bool
    {
        return strtolower((string) $this->email) === self::DEMO_ADMIN_EMAIL && $this->isAdmin();
    }

    /**
     * @return list<int>
     */
    public static function demoAccountIds(): array
    {
        return self::query()
            ->whereIn('email', self::demoEmails())
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Academic faculty affiliation for staff accounts.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Faculty, $this>
     */
    public function faculty(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Department, $this>
     */
    public function department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Academic program for student accounts.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Program, $this>
     */
    public function program(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /**
     * Courses owned by this instructor.
     *
     * @return HasMany<Course, $this>
     */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id');
    }

    /**
     * Courses this user is enrolled in as a student.
     *
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * Personal lesson notes written by this user.
     *
     * @return HasMany<LessonNote, $this>
     */
    public function lessonNotes(): HasMany
    {
        return $this->hasMany(LessonNote::class);
    }

    /**
     * Discussion comments posted by this user.
     *
     * @return HasMany<DiscussionComment, $this>
     */
    public function discussionComments(): HasMany
    {
        return $this->hasMany(DiscussionComment::class);
    }

    /**
     * Paid course orders placed by this student.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Payment attempts belonging to this student.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Coupon redemptions reserved by this student.
     *
     * @return HasMany<CouponRedemption, $this>
     */
    public function couponRedemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /**
     * Course reviews written by this student.
     *
     * @return HasMany<CourseReview, $this>
     */
    public function courseReviews(): HasMany
    {
        return $this->hasMany(CourseReview::class);
    }

    /**
     * Course questions asked by this student.
     *
     * @return HasMany<CourseQuestion, $this>
     */
    public function courseQuestions(): HasMany
    {
        return $this->hasMany(CourseQuestion::class);
    }

    /**
     * Course answers written by this instructor.
     *
     * @return HasMany<CourseAnswer, $this>
     */
    public function courseAnswers(): HasMany
    {
        return $this->hasMany(CourseAnswer::class);
    }

    /**
     * In-app notifications addressed to this user (Laravel database channel).
     *
     * @return MorphMany<Notification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest('created_at')->orderByDesc('id');
    }

    /**
     * @return MorphMany<Notification, $this>
     */
    public function readNotifications(): MorphMany
    {
        return $this->notifications()->read();
    }

    /**
     * @return MorphMany<Notification, $this>
     */
    public function unreadNotifications(): MorphMany
    {
        return $this->notifications()->unread();
    }

    /**
     * Certificates issued to this student.
     *
     * @return HasMany<Certificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    public function assessmentAttempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function courseGrades(): HasMany
    {
        return $this->hasMany(CourseGrade::class);
    }

    public function authoredAnnouncements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'author_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
