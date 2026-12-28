<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificationModel;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $parentCode = $request->user()->parent_code;
        $oldNotificationIds = NotificationModel::where('parent_code', $parentCode)
            ->latest('created_at')
            ->latest('id')
            ->skip(50)
            ->pluck('id');

        if ($oldNotificationIds->isNotEmpty()) {
            NotificationModel::where('parent_code', $parentCode)
                ->whereIn('id', $oldNotificationIds)
                ->delete();
        }

        return response()->json(
            NotificationModel::where('parent_code', $parentCode)
                ->latest('created_at')
                ->latest('id')
                ->get()
        );
    }

    public function markAsRead(Request $request, NotificationModel $notification)
    {
        if ($notification->parent_code !== $request->user()->parent_code) {
            return response()->json(['message' => 'Notifikasi tidak ditemukan.'], 404);
        }

        $notification->update(['read_at' => now()]);

        return response()->json(['message' => 'Notifikasi ditandai sudah dibaca.']);
    }
}
