<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ParentController extends Controller
{
    public function profile(Request $request)
    {
        $parent = $request->user();
        $relationship = $parent->getRawOriginal('relationship');

        if (in_array($relationship, ['N/A', 'Orang Tua', 'Kakak/Abang', 'Wali'], true)) {
            $parent->relationship = $relationship;
            $attributes = $parent->getAttributes();

            DB::table($parent->getTable())
                ->where($parent->getKeyName(), $parent->getKey())
                ->update(['relationship' => $attributes['relationship']]);

            $parent->setRawAttributes($attributes, true);
        }

        return response()->json($parent);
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
            Storage::disk('local')->delete($parent->photo);
        }

        $parent->update([
            'photo' => $request->file('photo')->store('photos/parents', 'local'),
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

        if (! Hash::check($validated['current_password'], $request->user()->password)) {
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

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Berhasil keluar dari perangkat ini.']);
    }

    public function security(Request $request)
    {
        $parent = $request->user();

        return response()->json([
            'email_verified' => $parent->email_verified_at !== null,
            'phone_verified' => $parent->phone_verified_at !== null,
            'two_factor_enabled' => (bool) $parent->two_factor_enabled,
            'security_question' => $parent->security_question,
            'security_question_enabled' => filled($parent->security_question) &&
                filled($parent->security_answer),
        ]);
    }

    public function setSecurityQuestion(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        if (! Hash::check($validated['current_password'], $request->user()->password)) {
            return response()->json(['message' => 'Password saat ini tidak sesuai.'], 422);
        }

        $request->user()->forceFill([
            'security_question' => $validated['question'],
            'security_answer' => Hash::make(strtolower(trim($validated['answer']))),
            'security_answer_attempts' => 0,
            'security_locked_until' => null,
        ])->save();

        return response()->json(['message' => 'Pertanyaan keamanan berhasil disimpan.']);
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
        if (! Hash::check($validated['current_password'], $request->user()->password)) {
            return response()->json(['message' => 'Password saat ini tidak sesuai.'], 422);
        }
        $parent = $request->user();
        $parent->update(['two_factor_enabled' => ! $parent->two_factor_enabled]);

        return response()->json(['two_factor_enabled' => (bool) $parent->two_factor_enabled]);
    }

    public function verifyAccount(Request $request)
    {
        $validated = $request->validate(['current_password' => ['required', 'string']]);
        if (! Hash::check($validated['current_password'], $request->user()->password)) {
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
