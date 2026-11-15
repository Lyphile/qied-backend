<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemorizationModel extends Model
{
    use HasFactory;

    protected $table = 'memorization';

    protected $fillable = [
        'child_code',
        'surah',
        'total_verses',
        'memorized_verses',
        'status',
        'recorded_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_verses' => 'integer',
            'memorized_verses' => 'integer',
            'recorded_date' => 'date',
        ];
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }
}
