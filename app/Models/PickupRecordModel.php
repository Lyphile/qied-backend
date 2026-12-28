<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickupRecordModel extends Model {
    use HasFactory;

    protected $table = 'pickup_record';

    protected $fillable = [
        'pickup_code', 'child_code', 'group_code', 'pickup_date', 'status',
        'picked_up_at', 'verified_by_employee_code'
    ];

    protected function casts(): array {
        return [
            'pickup_date' => 'date',
            'picked_up_at' => 'datetime'
        ];
    }

    public function pickup(): BelongsTo {
        return $this->belongsTo(PickupModel::class, 'pickup_code', 'pickup_code');
    }

    public function child(): BelongsTo {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }
}

