<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'course_id', 'created_by', 'title', 'instructions', 'due_at', 'max_score',
    'allow_late', 'late_penalty_percent', 'attachment_path', 'attachment_name',
    'attachment_size', 'attachment_mime', 'is_published',
])]
class Assignment extends Model
{
    use HasPublicId;

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'max_score' => 'float',
            'allow_late' => 'boolean',
            'late_penalty_percent' => 'integer',
            'attachment_size' => 'integer',
            'is_published' => 'boolean',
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

    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    public function studentSubmission(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(AssignmentSubmission::class);
    }
}
