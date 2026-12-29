<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                'unique:employee,email,'.$employee->employee_code.',employee_code',
            ],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['nullable', 'in:Laki-laki,Perempuan'],
            'phone' => ['nullable', 'string', 'max:30'],
            'experience_description' => ['nullable', 'string', 'max:2000'],
        ]);
        $employee->update($data);

        return response()->json($this->profileData($employee->fresh()));
    }

    public function updatePhoto(Request $request)
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048']]);
        $employee = $request->user();
        if ($employee->photo) {
            Storage::disk('local')->delete($employee->photo);
        }
        $employee->update(['photo' => $request->file('photo')->store('photos/employees', 'local')]);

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
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ]);
        $employee = $request->user();

        if (! Hash::check($validated['current_password'], $employee->password)) {
            return response()->json(['message' => 'Kata sandi saat ini salah.'], 422);
        }

        $employee->update(['password' => $validated['password']]);

        return response()->json(['message' => 'Kata sandi berhasil diperbarui.']);
    }

    public function toggleTwoFactor(Request $request)
    {
        $employee = $request->user();
        $employee->update(['two_factor_enabled' => ! ((bool) ($employee->two_factor_enabled ?? false))]);

        return response()->json(['two_factor_enabled' => (bool) $employee->two_factor_enabled]);
    }

    public function verifyAccount(Request $request)
    {
        $request->validate(['password' => ['required', 'string', 'max:255']]);
        $employee = $request->user();
        if (! Hash::check($request->password, $employee->password)) {
            return response()->json(['message' => 'Kata sandi saat ini salah.'], 422);
        }
        $employee->forceFill(['email_verified_at' => now()])->save();

        return response()->json(['email_verified' => true]);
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

    public function revokeSession(Request $request, int $token)
    {
        $session = PersonalAccessToken::query()
            ->where('id', $token)
            ->where('tokenable_type', get_class($request->user()))
            ->where('tokenable_id', $request->user()->getAuthIdentifier())
            ->firstOrFail();

        if ($session->id === optional($request->user()->currentAccessToken())->id) {
            return response()->json(['message' => 'Perangkat yang sedang digunakan tidak dapat dikeluarkan dari sini.'], 422);
        }

        $session->delete();

        return response()->json(['message' => 'Perangkat berhasil dikeluarkan.']);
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
            'new_child' => ['sometimes', 'boolean'],
            'super_admin_information' => ['sometimes', 'boolean'],
            'schedule_activity' => ['sometimes', 'boolean'],
            'permission_pickup' => ['sometimes', 'boolean'],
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
            'photo' => $employee->photo,
            'experience_description' => $employee->experience_description,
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
            'new_child' => true,
            'super_admin_information' => true,
            'schedule_activity' => true,
            'permission_pickup' => true,
        ], $employee->notification_preferences ?? []);
    }
}
