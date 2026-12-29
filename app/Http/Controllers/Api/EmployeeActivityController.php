<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityModel;
use App\Models\ChildModel;
use App\Models\FoodRecordModel;
use App\Models\HealthModel;
use App\Models\HealthRecordModel;
use App\Models\HealthMedicationModel;
use App\Models\MemorizationModel;
use App\Models\IslamicProgressModel;
use App\Models\DocumentationModel;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\ParentNotificationService;

class EmployeeActivityController extends Controller {
    private function purgePreviousHealthRecords(): void
    {
        $today = now('Asia/Jakarta')->toDateString();
        HealthRecordModel::whereDate('record_date', '<', $today)->delete();
        HealthMedicationModel::whereDate('record_date', '<', $today)->delete();
    }
    private function purgeExpiredSchedules(): void
    {
        ActivityModel::where('category', 'Kegiatan')
            ->whereDate('activity_date', '<', today()->toDateString())
            ->delete();
    }

    private function purgeExpiredDocumentations(): void
    {
        $expired = DocumentationModel::whereDate('activity_date', '<', today()->toDateString())->get();

        foreach ($expired as $documentation) {
            if ($documentation->photo) {
                Storage::disk('public')->delete($documentation->photo);
            }
        }

        DocumentationModel::whereIn('id', $expired->modelKeys())->delete();
    }
    public function storeDocumentation(Request $request) {
        $this->purgeExpiredDocumentations();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'category' => ['required', 'in:Makan Siang,Susu,Snack,Fun Learning'],
            'photo' => ['required', 'image', 'max:5120'],
        ]);

        $validated['photo'] = $request->file('photo')->store('documentation', 'public');
        $validated['activity_date'] = now()->toDateString();

        $documentation = DocumentationModel::create($validated);
        ParentNotificationService::general(
            'Dokumentasi baru terbuat',
            'Silakan lihat foto dan momen kegiatan anak.',
            'documentation',
        );

        return response()->json($documentation, 201);
    }

    public function storeSchedule(Request $request) {
        $this->purgeExpiredSchedules();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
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

        ParentNotificationService::general(
            'Pegawai menambahkan jadwal kegiatan',
            'Silakan periksa detail kegiatan yang telah dibuat.',
            'schedule',
        );

        return response()->json(['created' => $records->count()], 201);
    }

    public function updateSchedule(Request $request, ActivityModel $activity) {
        $this->purgeExpiredSchedules();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'activity_date' => ['required', 'date'],
        ]);

        $oldTitle = $activity->title;
        $oldDate = $activity->activity_date?->toDateString();
        $oldNotes = $activity->notes;

        ActivityModel::where('category', 'Kegiatan')
            ->where('title', $oldTitle)
            ->whereDate('activity_date', $oldDate)
            ->where('notes', $oldNotes)
            ->update([
                'title' => $validated['title'],
                'notes' => $validated['description'],
                'activity_date' => $validated['activity_date'],
            ]);

        return response()->json(['updated' => true]);
    }

    public function deleteSchedule(ActivityModel $activity) {
        $this->purgeExpiredSchedules();

        abort_unless($activity->category === 'Kegiatan', 404);

        ActivityModel::where('category', 'Kegiatan')
            ->where('title', $activity->title)
            ->whereDate('activity_date', $activity->activity_date?->toDateString())
            ->where('notes', $activity->notes)
            ->delete();

        return response()->json(['deleted' => true]);
    }

    public function dashboard() {
        $today = now('Asia/Jakarta')->toDateString();

        return response()->json([
            'total_children' => ChildModel::count(),
            'activities_today' => ActivityModel::whereDate('activity_date', $today)->count(),
            'food_records_today' => FoodRecordModel::whereDate('record_date', $today)->count(),
            'health_records_today' => HealthRecordModel::whereDate('record_date', $today)->count(),
            'health_children' => HealthRecordModel::whereDate('record_date', $today)
                ->whereNotNull('condition')
                ->where('condition', '<>', '')
                ->whereNotNull('bowel_movement')
                ->where('bowel_movement', '<>', '')
                ->whereNotNull('urination')
                ->where('urination', '<>', '')
                ->distinct('child_code')
                ->count('child_code'),
            'memorization_records' => MemorizationModel::count(),
            'memorization_active_children' => ChildModel::whereIn(
                'child_code',
                IslamicProgressModel::query()
                    ->select('child_code')
                    ->whereIn('category', ['ngaji', 'hafalan', 'praktik'])
                    ->where(function ($query) {
                        $query->whereNull('progress')
                            ->orWhere('progress', '<>', 'Selesai');
                    }),
            )->count(),
            'latest_updates' => ActivityModel::with('child')->whereDate('activity_date', $today)->latest()->limit(5)->get(),
            'latest_food_records' => FoodRecordModel::with('child')->whereDate('record_date', $today)->latest()->limit(5)->get(),
            'latest_health_records' => HealthRecordModel::with('child')->whereDate('record_date', $today)->latest()->limit(5)->get(),
            'latest_memorizations' => MemorizationModel::with('child')->whereDate('recorded_date', $today)->latest()->limit(5)->get(),
            'latest_islamic_progress' => IslamicProgressModel::with('child')->whereDate('created_at', $today)->latest()->limit(5)->get(),
        ]);
    }

    public function documentations() {
        $this->purgeExpiredDocumentations();

        return response()->json(DocumentationModel::latest('created_at')->get());
    }

    public function updateDocumentation(Request $request, DocumentationModel $documentation) {
        $this->purgeExpiredDocumentations();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:5000'],
            'category' => ['required', 'in:Makan Siang,Susu,Snack,Fun Learning'],
            'photo' => ['nullable', 'image', 'max:5120'],
        ]);

        if ($request->hasFile('photo')) {
            if ($documentation->photo) Storage::disk('public')->delete($documentation->photo);
            $validated['photo'] = $request->file('photo')->store('documentation', 'public');
        }

        $documentation->update($validated);
        return response()->json($documentation->fresh());
    }

    public function deleteDocumentation(DocumentationModel $documentation) {
        $this->purgeExpiredDocumentations();

        if ($documentation->photo) {
            Storage::disk('public')->delete($documentation->photo);
        }

        $documentation->delete();

        return response()->json(['deleted' => true]);
    }

    public function children(Request $request) {
        return response()->json(
            ChildModel::with(['program', 'health', 'parent', 'pickup'])->orderBy('child_name')->get()
        );
    }

    public function activities(Request $request) {
        $this->purgeExpiredSchedules();

        $validated = $request->validate([
            'child_code' => ['nullable', 'string', 'max:255'],
            'date' => ['nullable', 'date'],
        ]);

        return response()->json(ActivityModel::with('child')
            ->when($validated['child_code'] ?? null, fn ($query, $value) => $query->where('child_code', $value))
            ->when($validated['date'] ?? null, fn ($query, $value) => $query->whereDate('activity_date', $value))
            ->latest('activity_date')->latest('start_time')->get());
    }

    public function schedules() {
        $this->purgeExpiredSchedules();

        $schedules = ActivityModel::where('category', 'Kegiatan')
            ->latest('activity_date')
            ->latest('created_at')
            ->get();

        return response()->json(
            $schedules->unique(fn ($schedule) => implode('|', [
                $schedule->title,
                $schedule->activity_date?->toDateString(),
                $schedule->notes,
            ]))->values()
        );
    }

    public function storeActivity(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'max:255', 'exists:child,child_code'],
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:100'],
            'activity_date' => ['required', 'date'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'photo' => ['nullable', 'string', 'max:255'],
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
            'notes' => ['nullable', 'string', 'max:5000'],
            'photo' => ['nullable', 'string', 'max:255'],
        ]);

        $activity->update($validated);
        return response()->json($activity->load('child'));
    }

    private function purgePreviousFoodRecords(): void
    {
        FoodRecordModel::whereDate('record_date', '<', today()->toDateString())->delete();
    }

    public function foodRecords(Request $request) {
        $this->purgePreviousFoodRecords();

        $validated = $request->validate([
            'child_code' => ['nullable', 'string', 'max:255'],
            'date' => ['nullable', 'date'],
            'category' => ['nullable', 'in:makan,snack,susu'],
        ]);

        return response()->json(FoodRecordModel::with('child')
            ->when($validated['child_code'] ?? null, fn ($query, $value) => $query->where('child_code', $value))
            ->when($validated['date'] ?? null, fn ($query, $value) => $query->whereDate('record_date', $value))
            ->when($validated['category'] ?? null, fn ($query, $value) => $query->where('category', $value))
            ->latest('record_date')->latest('id')->get());
    }

    public function storeFoodRecord(Request $request) {
        $this->purgePreviousFoodRecords();

        $validated = $request->validate([
            'child_code' => ['required', 'string', 'max:255', 'exists:child,child_code'],
            'record_date' => ['required', 'date'],
            'category' => ['required', 'in:makan,snack,susu'],
            'menu' => ['nullable', 'string', 'max:150'],
            'vegetable' => ['nullable', 'string', 'max:150'],
            'rice' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'string', 'max:255'],
        ]);

        $record = $validated['category'] === 'snack'
            ? FoodRecordModel::create($validated)
            : FoodRecordModel::updateOrCreate(
                [
                    'child_code' => $validated['child_code'],
                    'record_date' => $validated['record_date'],
                    'category' => $validated['category'],
                ],
                $validated,
            );

        $foodNotification = match ($validated['category']) {
            'makan' => ['Jadwal makan siang telah dibuat', 'Silakan periksa detail jadwal yang tersedia.'],
            'snack' => ['Jadwal snack telah dibuat', 'Silakan periksa detail jadwal untuk mengetahui waktu pemberiannya.'],
            default => ['Jadwal minum susu telah dibuat', 'Silakan periksa detail jadwal yang telah ditentukan.'],
        };
        ParentNotificationService::general($foodNotification[0], $foodNotification[1], 'food');

        return response()->json($record->load('child'), 200);
    }

    public function updateFoodRecord(Request $request, FoodRecordModel $foodRecord) {
        $this->purgePreviousFoodRecords();

        $validated = $request->validate([
            'menu' => ['nullable', 'string', 'max:150'],
            'vegetable' => ['nullable', 'string', 'max:150'],
            'rice' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $foodRecord->update($validated);
        return response()->json($foodRecord->load('child'));
    }

    public function deleteFoodRecord(FoodRecordModel $foodRecord) {
        $this->purgePreviousFoodRecords();

        FoodRecordModel::where('category', $foodRecord->category)
            ->whereDate('record_date', $foodRecord->record_date?->toDateString())
            ->delete();

        return response()->json(['deleted' => true]);
    }

    public function memorizations(Request $request) {
        $validated = $request->validate([
            'child_code' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(MemorizationModel::with('child')
            ->when($validated['child_code'] ?? null, fn ($query, $value) => $query->where('child_code', $value))
            ->latest('recorded_date')->get());
    }

    public function storeMemorization(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'max:255', 'exists:child,child_code'],
            'surah' => ['required', 'string', 'max:100'],
            'total_verses' => ['nullable', 'integer', 'min:0'],
            'memorized_verses' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', 'string', 'max:50'],
            'recorded_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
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

    public function islamicProgress(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'max:255', 'exists:child,child_code'],
        ]);
        IslamicProgressModel::where('created_at', '<', now()->subMonth())->delete();
        return response()->json(IslamicProgressModel::where('child_code', $validated['child_code'])->latest()->get());
    }

    public function storeIslamicProgress(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'max:255', 'exists:child,child_code'],
            'category' => ['required', 'in:ngaji,hafalan,praktik'],
            'iqra' => ['nullable', 'string', 'max:20'],
            'verse' => ['nullable', 'integer', 'min:0'],
            'practice_type' => ['nullable', 'string', 'max:100'],
            'practice_name' => ['nullable', 'string', 'max:100'],
            'progress' => ['nullable', 'string', 'max:150'],
            'assessment' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        return response()->json(IslamicProgressModel::create($validated), 201);
    }

    public function updateIslamicProgress(Request $request, IslamicProgressModel $progress) {
        $validated = $request->validate([
            'iqra' => ['nullable', 'string', 'max:20'],
            'verse' => ['nullable', 'integer', 'min:0'],
            'practice_type' => ['nullable', 'string', 'max:100'],
            'practice_name' => ['nullable', 'string', 'max:100'],
            'progress' => ['nullable', 'string', 'max:150'],
            'assessment' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        if (\array_key_exists('progress', $validated)) {
            if ($validated['progress'] === 'Selesai') {
                $validated['completed_at'] = $progress->completed_at ?? now();
            } else {
                $validated['completed_at'] = null;
            }
        }
        $progress->update($validated);
        return response()->json($progress->fresh());
    }

    public function deleteIslamicProgress(IslamicProgressModel $progress) {
        $progress->delete();
        return response()->json(['deleted' => true]);
    }
    public function health(Request $request, ChildModel $child) {
        $this->purgePreviousHealthRecords();

        return response()->json([
            'profile' => $child->health,
            'latest_record' => $child->healthRecords()
                ->latest('record_date')->first(),
            'medication_records' => HealthMedicationModel::where('child_code', $child->child_code)
                ->whereDate('record_date', now('Asia/Jakarta')->toDateString())
                ->latest('medication_time')->get(),
        ]);
    }

    public function saveHealth(Request $request, ChildModel $child) {
        $this->purgePreviousHealthRecords();

        $validated = $request->validate([
            'blood_type' => ['nullable', 'string', 'max:10'],
            'food_allergies' => ['nullable', 'string', 'max:255'],
            'drug_allergies' => ['nullable', 'string', 'max:255'],
            'disease_history' => ['nullable', 'string', 'max:255'],
            'doctor_note' => ['nullable', 'string', 'max:255'],
            'record_date' => ['required', 'date'],
            'condition' => ['nullable', 'string', 'max:100'],
            'bowel_movement' => ['nullable', 'string', 'max:100'],
            'urination' => ['nullable', 'string', 'max:100'],
            'medication' => ['nullable', 'string', 'max:150'],
            'medication_amount' => ['nullable', 'string', 'max:100'],
            'medication_time' => ['nullable', 'date_format:H:i'],
            'sleep_start' => ['nullable', 'date_format:H:i'],
            'sleep_end' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (array_key_exists('medication', $validated) ||
            array_key_exists('medication_amount', $validated) ||
            array_key_exists('medication_time', $validated)) {
            $medication = HealthMedicationModel::create([
                'child_code' => $child->child_code,
                'record_date' => $validated['record_date'],
                'medication' => $validated['medication'] ?? null,
                'medication_amount' => $validated['medication_amount'] ?? null,
                'medication_time' => $validated['medication_time'] ?? null,
                'recorded_by_employee_code' => $request->user()->employee_code,
            ]);

            ParentNotificationService::personalOnce(
                $child,
                'Info kesehatan ' . ParentNotificationService::firstName($child->child_name) . ' diperbarui',
                'Silakan periksa untuk melihat informasi terbaru.',
                'health',
            );

            return response()->json([
                'message' => 'Pemberian obat berhasil disimpan.',
                'medication' => $medication,
            ]);
        }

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
                    'condition', 'bowel_movement', 'urination', 'sleep_start', 'sleep_end', 'notes'
                ])->merge([
                    'recorded_by_employee_code' => $request->user()->employee_code,
                ])->toArray()
            );

            return $profile;
        });

        ParentNotificationService::personalOnce(
            $child,
            'Info kesehatan ' . ParentNotificationService::firstName($child->child_name) . ' diperbarui',
            'Silakan periksa untuk melihat informasi terbaru.',
            'health',
        );

        return response()->json(['message' => 'Data kesehatan berhasil disimpan.', 'profile' => $profile]);
    }

    public function deleteHealthRecord(ChildModel $child) {
        $deleted = HealthRecordModel::where('child_code', $child->child_code)->delete();

        return response()->json(['deleted' => $deleted > 0]);
    }

    public function deleteHealthSleep(ChildModel $child) {
        $records = HealthRecordModel::where('child_code', $child->child_code)->get();

        if ($records->isEmpty()) {
            return response()->json(['deleted' => false]);
        }

        foreach ($records as $record) {
            $record->update(['sleep_start' => null, 'sleep_end' => null]);
            if (!$record->condition && !$record->bowel_movement && !$record->urination && !$record->notes) {
                $record->delete();
            }
        }

        return response()->json(['deleted' => true]);
    }

    public function healthRecords(Request $request) {
        $this->purgePreviousHealthRecords();
        $validated = $request->validate([
            'date' => ['nullable', 'date'],
        ]);

        return response()->json(HealthRecordModel::with('child')
            ->when($validated['date'] ?? null, fn ($query, $date) => $query->whereDate('record_date', $date))
            ->latest('record_date')->get());
    }

    public function updateHealthMedication(Request $request, HealthMedicationModel $medication) {
        $validated = $request->validate([
            'medication' => ['nullable', 'string', 'max:150'],
            'medication_amount' => ['nullable', 'string', 'max:100'],
            'medication_time' => ['nullable', 'date_format:H:i'],
        ]);

        $medication->update($validated);
        return response()->json($medication);
    }

    public function deleteHealthMedication(HealthMedicationModel $medication) {
        $medication->delete();
        return response()->json(['message' => 'Riwayat pemberian obat berhasil dihapus.']);
    }
}


