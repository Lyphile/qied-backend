<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatMessageModel;
use App\Models\ChildModel;
use App\Models\EmployeeModel;
use App\Models\ParentModel;
use App\Models\PaymentModel;
use App\Models\PickupModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class SensitiveFileController extends Controller
{
    public function show(Request $request)
    {
        $validated = $request->validate([
            'path' => ['required', 'string'],
        ]);

        $path = str_replace('\\', '/', $validated['path']);
        abort_unless(
            ! str_contains($path, '..') &&
                ! str_starts_with($path, '/') &&
                $this->isAllowedSensitivePath($path),
            404,
            'Berkas tidak ditemukan.',
        );

        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->streamDownload(
            fn () => fpassthru(fopen(
                Storage::disk('local')->path($path),
                'rb',
            )),
            basename($path),
            [
                'Cache-Control' => 'private, no-store, max-age=0',
                'Content-Type' => Storage::mimeType($path) ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function signedUrl(Request $request)
    {
        $validated = $request->validate([
            'path' => ['required', 'string'],
        ]);

        $path = str_replace('\\', '/', $validated['path']);
        abort_unless(
            ! str_contains($path, '..') &&
                ! str_starts_with($path, '/') &&
                $this->isAllowedSensitivePath($path),
            404,
            'Berkas tidak ditemukan.',
        );
        abort_unless($this->canAccess($request->user(), $path), 404);

        return response()->json([
            'url' => URL::temporarySignedRoute(
                'private.files.stream',
                now()->addMinutes(10),
                ['path' => $path],
            ),
        ]);
    }

    private function isAllowedSensitivePath(string $path): bool
    {
        $allowedPrefixes = [
            'document/birth_certificate/',
            'document/family_card/',
            'document/doctor_note/',
            'photos/children/',
            'photos/parents/',
            'photos/pickup/',
            'photo/pickup/',
            'photos/employees/',
            'photos/chat/',
            'photo/payment_proof/',
        ];

        return collect($allowedPrefixes)
            ->contains(fn (string $prefix) => str_starts_with($path, $prefix));
    }

    private function canAccess(mixed $user, string $path): bool
    {
        if ($user instanceof EmployeeModel) {
            return in_array($user->role, ['admin', 'activity', 'billing'], true);
        }

        if (! $user instanceof ParentModel) {
            return false;
        }

        $childCode = ChildModel::where('parent_code', $user->parent_code)
            ->where(function ($query) use ($path) {
                $query->where('birth_certificate', $path)
                    ->orWhere('family_card', $path)
                    ->orWhere('photo', $path);
            })
            ->exists();

        if ($childCode) {
            return true;
        }

        return PickupModel::whereIn(
            'child_code',
            ChildModel::where('parent_code', $user->parent_code)
                ->pluck('child_code'),
        )->where('photo', $path)->exists()
            || ChatMessageModel::where('parent_code', $user->parent_code)
                ->where('photo', $path)
                ->exists()
            || PaymentModel::whereIn(
                'child_code',
                ChildModel::where('parent_code', $user->parent_code)
                    ->pluck('child_code'),
            )->where('payment_proof', $path)->exists()
            || $user->photo === $path;
    }
}
