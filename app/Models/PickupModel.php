<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickupModel extends Model {
    use HasFactory;

    protected $table = 'pickup';
    protected $primaryKey = 'pickup_code';
    public $incrementing = false;
    protected $keyType = 'string';

    public function child(): BelongsTo {
        return $this->belongsTo(ChildModel::class,'child_code');
    }

    protected $fillable = [
        'pickup_code',
        'child_code',
        'name',
        'relationship',
        'phone',
        'photo',
        'is_history'
    ];

    protected function casts(): array {
        return [
            'photo' => 'string',
            'is_history' => 'boolean',
        ];
    }
}
