<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeAttendanceModel extends Model
{
    protected $table = 'employee_attendance';

    protected $fillable = [
        'employee_code',
        'attendance_date',
        'status',
        'reason',
        'arrival_at',
        'departure_at',
        'attachment_path',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'arrival_at' => 'datetime',
            'departure_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_code', 'employee_code');
    }
}
