<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceModel;
use App\Models\ChildModel;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function summary(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['required', 'string'],
        ]);

        $child = ChildModel::where('child_code', $validated['child_code'])
            ->where('parent_code', $request->user()->parent_code)
            ->firstOrFail();

        $now = now();
        $records = AttendanceModel::where('child_code', $child->child_code)
            ->whereBetween('attendance_date', [
                $now->copy()->startOfMonth()->toDateString(),
                $now->copy()->endOfMonth()->toDateString(),
            ])
            ->get();

        $todayStatus = AttendanceModel::where('child_code', $child->child_code)
            ->whereDate('attendance_date', $now->toDateString())
            ->value('status');
        $nextServerDay = $now->copy()->addDay()->startOfDay();

        return response()->json([
            'child_code' => $child->child_code,
            'present' => $records->where('status', 'hadir')->count(),
            'permission' => $records->where('status', 'izin')->count(),
            'sick' => $records->where('status', 'sakit')->count(),
            'alpha' => $records->where('status', 'alpha')->count(),
            'today_status' => $todayStatus,
            'refresh_in_seconds' => max(1, (int) $now->diffInSeconds($nextServerDay)),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', 'in:hadir,izin,sakit,alpha'],
        ]);

        $attendance = AttendanceModel::updateOrCreate(
            [
                'child_code' => $validated['child_code'],
                'attendance_date' => $validated['attendance_date'],
            ],
            ['status' => $validated['status']],
        );

        return response()->json($attendance, 201);
    }
}
