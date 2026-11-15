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

        $records = AttendanceModel::where('child_code', $child->child_code)
            ->whereBetween('attendance_date', [now()->startOfMonth(), now()->endOfMonth()])
            ->get();

        $today = $records->firstWhere('attendance_date', today());

        return response()->json([
            'child_code' => $child->child_code,
            'present' => $records->where('status', 'hadir')->count(),
            'permission' => $records->where('status', 'izin')->count(),
            'sick' => $records->where('status', 'sakit')->count(),
            'today_status' => $today?->status,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', 'in:hadir,izin,sakit'],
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
