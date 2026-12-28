<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PermissionModel;
use App\Models\AdminRecentActivityModel;
use App\Services\GeneratorCode;
use App\Services\EmployeeNotificationService;

class PermissionController extends Controller {
    public function index(Request $request) {
        return response()->json(
            PermissionModel::with('child')
                ->where('parent_code', $request->user()->parent_code)
                ->whereDate('created_at', today())
                ->latest()
                ->get()
        );
    }

    public function permission(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
            'category_permission' => [
                'required',
                'string'
            ],
            'other_permission_type' => ['nullable', 'required_if:category_permission,Lainnya', 'string', 'max:255'],
            'reason_permission' => [
                'required',
                'string'
            ]
        ]);

        $childBelongsToParent = \App\Models\ChildModel::where('child_code', $validated['child_code'])
            ->where('parent_code', $request->user()->parent_code)
            ->exists();

        if (!$childBelongsToParent) {
            return response()->json(['message' => 'Anak tidak ditemukan.'], 404);
        }

        
        $generator = new GeneratorCode();

        $parent_code = $request->user()->parent_code;
        $permission_code = $generator->generateCode('permission_code_seq', 'PSN');

        $permissionData = $validated;
        if ($validated['category_permission'] !== 'Lainnya') {
            $permissionData['other_permission_type'] = null;
        }
        $permissionData['permission_code'] = $permission_code;
        $permissionData['parent_code'] = $parent_code;
        $permissionData['status'] = 'pending';

        $permission = PermissionModel::create($permissionData);
        AdminRecentActivityModel::firstOrCreate([
            'activity_type' => 'permission',
            'source_id' => $permission->permission_code,
        ]);
        $child = \App\Models\ChildModel::find($validated['child_code']);
        EmployeeNotificationService::notifyRole(
            'admin',
            'Pengajuan Perizinan',
            ($child?->child_name ?? 'Nama anak') . ' membuat perizinan, silakan lakukan verifikasi segera.',
            'permission',
        );

        return response('', 201);
    }
}
