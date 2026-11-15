<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramModel extends Model {
    use HasFactory;

    protected $table = 'program';
    protected $primaryKey = 'program_code';
    public $incrementing = false;
    protected $keyType = 'string';

    public function child(): BelongsTo {
        return $this->belongsTo(ChildModel::class,'child_code');
    }

    protected $fillable = [
        'program_code',
        'child_code',
        'start_date',
        'day_care',
        'program_type'
    ];

    protected function casts(): Array {
        return [
            'start_date' => 'date',
            'day_care' => 'string'
        ];
    }

}
