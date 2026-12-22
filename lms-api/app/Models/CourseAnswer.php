<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\CourseAnswerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['content'])]
class CourseAnswer extends Model
{
    /** @use HasFactory<CourseAnswerFactory> */
    use HasFactory, HasPublicId;

    /**
     * @return BelongsTo<CourseQuestion, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(CourseQuestion::class, 'question_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
