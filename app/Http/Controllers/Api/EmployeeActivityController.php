<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityModel;
use App\Models\ChildModel;
use App\Models\FoodRecordModel;
use App\Models\HealthModel;
use App\Models\HealthRecordModel;
use App\Models\MemorizationModel;
use App\Models\DocumentationModel;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeActivityController extends Controller {
    public function storeDocumentation(Request $request) {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string'],
            'photo' => ['required', 'image', 'max:5120'],
        ]);

        $validated['photo'] = $request->file('photo')->store('documentation', 'public');
        $validated['activity_date'] = now()->toDateString();

        return response()->json(DocumentationModel::create($validated), 201);
    }

    public function storeSchedule(Request $request) {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string'],
            'activity_date' => ['required', 'date'],
        ]);

        $children = ChildModel::pluck('child_code');
        $records = $children->map(fn ($childCode) => ActivityModel::create([
            'child_code' => $childCode,
            'title' => $validated['title'],
            'category' => 'Kegiatan',
            'activity_date' => $validated['activity_date'],
            'status' => 'scheduled',
            'notes' => $validated['description'],
        ]));

        return response()->json(['created' => $records->count()], 201);
    }
    public function dashboard() {
        $today = now()->toDateString();

        return response()->json([
            'total_children' => ChildModel::count(),
            'activities_today' => ActivityModel::whereDate('activity_date', $today)->count(),
            'food_records_today' => FoodRecordModel::whereDate('record_date', $today)->count(),
            'health_records_today' => HealthRecordModel::whereDate('record_date', $today)->count(),
            'health_children_today' => HealthRecordModel::whereDate('record_date', $today)->distinct('child_code')->count('child_code'),
            'memorization_records' => MemorizationModel::count(),
            'memorization_active_children' => MemorizationModel::whereIn('status', ['progress', 'selesai'])->distinct('child_code')->count('child_code'),
            'latest_updates' => ActivityModel::with('child')->latest()->limit(5)->get(),
            'latest_food_records' => FoodRecordModel::with('child')->latest()->limit(5)->get(),
            'latest_health_records' => HealthRecordModel::with('child')->latest()->limit(5)->get(),
            'latest_memorizations' => MemorizationModel::with('child')->latest()->limit(5)->get(),
        ]);
    }

    public function children(Request $request) {
        return response()->json(
            ChildModel::with(['program', 'health', 'parent'])->orderBy('child_name')->get()
        );
    }

    public function activities(Request $request) {
        $validated = $request->validate([
            'child_code' => ['nullable', 'string'],
            'date' => ['nullable', 'date'],
        ]);

        return response()->json(ActivityModel::with('child')
            ->when($validated['child_code'] ?? null, fn ($query, $value) => $query->where('child_code', $value))
            ->when($validated['date'] ?? null, fn ($query, $value) => $query->whereDate('activity_date', $value))
            ->latest('activity_date')->latest('start_time')->get());
    }

    public function storeActivity(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:100'],
            'activity_date' => ['required', 'date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
            'photo' => ['nullable', 'string'],
        ]);

        return response()->json(ActivityModel::create($validated)->load('child'), 201);
    }

    public function updateActivity(Request $request, ActivityModel $activity) {
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:150'],
            'category' => ['sometimes', 'string', 'max:100'],
            'activity_date' => ['sometimes', 'date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'status' => ['sometimes', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
            'photo' => ['nullable', 'string'],
        ]);

        $activity->update($validated);
        return response()->json($activity->load('child'));
    }

    public function foodRecords(Request $request) {
        $validated = $request->validate([
            'child_code' => ['nullable', 'string'],
            'date' => ['nullable', 'date'],
            'category' => ['nullable', 'in:makan,snack,susu'],
        ]);

        return response()->json(FoodRecordModel::with('child')
            ->when($validated['child_code'] ?? null, fn ($query, $value) => $query->where('child_code', $value))
            ->when($validated['date'] ?? null, fn ($query, $value) => $query->whereDate('record_date', $value))
            ->when($validated['category'] ?? null, fn ($query, $value) => $query->where('category', $value))
            ->latest('record_date')->get());
    }

    public function storeFoodRecord(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
            'record_date' => ['required', 'date'],
            'category' => ['required', 'in:makan,snack,susu'],
            'menu' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
            'photo' => ['nullable', 'string'],
        ]);

        $record = FoodRecordModel::updateOrCreate(
            [
                'child_code' => $validated['child_code'],
                'record_date' => $validated['record_date'],
                'category' => $validated['category'],
            ],
            $validated,
        );

        return response()->json($record->load('child'), 200);
    }

    public function memorizations(Request $request) {
        $validated = $request->validate(['child_code' => ['nullable', 'string']]);

        return response()->json(MemorizationModel::with('child')
            ->when($validated['child_code'] ?? null, fn ($query, $value) => $query->where('child_code', $value))
            ->latest('recorded_date')->get());
    }

    public function storeMemorization(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
            'surah' => ['required', 'string', 'max:100'],
            'total_verses' => ['nullable', 'integer', 'min:0'],
            'memorized_verses' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', 'string', 'max:50'],
            'recorded_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        return response()->json(MemorizationModel::create($validated)->load('child'), 201);
    }

    public function updateMemorization(Request $request, MemorizationModel $memorization) {
        $validated = $request->validate([
            'memorized_verses' => ['required', 'integer', 'min:0'],
        ]);

        if ($validated['memorized_verses'] > (int) $memorization->total_verses) {
            return response()->json(['message' => 'Jumlah ayat tidak boleh melebihi total ayat surat.'], 422);
        }

        $memorization->update([
            'memorized_verses' => $validated['memorized_verses'],
            'status' => $validated['memorized_verses'] === (int) $memorization->total_verses ? 'selesai' : 'progress',
        ]);

        return response()->json($memorization->load('child'));
    }
    public function health(Request $request, ChildModel $child) {
        return response()->json([
            'profile' => $child->health,
            'latest_record' => $child->healthRecords()
                ->latest('record_date')->first(),
        ]);
    }

    public function saveHealth(Request $request, ChildModel $child) {
        $validated = $request->validate([
            'blood_type' => ['nullable', 'string', 'max:10'],
            'food_allergies' => ['nullable', 'string'],
            'drug_allergies' => ['nullable', 'string'],
            'disease_history' => ['nullable', 'string'],
            'doctor_note' => ['nullable', 'string'],
            'record_date' => ['required', 'date'],
            'condition' => ['nullable', 'string', 'max:100'],
            'bowel_movement' => ['nullable', 'string', 'max:100'],
            'urination' => ['nullable', 'string', 'max:100'],
            'medication' => ['nullable', 'string', 'max:150'],
            'medication_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string'],
        ]);

        $profile = DB::transaction(function () use ($child, $validated, $request) {
            $profile = HealthModel::updateOrCreate(
                ['child_code' => $child->child_code],
                collect($validated)->only([
                    'blood_type', 'food_allergies', 'drug_allergies', 'disease_history', 'doctor_note'
                ])->toArray()
            );

            HealthRecordModel::updateOrCreate(
                ['child_code' => $child->child_code, 'record_date' => $validated['record_date']],
                collect($validated)->only([
                    'condition', 'bowel_movement', 'urination', 'medication', 'medication_time', 'notes'
                ])->merge([
                    'recorded_by_employee_code' => $request->user()->employee_code,
                ])->toArray()
            );

            return $profile;
        });

        return response()->json(['message' => 'Data kesehatan berhasil disimpan.', 'profile' => $profile]);
    }

    public function healthRecords(Request $request) {
        return response()->json(HealthRecordModel::with('child')
            ->when($request->filled('date'), fn ($query) => $query->whereDate('record_date', $request->date))
            ->latest('record_date')->get());
    }
}


