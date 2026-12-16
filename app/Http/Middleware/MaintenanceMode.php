<?php

namespace App\Http\Middleware;

use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\MaintenanceRules;
use App\Support\MaintenanceSettings;
use App\Support\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * وقتی حالت تعمیر (از پنل ادمین) روشنه، API برای همه ۵۰۳ می‌ده؛ مگر ادمین/پشتیبان واردشده و چند مسیر ضروری
 * (ورود، وضعیت تعمیر، برگشت از درگاه بانک: MaintenanceRules::ALWAYS_OPEN). خاموش بودنش هزینه‌ای نداره (یک خواندن از کش).
 */
class MaintenanceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! MaintenanceSettings::get()['enabled'] || $this->allowed($request)) {
            return $next($request);
        }

        return ApiError::response(AuthRules::ref('site.maintenance'), 503)->header('Retry-After', '300');
    }

    private function allowed(Request $request): bool
    {
        if ($request->is(...MaintenanceRules::ALWAYS_OPEN)) {
            return true;
        }

        $user = $request->hasSession() ? Auth::guard('web')->user() : null;

        return $user !== null && UserStatus::isStaff($user->status);
    }
}
