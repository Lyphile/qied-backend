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
        $messages->each(function ($message) {
            if ($message->parent_hidden_at !== null) $message->message = '';
        });
        return response()->json($messages);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'employee_code' => ['nullable', 'string', 'exists:employee,employee_code'],
        ]);

        return response()->json(ChatMessageModel::create([
            'parent_code' => $request->user()->parent_code,
            'employee_code' => $validated['employee_code'] ?? null,
            'sender_type' => 'parent',
            'message' => $validated['message'],
            'is_read' => false,
        ]), 201);
    }

    public function clear(Request $request)
    {
        ChatMessageModel::where('parent_code', $request->user()->parent_code)
            ->update(['parent_hidden_at' => now(), 'is_read' => true]);
        return response()->json(['message' => 'Seluruh pesan berhasil dibersihkan.']);
    }
}
