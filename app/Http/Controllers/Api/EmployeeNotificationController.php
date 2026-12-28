<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeNotificationModel;
use Illuminate\Http\Request;

class EmployeeNotificationController extends Controller
{
    public function index(Request $request)
    {
        $employeeCode = $request->user()->employee_code;
        $oldIds = EmployeeNotificationModel::where('employee_code', $employeeCode)
            ->latest('created_at')->latest('id')->skip(50)->pluck('id');
        if ($oldIds->isNotEmpty()) EmployeeNotificationModel::whereIn('id', $oldIds)->delete();

        $query = EmployeeNotificationModel::where('employee_code', $employeeCode);
        if ($request->user()->role === 'activity') {
            $query->whereIn('type', ['child_registered', 'permission_review']);
        }

        return response()->json($query->latest('created_at')->latest('id')->get());
    }

    public function markAsRead(Request $request, EmployeeNotificationModel $notification)
    {
        if ($notification->employee_code !== $request->user()->employee_code) {
            return response()->json(['message' => 'Notifikasi tidak ditemukan.'], 404);
        }
        $notification->update(['read_at' => now()]);
        return response()->json(['message' => 'Notifikasi dibaca.']);
    }
}
