<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChildModel;
use App\Models\PickupModel;
use App\Services\EmployeeNotificationService;
use App\Services\GeneratorCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChildRegistController extends Controller
{
    public function register_child(Request $request)
    {
        $registeredChildren = ChildModel::where(
            'parent_code',
            $request->user()->parent_code
        )->count();

        if ($registeredChildren >= 5) {
            return response()->json([
                'message' => 'Orang tua sudah mencapai batas maksimum lima anak.',
            ], 422);
        }

        $pickupPhotoRules = ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'];
        if (
            ($request->input('pickup.relationship') ?? '') !== 'Ojek Online'
            && ! $request->filled('pickup.previous_pickup_code')
        ) {
            $pickupPhotoRules[0] = 'required';
        }

        $validated = $request->validate([
            'child' => ['required', 'array'],
            'child.child_name' => [
                'required',
                'string',
                'unique:child,child_name',
            ],
            'child.gender' => [
                'required',
                'string',
                'in:laki-laki,perempuan',
            ],
            'child.born_date' => [
                'required',
                'date',
            ],
            'child.birth_certificate' => [
                'required',
                'file',
                'mimes:pdf',
                'max:10240',
            ],
            'child.family_card' => [
                'required',
                'file',
                'mimes:pdf',
                'max:10240',
            ],
            'child.photo' => [
                'required',
                'image',
                'max:5120',
                'mimes:jpg,jpeg,png',
            ],
            'child.sleep_time' => [
                'required',
                'date_format:H:i',
            ],
            'child.how_to_calm_children' => [
                'required',
                'string',
            ],
            'child.unique_habits' => [
                'nullable',
                'string',
            ],
            'health' => ['required', 'array'],
            'health.blood_type' => [
                'nullable',
                'string',
            ],
            'health.food_allergies' => [
                'nullable',
                'string',
            ],
            'health.drug_allergies' => [
                'nullable',
                'string',
            ],
            'health.disease_history' => [
                'nullable',
                'string',
            ],
            'health.doctor_note' => [
                'nullable',
                'file',
                'mimes:pdf',
                'max:10240',
            ],
            'pickup' => ['required', 'array'],
            'pickup.name' => [
                'required',
                'string',
            ],
            'pickup.relationship' => [
                'required',
                'string',
            ],
            'pickup.phone' => [
                'required',
                'string',
            ],
            'pickup.photo' => $pickupPhotoRules,
            'pickup.previous_pickup_code' => ['nullable', 'string'],
            'program' => ['required', 'array'],
            'program.start_date' => [
                'required',
                'date',
            ],
            'program.day_care' => [
                'required',
                'string',
            ],
            'program.program_type' => [
                'required',
                'string',
                'in:harian,bulanan',
            ],
        ], [
            'child.child_name.unique' => 'Nama anak sudah pernah terdaftar.',
        ]);

        $previousPickup = null;
        if (! empty($validated['pickup']['previous_pickup_code'])) {
            $previousPickup = PickupModel::where(
                'pickup_code',
                $validated['pickup']['previous_pickup_code'],
            )
                ->whereHas('child', fn ($query) => $query->where(
                    'parent_code',
                    $request->user()->parent_code,
                ))
                ->firstOrFail();
        }

        $child = DB::transaction(function () use ($validated, $request, $previousPickup) {
            $generator = new GeneratorCode;

            $parentCode = $request->user()->parent_code;

            $childData = $validated['child'];
            $childData['child_code'] = $generator->generateCode('child_code_seq', 'CHD');
            $childData['parent_code'] = $parentCode;
            $childData['photo'] = $request->file('child.photo')->store('photos/children', 'public');
            $childData['birth_certificate'] = $request->file('child.birth_certificate')->store('document/birth_certificate', 'public');
            $childData['family_card'] = $request->file('child.family_card')->store('document/family_card', 'public');

            $child = ChildModel::create($childData);

            $healthData = $validated['health'];
            $healthData['health_code'] = $generator->generateCode('health_code_seq', 'HLT');
            $healthData['child_code'] = $childData['child_code'];
            if ($request->hasFile('health.doctor_note')) {
                $healthData['doctor_note'] = $request->file('health.doctor_note')->store('document/doctor_note', 'public');
            }
            $child->health()->create($healthData);

            $pickupData = $validated['pickup'];
            $pickupData['pickup_code'] = $generator->generateCode('pickup_code_seq', 'PKU');
            $pickupData['child_code'] = $childData['child_code'];
            unset($pickupData['previous_pickup_code']);
            if ($previousPickup !== null) {
                $pickupData['name'] = $previousPickup->name;
                $pickupData['relationship'] = $previousPickup->relationship;
                $pickupData['phone'] = $previousPickup->phone;
                $pickupData['photo'] = $previousPickup->photo;
            } else {
                $pickupData['photo'] = $request->hasFile('pickup.photo')
                    ? $request->file('pickup.photo')->store('photo/pickup', 'public')
                    : '';
            }
            $child->pickup()->create($pickupData);

            $programData = $validated['program'];
            $programData['program_code'] = $generator->generateCode('program_code_seq', 'PGM');
            $programData['child_code'] = $childData['child_code'];
            $child->program()->create($programData);

            return $child;
        });

        EmployeeNotificationService::notifyRole(
            'activity',
            'Anak Baru Terdaftar',
            ($child->child_name ?? 'Anak baru').' telah terdaftar di aplikasi.',
            'child_registered',
        );

        return response('', 201);
    }
}
