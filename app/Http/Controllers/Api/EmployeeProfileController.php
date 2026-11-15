<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class EmployeeProfileController extends Controller
{
    public function profile(Request $request)
    {
        return response()->json($this->profileData($request->user()));
    }

    public function updateProfile(Request $request)
    {
        $employee = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['nullable', 'in:Laki-laki,Perempuan'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);
        $employee->update($data);

        return response()->json($this->profileData($employee->fresh()));
    }

    public function security(Request $request)
    {
        $employee = $request->user();

        return response()->json([
            'two_factor_enabled' => (bool) ($employee->two_factor_enabled ?? false),
            'email_verified' => filled($employee->email_verified_at ?? null),
        ]);
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $employee = $request->user();

        if (!Hash::check($validated['current_password'], $employee->password)) {
            return response()->json(['message' => 'Kata sandi saat ini salah.'], 422);
        }

        $employee->update(['password' => $validated['password']]);
        return response()->json(['message' => 'Kata sandi berhasil diperbarui.']);
    }

    public function toggleTwoFactor(Request $request)
    {
        $employee = $request->user();
        $employee->update(['two_factor_enabled' => !((bool) ($employee->two_factor_enabled ?? false))]);

        return response()->json(['two_factor_enabled' => (bool) $employee->two_factor_enabled]);
    }

    public function sessions(Request $request)
    {
        $current = $request->user()->currentAccessToken();
        $sessions = PersonalAccessToken::query()
            ->where('tokenable_type', get_class($request->user()))
            ->where('tokenable_id', $request->user()->getAuthIdentifier())
            ->latest('last_used_at')
            ->get(['id', 'name', 'last_used_at', 'created_at'])
            ->map(fn ($session) => [
                'id' => $session->id,
                'name' => $session->name,
                'last_used_at' => $session->last_used_at,
                'created_at' => $session->created_at,
                'current' => $current && $current->id === $session->id,
            ]);

        return response()->json($sessions);
    }

    public function logoutAll(Request $request)
    {
        $request->user()->tokens()->delete();
        return response()->json(['message' => 'Semua perangkat berhasil dikeluarkan.']);
    }

    public function preferences(Request $request)
    {
        return response()->json($this->preferencesData($request->user()));
    }

    public function updatePreferences(Request $request)
    {
        $validated = $request->validate([
            'push' => ['sometimes', 'boolean'],
            'email' => ['sometimes', 'boolean'],
            'child_activity' => ['sometimes', 'boolean'],
            'daycare_message' => ['sometimes', 'boolean'],
            'schedule_payment' => ['sometimes', 'boolean'],
            'daycare_information' => ['sometimes', 'boolean'],
        ]);
        $employee = $request->user();
        $preferences = array_merge($this->preferencesData($employee), $validated);
        $employee->update(['notification_preferences' => $preferences]);

        return response()->json($preferences);
    }

    private function profileData($employee): array
    {
        return [
            'employee_code' => $employee->employee_code,
            'name' => $employee->name,
            'email' => $employee->email,
            'phone' => $employee->phone,
            'birth_date' => $employee->birth_date,
            'gender' => $employee->gender,
            'role' => $employee->role,
        ];
    }

    private function preferencesData($employee): array
    {
        return array_merge([
            'push' => true,
            'email' => false,
            'child_activity' => true,
            'daycare_message' => true,
            'schedule_payment' => true,
            'daycare_information' => false,
        ], $employee->notification_preferences ?? []);
    }
}
