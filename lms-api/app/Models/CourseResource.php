<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'course_id', 'uploaded_by', 'title', 'description', 'type', 'file_path', 'file_name',
    'file_size', 'mime_type', 'external_url', 'is_downloadable', 'position',
])]
class CourseResource extends Model
{
    use HasPublicId;

    protected function casts(): array
    {
        return [
            'is_downloadable' => 'boolean',
            'position' => 'integer',
            'file_size' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
