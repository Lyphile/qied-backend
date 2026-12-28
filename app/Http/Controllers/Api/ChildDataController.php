<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PickupRecordModel;
use App\Models\ChildModel;
use Illuminate\Http\Request;

class ChildDataController extends Controller
{
    public function index(Request $request)
    {
        $children = ChildModel::with(['health', 'pickup', 'program'])
            ->where('parent_code', $request->user()->parent_code)
            ->get();

        $records = PickupRecordModel::whereDate('pickup_date', today())
            ->whereIn('child_code', $children->pluck('child_code'))
            ->get()
            ->keyBy('pickup_code');

        $children->each(function ($child) use ($records) {
            $child->setRelation('pickup', $child->pickup->map(function ($pickup) use ($records) {
                $record = $records->get($pickup->pickup_code);
                $data = $pickup->toArray();
                $data['group_code'] = $record?->group_code;
                $data['has_today_record'] = $record !== null;
                $data['pickup_date'] = today()->toDateString();
                $data['status'] = $record?->status ?? 'pending';
                $data['picked_up_at'] = $record?->picked_up_at;

                return $data;
            }));
        });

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
