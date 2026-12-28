<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAttendanceModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeAttendanceController extends Controller
{
    public function today(Request $request)
    {
        $today = now('Asia/Jakarta')->toDateString();
        $attendance = EmployeeAttendanceModel::where(
            'employee_code',
            $request->user()->employee_code,
        )
            ->whereDate('attendance_date', $today)
            ->first();

        return response()->json($attendance);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:hadir,izin'],
            'attendance_type' => [
                'required_if:status,hadir',
                'nullable',
                'in:datang,pulang',
            ],
            'reason' => ['nullable', 'required_if:status,izin', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'max:10240'],
        ]);

        if (
            $validated['status'] === 'izin' &&
            trim($validated['reason'] ?? '') === ''
        ) {
            return response()->json([
                'message' => 'Alasan izin wajib diisi.',
            ], 422);
        }

        $today = now('Asia/Jakarta')->toDateString();
        return DB::transaction(function () use ($request, $validated, $today) {
            $identity = [
                'employee_code' => $request->user()->employee_code,
                'attendance_date' => $today,
            ];
            $attendance = EmployeeAttendanceModel::where($identity)
                ->lockForUpdate()
                ->first();

            if ($validated['status'] === 'izin') {
                if ($attendance) {
                    abort(409, 'Absensi hari ini sudah dilakukan.');
                }

                $attendance = EmployeeAttendanceModel::firstOrCreate(
                    $identity,
                    [
                        'status' => 'izin',
                        'reason' => trim($validated['reason']),
                    ],
                );
                if (!$attendance->wasRecentlyCreated) {
                    abort(409, 'Absensi hari ini sudah dilakukan.');
                }

                if ($request->hasFile('attachment')) {
                    $path = $request->file('attachment')->store(
                        'employee-attendance',
                        'public',
                    );
                    if ($path === false) {
                        throw new \RuntimeException(
                            'File pendukung izin gagal disimpan.',
                        );
                    }
                    $attendance->setAttribute('attachment_path', $path);
                    $attendance->save();
                }

                return response()->json($attendance->fresh(), 201);
            }

            $created = false;
            if ($attendance && $attendance->getAttribute('status') === 'izin') {
                abort(409, 'Absensi izin hari ini sudah dilakukan.');
            }

            if ($validated['attendance_type'] === 'datang') {
                if (!$attendance) {
                    $attendance = EmployeeAttendanceModel::firstOrCreate(
                        $identity,
                        ['status' => 'hadir'],
                    );
                    $created = $attendance->wasRecentlyCreated;
                }
                $attendance = EmployeeAttendanceModel::whereKey($attendance->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($attendance->arrival_at) {
                    abort(409, 'Absensi datang hari ini sudah dilakukan.');
                }
                $attendance->setAttribute('status', 'hadir');
                $attendance->setAttribute('arrival_at', now('Asia/Jakarta'));
            } else {
                if (
                    !$attendance ||
                    !$attendance->getAttribute('arrival_at')
                ) {
                    abort(409, 'Absensi datang harus dilakukan terlebih dahulu.');
                }
                if ($attendance->getAttribute('departure_at')) {
                    abort(409, 'Absensi pulang hari ini sudah dilakukan.');
                }
                $attendance->setAttribute('departure_at', now('Asia/Jakarta'));
            }

            $attendance->save();

            return response()->json($attendance->fresh(), $created ? 201 : 200);
        });
    }
}
