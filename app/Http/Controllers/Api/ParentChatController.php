<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatMessageModel;
use Illuminate\Http\Request;

class ParentChatController extends Controller
{
    public function index(Request $request)
    {
        $messages = ChatMessageModel::with('employee')
            ->where('parent_code', $request->user()->parent_code)
            ->oldest()->get();
        ChatMessageModel::where('parent_code', $request->user()->parent_code)
            ->where('sender_type', 'employee')
            ->where('is_read', false)
            ->update(['is_read' => true]);
        $messages->each(function ($message) {
            if ($message->parent_hidden_at !== null) {
                $message->message = '';
            }
        });

        return response()->json($messages);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:5000', 'required_without:photo'],
            'employee_code' => ['nullable', 'string', 'exists:employee,employee_code'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $photo = $request->hasFile('photo')
            ? $request->file('photo')->store('photos/chat', 'local')
            : null;

        return response()->json(ChatMessageModel::create([
            'parent_code' => $request->user()->parent_code,
            'employee_code' => $validated['employee_code'] ?? null,
            'sender_type' => 'parent',
            'message' => $validated['message'] ?? '',
            'photo' => $photo,
            'is_read' => false,
        ]), 201);
    }

    public function clear(Request $request)
    {
        ChatMessageModel::where('parent_code', $request->user()->parent_code)
            ->update([
                'message' => '',
                'photo' => null,
                'parent_hidden_at' => now(),
                'is_read' => true,
            ]);

        return response()->json(['message' => 'Seluruh pesan berhasil dibersihkan.']);
    }

    public function unreadCount(Request $request)
    {
        $count = ChatMessageModel::where('parent_code', $request->user()->parent_code)
            ->where('sender_type', 'employee')
            ->where('is_read', false)
            ->count();

        return response()->json(['count' => $count]);
    }
}
