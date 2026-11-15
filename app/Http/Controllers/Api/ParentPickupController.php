<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChildModel;
use App\Models\PickupModel;
use App\Models\PickupRecordModel;
use App\Services\GeneratorCode;
use Illuminate\Http\Request;

class ParentPickupController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['nullable', 'string'],
            'date' => ['nullable', 'date'],
        ]);

        $parentCode = $request->user()->parent_code;
        $date = $validated['date'] ?? today()->toDateString();

        $childCodes = ChildModel::where('parent_code', $parentCode)
            ->when($validated['child_code'] ?? null, fn ($query, $code) => $query->where('child_code', $code))
            ->pluck('child_code');

        $pickups = PickupModel::whereIn('child_code', $childCodes)
            ->with('child')
            ->latest()
            ->get();

        $records = PickupRecordModel::whereDate('pickup_date', $date)
            ->whereIn('pickup_code', $pickups->pluck('pickup_code'))
            ->get()
            ->keyBy('pickup_code');

        return response()->json($pickups->map(function ($pickup) use ($records, $date) {
            $record = $records->get($pickup->pickup_code);

            return [
                'pickup_code' => $pickup->pickup_code,
                'child_code' => $pickup->child_code,
                'child' => $pickup->child,
                'name' => $pickup->name,
                'relationship' => $pickup->relationship,
                'phone' => $pickup->phone,
                'photo' => $pickup->photo,
                'is_history' => $pickup->is_history,
                'created_at' => $pickup->created_at,
                'pickup_date' => $date,
                'status' => $record?->status ?? 'pending',
                'picked_up_at' => $record?->picked_up_at,
            ];
        }));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['required', 'string'],
            'name' => ['required', 'string', 'max:100'],
            'relationship' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:20'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $child = ChildModel::where('parent_code', $request->user()->parent_code)
            ->where('child_code', $validated['child_code'])
            ->firstOrFail();

        $pickupCode = (new GeneratorCode())->generateCode('pickup_code_seq', 'PKP');
        $photo = $request->hasFile('photo')
            ? $request->file('photo')->store('photos/pickup', 'public')
            : '';

        $pickup = PickupModel::create([
            'pickup_code' => $pickupCode,
            'child_code' => $child->child_code,
            'name' => $validated['name'],
            'relationship' => $validated['relationship'],
            'phone' => $validated['phone'],
            'photo' => $photo,
            'is_history' => true,
        ]);

        $this->keepLatestHistory($child->child_code);

        return response()->json($this->formatPickup($pickup), 201);
    }

    public function request(Request $request, PickupModel $pickup)
    {
        $this->ensureOwnership($request, $pickup);

        $alreadyRequested = PickupRecordModel::where(
            'child_code',
            $pickup->child_code
        )
            ->whereDate('pickup_date', today())
            ->exists();

        if ($alreadyRequested) {
            return response()->json([
                'message' => 'Penjemputan untuk anak ini sudah diajukan hari ini.',
            ], 409);
        }

        $record = $this->createTodayRecord($pickup);
        $this->keepLatestPickupRecords($pickup->child_code);

        return response()->json($this->formatPickup($pickup, $record));
    }

    public function history(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['nullable', 'string'],
        ]);

        $childCodes = ChildModel::where(
            'parent_code',
            $request->user()->parent_code
        )
            ->when(
                $validated['child_code'] ?? null,
                fn ($query, $code) => $query->where('child_code', $code)
            )
            ->pluck('child_code');

        $records = PickupRecordModel::with(['pickup', 'child'])
            ->whereIn('child_code', $childCodes)
            ->latest('pickup_date')
            ->latest('id')
            ->limit(3)
            ->get();

        return response()->json($records->map(function ($record) {
            return [
                'record_id' => $record->id,
                'pickup_code' => $record->pickup_code,
                'child_code' => $record->child_code,
                'child_name' => $record->child?->child_name,
                'name' => $record->pickup?->name,
                'relationship' => $record->pickup?->relationship,
                'phone' => $record->pickup?->phone,
                'photo' => $record->pickup?->photo,
                'pickup_date' => $record->pickup_date?->format('Y-m-d'),
                'status' => $record->status,
                'picked_up_at' => $record->picked_up_at,
            ];
        }));
    }

    public function applyToAll(Request $request, PickupModel $pickup)
    {
        $this->ensureOwnership($request, $pickup);

        $children = ChildModel::where(
            'parent_code',
            $request->user()->parent_code
        )->get()->filter(function ($child) {
            return !PickupRecordModel::where('child_code', $child->child_code)
                ->whereDate('pickup_date', today())
                ->exists();
        });
        $pickups = [];

        foreach ($children as $child) {
            $target = PickupModel::where('child_code', $child->child_code)
                ->where('name', $pickup->name)
                ->where('relationship', $pickup->relationship)
                ->where('phone', $pickup->phone)
                ->where('is_history', $pickup->is_history)
                ->latest('created_at')
                ->first();

            if (!$target) {
                $target = PickupModel::create([
                    'pickup_code' => (new GeneratorCode())
                        ->generateCode('pickup_code_seq', 'PKP'),
                    'child_code' => $child->child_code,
                    'name' => $pickup->name,
                    'relationship' => $pickup->relationship,
                    'phone' => $pickup->phone,
                    'photo' => $pickup->photo,
                    'is_history' => $pickup->is_history,
                ]);
            }

            $pickups[] = $this->formatPickup($target);
        }

        return response()->json([
            'message' => 'Penjemput berhasil digunakan untuk semua anak.',
            'pickups' => $pickups,
        ]);
    }

    private function createTodayRecord(PickupModel $pickup): PickupRecordModel
    {
        return PickupRecordModel::updateOrCreate(
            [
                'pickup_code' => $pickup->pickup_code,
                'pickup_date' => today()->toDateString(),
            ],
            [
                'child_code' => $pickup->child_code,
                'status' => 'pending',
                'picked_up_at' => null,
                'verified_by_employee_code' => null,
            ]
        );
    }

    private function ensureOwnership(Request $request, PickupModel $pickup): void
    {
        abort_unless(
            $pickup->child()->where('parent_code', $request->user()->parent_code)->exists(),
            404,
            'Data penjemput tidak ditemukan.'
        );
    }

    private function keepLatestHistory(string $childCode): void
    {
        PickupModel::where('child_code', $childCode)
            ->where('is_history', true)
            ->latest('created_at')
            ->skip(2)
            ->get()
            ->each
            ->delete();
    }

    private function keepLatestPickupRecords(string $childCode): void
    {
        PickupRecordModel::where('child_code', $childCode)
            ->latest('pickup_date')
            ->latest('id')
            ->skip(3)
            ->get()
            ->each
            ->delete();
    }

    private function formatPickup(
        PickupModel $pickup,
        ?PickupRecordModel $record = null
    ): array
    {
        return [
            'pickup_code' => $pickup->pickup_code,
            'child_code' => $pickup->child_code,
            'name' => $pickup->name,
            'relationship' => $pickup->relationship,
            'phone' => $pickup->phone,
            'photo' => $pickup->photo,
            'is_history' => $pickup->is_history,
            'created_at' => $pickup->created_at,
            'pickup_date' => $record?->pickup_date?->format('Y-m-d'),
            'status' => $record?->status,
            'picked_up_at' => $record?->picked_up_at,
        ];
    }
}
