<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SanitizeParentInput
{
    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->all();
        $request->replace($this->sanitize($input));

        return $next($request);
    }

    private function sanitize(mixed $value, string $key = ''): mixed
    {
        if (is_array($value)) {
            return collect($value)
                ->map(fn ($item, $itemKey) => $this->sanitize(
                    $item,
                    is_string($itemKey) ? $itemKey : $key,
                ))
                ->all();
        }

        if (! is_string($value) || $this->isSensitiveKey($key)) {
            return $value;
        }

        $value = str_replace(["\0", "\r"], ['', ''], $value);

        return trim(strip_tags($value));
    }

    private function isSensitiveKey(string $key): bool
    {
        $key = strtolower($key);

        return str_contains($key, 'password')
            || str_contains($key, 'token')
            || str_contains($key, 'otp')
            || str_contains($key, 'secret')
            || str_contains($key, 'photo')
            || str_contains($key, 'file');
    }
}
