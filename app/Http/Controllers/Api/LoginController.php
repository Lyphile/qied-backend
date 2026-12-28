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

        if ($account?->security_locked_until?->isFuture()) {
            return response()->json([
                'message' => 'Pemulihan akun dikunci sementara. Coba lagi nanti.',
            ], 429);
        }

        if(!$account || !Hash::check($request->password, $account->password)) {
            if ($account !== null) {
                $account->increment('security_failed_attempts');
                $account->refresh();

                if ($account->security_failed_attempts >= 3 &&
                    filled($account->security_question)) {
                    return response()->json([
                        'message' => 'Batas percobaan login tercapai.',
                        'requires_security_question' => true,
                        'security_question' => $account->security_question,
                    ], 429);
                }
            }

            return response()->json([
                'message' => 'Email atau password salah.'
            ], 401);
        }

        $account->forceFill([
            'security_failed_attempts' => 0,
            'security_answer_attempts' => 0,
            'security_locked_until' => null,
        ])->save();

        $token = $account->createToken('parent-daycare')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil',
            'token' => $token
        ], 200);
    }

    public function recoverWithSecurityQuestion(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'answer' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $account = ParentModel::where('email', $validated['email'])->first();
        if ($account === null || $account->security_question === null ||
            $account->security_answer === null) {
            return response()->json(['message' => 'Pemulihan akun tidak tersedia.'], 422);
        }

        if ($account->security_locked_until?->isFuture()) {
            return response()->json([
                'message' => 'Pemulihan akun dikunci sementara. Coba lagi nanti.',
            ], 429);
        }

        if (!Hash::check(strtolower(trim($validated['answer'])), $account->security_answer)) {
            $account->increment('security_answer_attempts');
            $account->refresh();

            if ($account->security_answer_attempts >= 3) {
                $account->update(['security_locked_until' => now()->addMinutes(15)]);
                return response()->json([
                    'message' => 'Jawaban salah 3 kali. Pemulihan akun dikunci selama 15 menit.',
                ], 429);
            }

            return response()->json([
                'message' => 'Jawaban pertanyaan keamanan salah.',
                'remaining_attempts' => 3 - $account->security_answer_attempts,
            ], 422);
        }

        $account->forceFill([
            'password' => $validated['password'],
            'security_failed_attempts' => 0,
            'security_answer_attempts' => 0,
            'security_locked_until' => null,
        ])->save();

        return response()->json([
            'message' => 'Password berhasil diatur ulang. Silakan login kembali.',
        ]);
    }
}
