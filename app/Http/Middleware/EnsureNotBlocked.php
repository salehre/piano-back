<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use App\Support\AuthRules;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * کاربر مسدودشده (users.blocked_at) به هیچ مسیر API دسترسی نداره؛ اگه نشست بازی داشته باشه همین‌جا بسته می‌شه.
 * روی همه‌ی مسیرهای API اعمال می‌شه، پس ادمینی هم که مسدود شده از پنل بیرون می‌افته. مهمان‌ها دست نمی‌خورن.
 */
class EnsureNotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->hasSession() ? Auth::guard('web')->user() : null;

        if ($user !== null && $user->blocked_at !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return ApiError::response(AuthRules::ref('auth.errors.blocked'), 403);
        }

        return $next($request);
    }
}
