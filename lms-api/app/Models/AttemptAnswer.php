<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'attempt_id', 'question_id', 'selected_option_ids', 'answer_text', 'awarded_points',
    'is_correct', 'feedback', 'graded_by', 'graded_at',
])]
class AttemptAnswer extends Model
{
    use HasPublicId;

    protected function casts(): array
    {
        return [
            'selected_option_ids' => 'array',
            'awarded_points' => 'float',
            'is_correct' => 'boolean',
            'graded_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(AssessmentAttempt::class, 'attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
