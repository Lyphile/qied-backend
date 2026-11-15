<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ParentModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller {
    public function login(Request $request) {
        $request->validate([
            'email' => [
                'required',
                'email',
                'max:255'
            ],
            'password' => [
                'required',
                'string'
            ]
        ]);

        $account = ParentModel::where('email', $request->email)->first();

        if(!$account || !Hash::check($request->password, $account->password)) {
            return response()->json([
                'message' => 'Email atau password salah.'
            ], 401);
        }

        $token = $account->createToken('parent-daycare')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil',
            'token' => $token
        ], 200);
    }
}