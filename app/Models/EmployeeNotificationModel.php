<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmployeeNotificationModel extends Model
{
    use HasFactory;

    protected $table = 'employee_notification';

    protected $fillable = ['employee_code', 'title', 'message', 'type', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
