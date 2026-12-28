<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;

class EmployeeDirectoryController extends Controller
{
    public function index()
    {
        $employees = EmployeeModel::query()
            ->where('is_active', true)
            ->select([
                'employee_code', 'name', 'email', 'phone', 'role', 'photo',
                'birth_date', 'gender', 'experience_description',
            ])
            ->orderBy('name')
            ->get()
            ->map(function ($employee) {
                return [
                    'employee_code' => $employee->employee_code,
                    'name' => $employee->name,
                    'email' => filled($employee->email)
                        ? $employee->email
                        : 'daycare@gmail.com',
                    'phone' => filled($employee->phone)
                        ? $employee->phone
                        : '085183119365',
                    'role' => $employee->role,
                    'photo' => $employee->photo,
                    'birth_date' => $employee->birth_date,
                    'gender' => $employee->gender,
                    'experience_description' => $employee->experience_description,
                ];
            });

        return response()->json($employees);
    }
}
