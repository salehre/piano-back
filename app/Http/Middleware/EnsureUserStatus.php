<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * دسترسی بر اساس نقش: ->middleware('status:admin,support')
 * بعد از auth:sanctum می‌شینه. نقش هر بار از دیتابیس خونده می‌شه، پس عوض‌شدن نقش فوری اعمال می‌شه.
 */
class EnsureUserStatus
{
    public function handle(Request $request, Closure $next, string ...$statuses): Response
    {
        $user = $request->user();

        if ($user === null) {
            return ApiError::response(['key' => 'admin.errors.unauthenticated'], 401);
        }

        if (! in_array((string) $user->status, $statuses, true)) {
            return ApiError::response(['key' => 'admin.errors.forbidden'], 403);
        }

        return $next($request);
    }
}