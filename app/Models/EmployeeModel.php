<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class EmployeeModel extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'employee';

    protected $primaryKey = 'employee_code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'employee_code', 'name', 'email', 'phone', 'password', 'role', 'is_active',
        'birth_date', 'gender', 'experience_description', 'photo', 'email_verified_at', 'two_factor_enabled',
        'notification_preferences',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'photo' => 'encrypted',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'email_verified_at' => 'datetime',
            'two_factor_enabled' => 'boolean',
            'notification_preferences' => 'array',
        ];
    }
}
