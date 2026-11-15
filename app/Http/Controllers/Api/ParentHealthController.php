<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChildModel;
use Illuminate\Http\Request;

class ParentHealthController extends Controller
{
    public function show(Request $request, ChildModel $child)
    {
        if ($child->parent_code !== $request->user()->parent_code) {
            return response()->json(['message' => 'Data anak tidak ditemukan.'], 404);
        }

        $record = $child->healthRecords()->whereDate('record_date', now()->toDateString())->first();

        return response()->json([
            'profile' => $child->health,
            'daily_record' => $record,
        ]);
    }
}
