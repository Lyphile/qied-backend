<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ParentModel;
use App\Services\LoginThrottle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    public function login(Request $request, LoginThrottle $loginThrottle)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $ip = $request->ip() ?? 'unknown';

        $retryAfter = $loginThrottle->secondsRemaining('parent', $email, $ip);
        if ($retryAfter > 0) {
            return $this->lockedResponse($retryAfter);
        }

        $account = ParentModel::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if ($account?->security_locked_until?->isFuture()) {
            $retryAfter = max(
                1,
                $account->security_locked_until->getTimestamp() - now()->getTimestamp(),
            );

            return $this->lockedResponse(
                $retryAfter,
                'Pemulihan akun dikunci sementara. Coba lagi nanti.',
            );
        }

        $currentIpHash = $loginThrottle->hashIp($ip);
        $lastLoginIpHash = $account?->getAttribute('last_login_ip_hash');
        $ipDiffersFromLastLogin = $loginThrottle->ipDiffersFromLastLogin(
            \is_string($lastLoginIpHash) ? $lastLoginIpHash : null,
            $currentIpHash,
        );

        if ($account === null || ! Hash::check($validated['password'], $account->password)) {
            $retryAfter = $loginThrottle->recordFailedAttempt(
                'parent',
                $email,
                $ip,
                $ipDiffersFromLastLogin,
            );

            if ($retryAfter !== null) {
                return $this->lockedResponse($retryAfter);
            }

            return response()->json([
                'message' => 'Email atau password salah.',
            ], 401);
        }

        $loginThrottle->clear('parent', $email, $ip);
        $account->forceFill([
            'security_failed_attempts' => 0,
            'security_answer_attempts' => 0,
            'security_locked_until' => null,
            'last_login_ip_hash' => $currentIpHash,
        ])->save();

        $token = $account->createToken('parent-daycare')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil',
            'token' => $token,
        ], 200);
    }

    public function recoverWithSecurityQuestion(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'answer' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);

        $account = ParentModel::where('email', $validated['email'])->first();
        if ($account === null || $account->security_question === null ||
            $account->security_answer === null) {
            return response()->json(['message' => 'Pemulihan akun tidak tersedia.'], 422);
        }

        if ($account->security_locked_until?->isFuture()) {
            $retryAfter = max(
                1,
                $account->security_locked_until->getTimestamp() - now()->getTimestamp(),
            );

            return $this->lockedResponse(
                $retryAfter,
                'Pemulihan akun dikunci sementara. Coba lagi nanti.',
            );
        }

        if (! Hash::check(strtolower(trim($validated['answer'])), $account->security_answer)) {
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

    private function lockedResponse(int $retryAfter, string $message = 'Terlalu banyak percobaan login. Coba lagi nanti.')
    {
        return response()->json([
            'message' => $message,
            'retry_after_seconds' => $retryAfter,
        ], 429)->header('Retry-After', (string) $retryAfter);
    }
}
