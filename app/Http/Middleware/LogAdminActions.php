<?php

namespace App\Http\Middleware;

use App\Models\AdminLog;
use App\Support\AdminLogRules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * روی مسیرهای ادمین: بعد از ارسال پاسخ (terminate) هر عملیات موفقِ تغییردهنده رو توی admin_logs ثبت می‌کنه.
 * هیچ‌وقت درخواست رو خراب نمی‌کنه: خطای ثبت فقط گزارش می‌شه.
 */
class LogAdminActions
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $route = $request->route();
        $user = $request->user();
        if ($route === null || $user === null) {
            return;
        }

        $uri = $route->uri();
        if (! AdminLogRules::shouldLog($request->method(), $uri, $response->getStatusCode())) {
            return;
        }

        try {
            $params = AdminLogRules::cleanParams($route->parameters());
            AdminLog::create([
                'user_id' => $user->id,
                'method' => strtoupper($request->method()),
                'action' => AdminLogRules::action($request->method(), $uri),
                'params' => $params === [] ? null : json_encode($params, JSON_UNESCAPED_UNICODE),
                'status' => $response->getStatusCode(),
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);

            // پاک‌سازی لاگ‌های قدیمی: هر چند صد عملیات یک بار (بدون نیاز به زمان‌بندی)
            if (random_int(1, 200) === 1) {
                AdminLog::where('created_at', '<', now()->subDays(AdminLogRules::RETENTION_DAYS))->delete();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
