<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ParentController extends Controller
{
    public function profile(Request $request)
    {
        return response()->json($request->user());
    }

    public function updateProfile(Request $request)
    {
        $parent = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('parent', 'email')->ignore($parent->parent_code, 'parent_code'),
            ],
            'phone' => ['required', 'string', 'max:20'],
            'relationship' => ['required', 'string', 'in:N/A,Orang Tua,Kakak/Abang,Wali'],
            'birth_date' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'in:Laki-laki,Perempuan'],
        ]);

        $parent->update($validated);

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'data' => $parent->fresh(),
        ]);
    }

    public function updatePhoto(Request $request)
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $parent = $request->user();
        if ($parent->photo) {
            Storage::disk('public')->delete($parent->photo);
        }

        $parent->update([
            'photo' => $request->file('photo')->store('photos/parents', 'public'),
        ]);

        return response()->json([
            'message' => 'Foto profil berhasil diperbarui.',
            'data' => $parent->fresh(),
        ]);
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (!Hash::check($validated['current_password'], $request->user()->password)) {
            return response()->json(['message' => 'Password saat ini tidak sesuai.'], 422);
        }

        $request->user()->update(['password' => $validated['password']]);

        return response()->json(['message' => 'Password berhasil diperbarui.']);
    }

    public function logoutAllDevices(Request $request)
    {
        $request->user()->tokens()->delete();
        return response()->json(['message' => 'Semua perangkat berhasil dikeluarkan.']);
    }

    public function security(Request $request)
    {
        $parent = $request->user();
        return response()->json([
            'email_verified' => $parent->email_verified_at !== null,
            'phone_verified' => $parent->phone_verified_at !== null,
            'two_factor_enabled' => (bool) $parent->two_factor_enabled,
        ]);
    }

    public function sessions(Request $request)
    {
        $currentId = explode('|', (string) $request->bearerToken())[0] ?? null;
        return response()->json($request->user()->tokens()->latest()->get()->map(fn ($token) => [
            'id' => $token->id,
            'name' => $token->name ?: 'Perangkat',
            'created_at' => $token->created_at,
            'last_used_at' => $token->last_used_at,
            'current' => (string) $token->id === (string) $currentId,
        ]));
    }

    public function revokeSession(Request $request, int $token)
    {
        $request->user()->tokens()->whereKey($token)->delete();
        return response()->json(['message' => 'Perangkat berhasil dikeluarkan.']);
    }

    public function toggleTwoFactor(Request $request)
    {
        $validated = $request->validate(['current_password' => ['required', 'string']]);
        if (!Hash::check($validated['current_password'], $request->user()->password)) {
            return response()->json(['message' => 'Password saat ini tidak sesuai.'], 422);
        }
        $parent = $request->user();
        $parent->update(['two_factor_enabled' => !$parent->two_factor_enabled]);
        return response()->json(['two_factor_enabled' => (bool) $parent->two_factor_enabled]);
    }

    public function verifyAccount(Request $request)
    {
        $validated = $request->validate(['current_password' => ['required', 'string']]);
        if (!Hash::check($validated['current_password'], $request->user()->password)) {
            return response()->json(['message' => 'Password saat ini tidak sesuai.'], 422);
        }
        $request->user()->update(['email_verified_at' => now(), 'phone_verified_at' => now()]);
        return response()->json(['message' => 'Akun berhasil diverifikasi.']);
    }

    public function notificationPreferences(Request $request)
    {
        $defaults = [
            'push' => true,
            'email' => false,
            'child_activity' => true,
            'daycare_message' => true,
            'schedule_payment' => true,
            'daycare_information' => false,
        ];

        return response()->json(array_merge(
            $defaults,
            $request->user()->notification_preferences ?? []
        ));
    }

    public function updateNotificationPreferences(Request $request)
    {
        $validated = $request->validate([
            'push' => ['sometimes', 'boolean'],
            'email' => ['sometimes', 'boolean'],
            'child_activity' => ['sometimes', 'boolean'],
            'daycare_message' => ['sometimes', 'boolean'],
            'schedule_payment' => ['sometimes', 'boolean'],
            'daycare_information' => ['sometimes', 'boolean'],
        ]);

        $parent = $request->user();
        $parent->notification_preferences = array_merge(
            $parent->notification_preferences ?? [],
            $validated
        );
        $parent->save();

        return response()->json($parent->notification_preferences);
    }
}
