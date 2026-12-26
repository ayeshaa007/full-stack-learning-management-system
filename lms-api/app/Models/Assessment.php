<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'course_id', 'created_by', 'title', 'instructions', 'type', 'duration_minutes',
    'starts_at', 'ends_at', 'max_attempts', 'passing_percent', 'shuffle_questions',
    'show_results', 'status',
])]
class Assessment extends Model
{
    use HasPublicId;

    public const TYPES = ['quiz', 'exam', 'practice'];

    public const STATUSES = ['draft', 'published'];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'max_attempts' => 'integer',
            'passing_percent' => 'float',
            'shuffle_questions' => 'boolean',
            'show_results' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'assessment_questions')
            ->withPivot(['points', 'position'])
            ->withTimestamps()
            ->orderBy('assessment_questions.position')
            ->orderBy('questions.id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }
}
