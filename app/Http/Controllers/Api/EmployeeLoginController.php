<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class EmployeeLoginController extends Controller {
    public function login(Request $request) {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $employee = EmployeeModel::where('email', $validated['email'])->first();

        if (!$employee || !$employee->is_active || !Hash::check($validated['password'], $employee->password)) {
            return response()->json(['message' => 'Email atau password pegawai salah.'], 401);
        }

        $token = $employee->createToken('employee-daycare')->plainTextToken;

        return response()->json([
            'message' => 'Login pegawai berhasil.',
            'token' => $token,
            'employee' => [
                'employee_code' => $employee->employee_code,
                'name' => $employee->name,
                'email' => $employee->email,
                'role' => $employee->role,
                'photo' => $employee->photo,
            ],
        ]);
    }
}
