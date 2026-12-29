<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class ParentModel extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'parent';

    protected $primaryKey = 'parent_code';

    public $incrementing = false;

    protected $keyType = 'string';

    public function child(): HasMany
    {
        return $this->hasMany(ChildModel::class, 'parent_code');
    }

    protected $fillable = [
        'parent_code',
        'name',
        'email',
        'phone',
        'relationship',
        'photo',
        'birth_date',
        'gender',
        'password', 'two_factor_enabled',
        'notification_preferences',
        'security_question',
        'security_answer',
        'security_failed_attempts',
        'security_answer_attempts',
        'security_locked_until',
    ];

    protected $hidden = [
        'password',
        'security_answer',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'relationship' => 'encrypted',
            'photo' => 'encrypted',
            'gender' => 'encrypted',
            'two_factor_enabled' => 'boolean',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'notification_preferences' => 'array',
            'security_locked_until' => 'datetime',
        ];
    }
}
