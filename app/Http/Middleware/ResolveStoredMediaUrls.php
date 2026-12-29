<?php

namespace App\Http\Middleware;

use App\Services\StoredMediaUrlResolver;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveStoredMediaUrls
{
    public function __construct(private StoredMediaUrlResolver $mediaUrlResolver)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse || $response->getStatusCode() >= 400) {
            return $response;
        }

        $user = $request->user();
        if ($user === null) {
            return $response;
        }

        $response->setData($this->resolveMediaPaths($response->getData(true), $user));

        return $response;
    }

    private function resolveMediaPaths(mixed $value, mixed $user): mixed
    {
        if (\is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->resolveMediaPaths($item, $user);
            }

            return $value;
        }

        if (! \is_string($value)) {
            return $value;
        }

        return $this->mediaUrlResolver->resolve($value, $user) ?? $value;
    }
}
