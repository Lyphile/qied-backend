<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ParentModel;
use App\Services\GeneratorCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class RegistController extends Controller
{
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:parent,email',
            ],
            'phone' => [
                'required',
                'string',
                'max:20',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:255',
                'confirmed',
            ],
        ]);

        $generator = new GeneratorCode;
        $parent_code = $generator->generateCode('parent_code_seq', 'PRT');

        $account = ParentModel::create([
            'parent_code' => $parent_code,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'relationship' => 'N/A',
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json([
            'message' => 'Mengalihkan Anda, tunggu beberapa saat...',
        ], 201);
    }
}
