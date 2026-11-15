<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChildModel;
use Illuminate\Http\Request;

class ChildDataController extends Controller
{
    public function index(Request $request)
    {
        $children = ChildModel::with(['health', 'pickup', 'program'])
            ->where('parent_code', $request->user()->parent_code)
            ->get();

        return response()->json($children);
    }

    public function show(Request $request, ChildModel $child)
    {
        if ($child->parent_code !== $request->user()->parent_code) {
            return response()->json(['message' => 'Data anak tidak ditemukan.'], 404);
        }

        return response()->json($child->load(['health', 'pickup', 'program']));
    }
}
