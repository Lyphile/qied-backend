<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityModel;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['nullable', 'string'],
            'date' => ['nullable', 'date'],
        ]);

        $activities = ActivityModel::with('child')
            ->when($validated['child_code'] ?? null, function ($query, $childCode) use ($request) {
                $query->where('child_code', $childCode)
                    ->whereHas('child', function ($childQuery) use ($request) {
                        $childQuery->where('parent_code', $request->user()->parent_code);
                    });
            })
            ->when($validated['date'] ?? null, function ($query, $date) {
                $query->whereDate('activity_date', $date);
            })
            ->orderBy('activity_date')
            ->orderBy('start_time')
            ->get();

        return response()->json($activities);
    }
}
