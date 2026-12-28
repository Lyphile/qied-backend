<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChildModel;
use App\Models\HealthRecordModel;
use App\Models\HealthMedicationModel;
use Illuminate\Http\Request;

class ParentHealthController extends Controller
{
    public function show(Request $request, ChildModel $child)
    {
        HealthRecordModel::whereDate('record_date', '<', today()->toDateString())->delete();
        HealthMedicationModel::whereDate('record_date', '<', today()->toDateString())->delete();

        if ($child->parent_code !== $request->user()->parent_code) {
            return response()->json(['message' => 'Data anak tidak ditemukan.'], 404);
        }

        $record = $child->healthRecords()->whereDate('record_date', now()->toDateString())->first();
        $medications = $child->healthMedications()
            ->whereDate('record_date', now()->toDateString())
            ->latest('medication_time')
            ->get();

        return response()->json([
            'profile' => $child->health,
            'daily_record' => $record,
            'medication_records' => $medications,
        ]);
    }
}
