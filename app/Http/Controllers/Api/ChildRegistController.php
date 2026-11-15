<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\ChildModel;
use App\Services\GeneratorCode; 

class ChildRegistController extends Controller {
    public function register_child(Request $request) {
        $registeredChildren = ChildModel::where(
            'parent_code',
            $request->user()->parent_code
        )->count();

        if ($registeredChildren >= 5) {
            return response()->json([
                'message' => 'Orang tua sudah mencapai batas maksimum lima anak.',
            ], 422);
        }

        $validated = $request->validate([
            'child' => ['required', 'array'],
            'child.child_name' => [
                'required',
                'string',
                'unique:child,child_name'
            ],
            'child.gender' => [
                'required',
                'string',
                'in:laki-laki,perempuan'
            ],
            'child.born_date' => [
                'required',
                'date'
            ],
            'child.birth_certificate' => [
                'required',
                'file',
                'max:10240'
            ],
            'child.family_card' => [
                'required',
                'file',
                'max:10240'
            ],
            'child.photo' => [
                'required',
                'image',
                'max:2048',
                'mimes:jpg,jpeg,png'
            ],
            'child.sleep_time' => [
                'required',
                'date_format:H:i'
            ],
            'child.how_to_calm_children' => [
                'required',
                'string'
            ],
            'child.unique_habits' => [
                'nullable',
                'string'
            ],
            'health' => ['required', 'array'],
            'health.blood_type' => [
                'nullable',
                'string'
            ],
            'health.food_allergies' => [
                'nullable',
                'string'
            ],
            'health.drug_allergies' => [
                'nullable',
                'string'
            ],
            'health.disease_history' => [
                'nullable',
                'string'
            ],
            'health.doctor_note' => [
                'nullable',
                'file',
                'max:10240'
            ],
            'pickup' => ['required', 'array'],
            'pickup.name' => [
                'required',
                'string'
            ],
            'pickup.relationship' => [
                'required',
                'string'
            ],
            'pickup.phone' => [
                'required',
                'string'
            ],
            'pickup.photo' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png',
                'max:2048'
            ],
            'program' => ['required', 'array'],
            'program.start_date' => [
                'required',
                'date'
            ],
            'program.day_care' => [
                'required',
                'string'
            ],
            'program.program_type' => [
                'required',
                'string',
                'in:harian,bulanan'
            ]
        ]);

        $child = DB::transaction(function() use ($validated, $request) {
            $generator = new GeneratorCode();

            $parentCode =  $request->user()->parent_code;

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
            $pickupData['photo'] = $request->file('pickup.photo')->store('photo/pickup', 'public');
            $child->pickup()->create($pickupData);

            $programData = $validated['program'];
            $programData['program_code'] = $generator->generateCode('program_code_seq', 'PGM');
            $programData['child_code'] = $childData['child_code'];
            $child->program()->create($programData);

            return $child;
        });

        return response('', 201);
    }
}
