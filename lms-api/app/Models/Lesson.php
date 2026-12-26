<?php

namespace App\Models;

use App\Enums\LessonContentType;
use App\Models\Concerns\HasPublicId;
use Database\Factories\LessonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'title',
    'description',
    'content_type',
    'content_url',
    'content_body',
    'resource_url',
    'duration',
    'position',
])]
class Lesson extends Model
{
    /** @use HasFactory<LessonFactory> */
    use HasFactory, HasPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content_type' => LessonContentType::class,
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CourseModule, $this>
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(CourseModule::class, 'course_module_id');
    }

    /**
     * @return HasMany<LessonCompletion, $this>
     */
    public function completions(): HasMany
    {
        return $this->hasMany(LessonCompletion::class);
    }

    /**
     * @return HasMany<LessonNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(LessonNote::class);
    }

    /**
     * @return HasMany<DiscussionComment, $this>
     */
    public function discussionComments(): HasMany
    {
        return $this->hasMany(DiscussionComment::class);
    }

    /**
     * Lessons that must be completed before this lesson can be completed.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Lesson, $this>
     */
    public function prerequisites(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(
            Lesson::class,
            'lesson_prerequisites',
            'lesson_id',
            'prerequisite_lesson_id',
        )->withTimestamps();
    }

    /**
     * Lessons that list this lesson as a prerequisite.
     */
    public function dependents(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(
            Lesson::class,
            'lesson_prerequisites',
            'prerequisite_lesson_id',
            'lesson_id',
        )->withTimestamps();
    }
}
