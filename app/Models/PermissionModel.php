<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PermissionModel extends Model {
    use HasFactory;

    protected $table = 'permission';
    protected $primaryKey = 'permission_code';
    public $incrementing = false;
    protected $keyType = 'string';

    public function parent(): BelongsTo {
        return $this->belongsTo(ParentModel::class,'parent_code');
    }

    public function child(): BelongsTo {
        return $this->belongsTo(ChildModel::class, 'child_code', 'child_code');
    }

    protected $fillable = [
        'permission_code',
        'parent_code',
        'child_code',
        'category_permission',
        'other_permission_type',
        'reason_permission',
        'status',
        'review_note',
        'reviewed_by_employee_code',
        'reviewed_at'
    ];

    protected function casts(): array {
        return ['reviewed_at' => 'datetime'];
    }
}
