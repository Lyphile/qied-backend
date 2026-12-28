<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IslamicProgressModel extends Model
{
    protected $table = 'islamic_progress';

    protected $fillable = [
        'child_code', 'category', 'iqra', 'verse', 'practice_type',
        'practice_name', 'progress', 'assessment', 'notes', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'verse' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }
}
