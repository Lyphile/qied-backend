<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\EmployeeModel;

class EnsureEmployeeRole {
    public function handle(Request $request, Closure $next, string $role): Response {
        $user = $request->user();

        if (!$user instanceof EmployeeModel || !$user->is_active || $user->role !== $role) {
            return response()->json(['message' => 'Akses role pegawai tidak diizinkan.'], 403);
        }

        return $next($request);
    }
}
