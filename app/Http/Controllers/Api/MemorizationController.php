<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MemorizationModel;
use Illuminate\Http\Request;

class MemorizationController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate(['child_code' => ['nullable', 'string']]);

        $memorization = MemorizationModel::with('child')
            ->whereHas('child', function ($query) use ($request) {
                $query->where('parent_code', $request->user()->parent_code);
            })
            ->when($validated['child_code'] ?? null, function ($query, $childCode) {
                $query->where('child_code', $childCode);
            })
            ->orderBy('surah')
            ->get();

        return response()->json($memorization);
    }
}
