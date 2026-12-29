<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ChildModel extends Model
{
    use HasFactory;

    protected $table = 'child';

    protected $primaryKey = 'child_code';

    public $incrementing = false;

    protected $keyType = 'string';

    public function health(): HasOne
    {
        return $this->hasOne(HealthModel::class, 'child_code');
    }

    public function healthRecords(): HasMany
    {
        return $this->hasMany(HealthRecordModel::class, 'child_code', 'child_code');
    }

    public function healthMedications(): HasMany
    {
        return $this->hasMany(HealthMedicationModel::class, 'child_code', 'child_code');
    }

    public function pickup(): HasMany
    {
        return $this->hasMany(PickupModel::class, 'child_code');
    }

    public function program(): HasOne
    {
        return $this->hasOne(ProgramModel::class, 'child_code');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PaymentModel::class, 'child_code');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(ParentModel::class, 'parent_code');
    }

    protected $fillable = [
        'child_code',
        'parent_code',
        'child_name',
        'initial_fee_paid',
        'gender',
        'born_date',
        'birth_certificate',
        'family_card',
        'photo',
        'sleep_time',
        'how_to_calm_children',
        'unique_habits',
    ];

    protected function casts(): array
    {
        return [
            'born_date' => 'date',
            'initial_fee_paid' => 'boolean',
            'gender' => 'encrypted',
            'birth_certificate' => 'encrypted',
            'family_card' => 'encrypted',
            'photo' => 'encrypted',
            'sleep_time' => 'encrypted',
            'how_to_calm_children' => 'encrypted',
            'unique_habits' => 'encrypted',
        ];
    }
}
