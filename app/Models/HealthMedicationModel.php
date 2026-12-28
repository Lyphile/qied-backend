<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthMedicationModel extends Model
{
    use HasFactory;

    protected $table = 'health_medication';

    protected $fillable = [
        'child_code', 'record_date', 'medication', 'medication_amount',
        'medication_time', 'recorded_by_employee_code',
    ];

    protected function casts(): array
    {
        return ['record_date' => 'date'];
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }
}
