<?php

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\EmployeeNotificationModel;

class EmployeeNotificationService
{
    public static function notifyRole(string $role, string $title, string $message, string $type): void
    {
        EmployeeModel::where('role', $role)
            ->where('is_active', true)
            ->get()
            ->each(function (EmployeeModel $employee) use ($title, $message, $type) {
                EmployeeNotificationModel::create([
                    'employee_code' => $employee->employee_code,
                    'title' => $title,
                    'message' => $message,
                    'type' => $type,
                ]);
            });
    }
}