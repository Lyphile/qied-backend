<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class StoredMediaUrlResolver
{
    public function __construct(private SensitiveFileAccess $fileAccess)
    {
    }

    public function resolve(string $path, mixed $user): ?string
    {
        $path = str_replace('\\', '/', trim($path));

        if ($this->fileAccess->isAllowedSensitivePath($path)
            && Storage::disk('local')->exists($path)
            && $this->fileAccess->canAccess($user, $path)) {
            return URL::temporarySignedRoute(
                'private.files.stream',
                now()->addMinutes(10),
                ['path' => $path],
            );
        }

        if ($this->fileAccess->isAllowedPublicPath($path)
            && Storage::disk('public')->exists($path)) {
            return route('public.files.show', ['path' => $path]);
        }

        return null;
    }
}
