<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Services\LoginThrottle;
use App\Services\StoredMediaUrlResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class EmployeeLoginController extends Controller
{
    public function login(
        Request $request,
        LoginThrottle $loginThrottle,
        StoredMediaUrlResolver $mediaUrlResolver,
    )
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $ip = $request->ip() ?? 'unknown';
        $retryAfter = $loginThrottle->secondsRemaining('employee', $email, $ip);
        if ($retryAfter > 0) {
            return $this->lockedResponse($retryAfter);
        }

        $employee = EmployeeModel::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();
        $currentIpHash = $loginThrottle->hashIp($ip);
        $lastLoginIpHash = $employee?->getAttribute('last_login_ip_hash');
        $ipDiffersFromLastLogin = $loginThrottle->ipDiffersFromLastLogin(
            \is_string($lastLoginIpHash) ? $lastLoginIpHash : null,
            $currentIpHash,
        );

        if (
            $employee === null
            || ! $employee->is_active
            || ! Hash::check($validated['password'], $employee->password)
        ) {
            $retryAfter = $loginThrottle->recordFailedAttempt(
                'employee',
                $email,
                $ip,
                $ipDiffersFromLastLogin,
            );
            if ($retryAfter !== null) {
                return $this->lockedResponse($retryAfter);
            }

            return response()->json(['message' => 'Email atau password pegawai salah.'], 401);
        }

        $loginThrottle->clear('employee', $email, $ip);
        $employee->forceFill(['last_login_ip_hash' => $currentIpHash])->save();

        $token = $employee->createToken('employee-daycare')->plainTextToken;
        $photoPath = $employee->getAttribute('photo');

        return response()->json([
            'message' => 'Login pegawai berhasil.',
            'token' => $token,
            'employee' => [
                'employee_code' => $employee->getAttribute('employee_code'),
                'name' => $employee->getAttribute('name'),
                'email' => $employee->getAttribute('email'),
                'role' => $employee->getAttribute('role'),
                'photo' => \is_string($photoPath)
                    ? ($mediaUrlResolver->resolve($photoPath, $employee) ?? $photoPath)
                    : null,
            ],
        ]);
    }

    private function lockedResponse(int $retryAfter)
    {
        return response()->json([
            'message' => 'Terlalu banyak percobaan login. Coba lagi nanti.',
            'retry_after_seconds' => $retryAfter,
        ], 429)->header('Retry-After', (string) $retryAfter);
    }
}
