<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'institution_id', 'letter', 'min_percent', 'max_percent', 'grade_points',
    'is_passing', 'sort_order',
])]
class GradeScaleEntry extends Model
{
    protected function casts(): array
    {
        return [
            'min_percent' => 'float',
            'max_percent' => 'float',
            'grade_points' => 'float',
            'is_passing' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }
}
