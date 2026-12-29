<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetOtpMail;
use App\Models\ParentModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    private const OTP_LIFETIME_MINUTES = 10;

    private const RESET_TOKEN_LIFETIME_MINUTES = 15;

    private const MAX_OTP_ATTEMPTS = 5;

    public function sendCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $rateLimitKey = 'password-reset-otp:'.hash('sha256', $email);

        if (RateLimiter::tooManyAttempts($rateLimitKey, 1)) {
            return response()->json([
                'message' => 'Tunggu sebentar sebelum meminta kode baru.',
            ], 429);
        }

        RateLimiter::hit($rateLimitKey, 60);

        $parent = ParentModel::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if ($parent !== null) {
            $code = (string) random_int(100000, 999999);
            $now = now();

            DB::transaction(function () use ($email, $code, $now, $parent): void {
                DB::table('parent_password_reset_codes')->updateOrInsert(
                    ['email' => $email],
                    [
                        'code_hash' => Hash::make($code),
                        'attempts' => 0,
                        'expires_at' => $now->copy()->addMinutes(self::OTP_LIFETIME_MINUTES),
                        'reset_token_hash' => null,
                        'reset_token_expires_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                );

                Mail::to($parent->email)->send(new PasswordResetOtpMail($code));
            });
        }

        return response()->json([
            'message' => 'Jika email terdaftar, kode OTP akan dikirim ke alamat tersebut.',
        ]);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'digits:6'],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        return DB::transaction(function () use ($email, $validated): JsonResponse {
            $record = DB::table('parent_password_reset_codes')
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if (
                $record === null
                || $record->code_hash === null
                || $record->expires_at === null
                || now()->greaterThanOrEqualTo($record->expires_at)
                || $record->attempts >= self::MAX_OTP_ATTEMPTS
            ) {
                return $this->invalidCodeResponse();
            }

            if (! Hash::check($validated['code'], $record->code_hash)) {
                DB::table('parent_password_reset_codes')
                    ->where('email', $email)
                    ->increment('attempts');

                return $this->invalidCodeResponse();
            }

            $resetToken = Str::random(64);

            DB::table('parent_password_reset_codes')
                ->where('email', $email)
                ->update([
                    'code_hash' => null,
                    'attempts' => 0,
                    'expires_at' => null,
                    'reset_token_hash' => Hash::make($resetToken),
                    'reset_token_expires_at' => now()->addMinutes(self::RESET_TOKEN_LIFETIME_MINUTES),
                    'updated_at' => now(),
                ]);

            return response()->json([
                'message' => 'Kode OTP berhasil diverifikasi.',
                'reset_token' => $resetToken,
            ]);
        });
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'reset_token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $updated = DB::transaction(function () use ($email, $validated): bool {
            $record = DB::table('parent_password_reset_codes')
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if (
                $record === null
                || $record->reset_token_hash === null
                || $record->reset_token_expires_at === null
                || now()->greaterThanOrEqualTo($record->reset_token_expires_at)
                || ! Hash::check($validated['reset_token'], $record->reset_token_hash)
            ) {
                return false;
            }

            $parent = ParentModel::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            if ($parent === null) {
                return false;
            }

            $parent->password = $validated['password'];
            $parent->save();

            DB::table('parent_password_reset_codes')
                ->where('email', $email)
                ->delete();

            return true;
        });

        if (! $updated) {
            return response()->json([
                'message' => 'Verifikasi kedaluwarsa atau tidak valid. Minta kode OTP baru.',
            ], 422);
        }

        return response()->json([
            'message' => 'Password berhasil diubah. Silakan masuk dengan password baru.',
        ]);
    }

    private function invalidCodeResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Kode OTP tidak valid atau telah kedaluwarsa.',
        ], 422);
    }
}
