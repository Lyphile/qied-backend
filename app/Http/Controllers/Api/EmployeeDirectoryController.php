<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;

class EmployeeDirectoryController extends Controller
{
    public function index()
    {
        return response()->json(EmployeeModel::query()
            ->where('is_active', true)
            ->select(['employee_code', 'name', 'email', 'phone', 'role', 'photo'])
            ->orderBy('name')->get());
    }
}
