<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SensitiveFileAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class SensitiveFileController extends Controller
{
    public function show(Request $request, SensitiveFileAccess $fileAccess)
    {
        $validated = $request->validate([
            'path' => ['required', 'string'],
        ]);

        $path = str_replace('\\', '/', $validated['path']);
        abort_unless(
            $fileAccess->isAllowedSensitivePath($path),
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

    public function signedUrl(Request $request, SensitiveFileAccess $fileAccess)
    {
        $validated = $request->validate([
            'path' => ['required', 'string'],
        ]);

        $path = str_replace('\\', '/', $validated['path']);
        abort_unless(
            $fileAccess->isAllowedSensitivePath($path),
            404,
            'Berkas tidak ditemukan.',
        );
        abort_unless($fileAccess->canAccess($request->user(), $path), 404);

        return response()->json([
            'url' => URL::temporarySignedRoute(
                'private.files.stream',
                now()->addMinutes(10),
                ['path' => $path],
            ),
        ]);
    }

    public function showPublic(string $path, SensitiveFileAccess $fileAccess)
    {
        $path = str_replace('\\', '/', $path);
        abort_unless(
            $fileAccess->isAllowedPublicPath($path)
                && Storage::disk('public')->exists($path),
            404,
            'Berkas tidak ditemukan.',
        );

        return response()->file(
            Storage::disk('public')->path($path),
            [
                'Cache-Control' => 'public, max-age=3600',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
