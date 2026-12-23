<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->role !== UserRole::ADMIN || $user?->status !== UserStatus::ACTIVE) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Administrator access is required.'], 403);
            }

            abort(403, 'Administrator access is required.');
        }

        return $next($request);
    }
}
