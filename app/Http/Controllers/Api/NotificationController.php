<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificationModel;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        NotificationModel::where(
            'parent_code',
            $request->user()->parent_code
        )
            ->where('created_at', '<', now()->subMonth())
            ->delete();

        return response()->json(
            NotificationModel::where('parent_code', $request->user()->parent_code)->latest()->get()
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
