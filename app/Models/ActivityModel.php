<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityModel extends Model
{
    use HasFactory;

    protected $table = 'activity';

    protected $fillable = [
        'child_code',
        'title',
        'category',
        'activity_date',
        'start_time',
        'end_time',
        'status',
        'notes',
        'photo',
    ];

    protected function casts(): array
    {
        return [
            'activity_date' => 'date:Y-m-d',
            'start_time' => 'string',
            'end_time' => 'string',
        ];
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }
}
