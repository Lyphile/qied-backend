<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthRecordModel extends Model {
    use HasFactory;

    protected $table = 'health_record';

    protected $fillable = [
        'child_code',
        'record_date',
        'condition',
        'bowel_movement',
        'urination',
        'medication',
        'medication_amount',
        'medication_time',
        'sleep_start',
        'sleep_end',
        'notes',
        'recorded_by_employee_code'
    ];

    protected function casts(): array {
        return ['record_date' => 'date'];
    }

    public function child(): BelongsTo {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }
}
