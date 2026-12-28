<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FoodRecordModel;
use Illuminate\Http\Request;

class FoodRecordController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['nullable', 'string'],
            'date' => ['nullable', 'date'],
        ]);

        $date = $validated['date'] ?? today()->toDateString();

        $records = FoodRecordModel::with('child')
            ->whereHas('child', function ($query) use ($request) {
                $query->where('parent_code', $request->user()->parent_code);
            })
            ->when($validated['child_code'] ?? null, function ($query, $childCode) {
                $query->where('child_code', $childCode);
            })
            ->whereDate('record_date', $date)
            ->orderByDesc('record_date')
            ->orderByDesc('id')
            ->get();

        return response()->json($records);
    }
}
