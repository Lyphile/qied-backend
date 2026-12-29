<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthModel extends Model
{
    use HasFactory;

    protected $table = 'health';

    protected $primaryKey = 'health_code';

    public $incrementing = false;

    protected $keyType = 'string';

    public function child(): BelongsTo
    {
        return $this->belongsTo(ChildModel::class, 'child_code');
    }

    protected $fillable = [
        'health_code',
        'child_code',
        'blood_type',
        'food_allergies',
        'drug_allergies',
        'disease_history',
        'doctor_note',
    ];

    protected function casts(): array
    {
        return [
            'blood_type' => 'encrypted',
            'food_allergies' => 'encrypted',
            'drug_allergies' => 'encrypted',
            'disease_history' => 'encrypted',
            'doctor_note' => 'encrypted',
        ];
    }
}
