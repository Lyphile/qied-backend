<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceModel extends Model
{
    protected $table = 'attendance';

    protected $fillable = [
        'child_code',
        'attendance_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
        ];
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }
}
