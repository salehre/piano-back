<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\AuthRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ابزارهای سیستمی (فقط ادمین): وضعیت سرور، پاک کردن کش و صف کارهای ناموفق (مثلاً ارسال کمپین ایمیل).
 * هیچ مقدار محرمانه‌ای (رمز، کلید، تنظیمات ایمیل) برنمی‌گردونه؛ فقط اسم درایورها.
 */
class SystemController extends Controller
{
    private const FAILED_LIST_MAX = 50;

    private const ERROR_MAX = 300;

    public function info(): JsonResponse
    {
        $storage = storage_path();
        $free = @disk_free_space($storage);
        $total = @disk_total_space($storage);

        return response()->json([
            'app' => [
                'env' => (string) config('app.env'),
                'debug' => (bool) config('app.debug'),
                'timezone' => (string) config('app.timezone'),
                'url' => (string) config('app.url'),
            ],
            'versions' => ['php' => PHP_VERSION, 'laravel' => app()->version()],
            'drivers' => [
                'cache' => (string) config('cache.default'),
                'queue' => (string) config('queue.default'),
                'session' => (string) config('session.driver'),
                'mail' => (string) config('mail.default'),
                'database' => (string) config('database.default'),
            ],
            'storage' => ['freeBytes' => $free === false ? null : (int) $free, 'totalBytes' => $total === false ? null : (int) $total],
            'queue' => ['pending' => $this->pendingJobs(), 'failed' => $this->failedCount()],
        ]);
    }

    /** کش برنامه رو خالی می‌کنه (تنظیمات از دیتابیس دوباره کش می‌شن). شمارنده‌ی محدودیت درخواست‌ها هم صفر می‌شه. */
    public function clearCache(): JsonResponse
    {
        Cache::flush();

        return response()->json(['cleared' => true]);
    }

    /** آخرین کارهای ناموفق صف (جدیدترین اول، حداکثر ۵۰ تا) */
    public function failedJobs(): JsonResponse
    {
        $table = $this->failedTable();
        if (! Schema::hasTable($table)) {
            return response()->json(['available' => false, 'total' => 0, 'data' => []]);
        }

        $rows = DB::table($table)->orderByDesc('id')->limit(self::FAILED_LIST_MAX)->get(['uuid', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(function ($row) {
                $payload = json_decode((string) $row->payload, true);
                $firstLine = trim(strtok((string) $row->exception, "\n") ?: '');

                return [
                    'uuid' => (string) $row->uuid,
                    'queue' => (string) $row->queue,
                    'name' => is_array($payload) && is_string($payload['displayName'] ?? null) ? $payload['displayName'] : '',
                    'error' => mb_substr($firstLine, 0, self::ERROR_MAX),
                    'failedAt' => $row->failed_at === null ? null : \Illuminate\Support\Carbon::parse($row->failed_at)->toIso8601ZuluString(),
                ];
            })->all();

        return response()->json(['available' => true, 'total' => (int) DB::table($table)->count(), 'data' => $rows]);
    }

    /** یک کار ناموفق رو دوباره توی صف می‌ذاره (باید ورکر صف در حال اجرا باشه) */
    public function retry(string $uuid): JsonResponse
    {
        if (! $this->failedExists($uuid)) {
            return ApiError::response(AuthRules::ref('admin.errors.system.jobNotFound'), 404);
        }
        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return response()->json(['queue' => ['pending' => $this->pendingJobs(), 'failed' => $this->failedCount()]]);
    }

    public function retryAll(): JsonResponse
    {
        Artisan::call('queue:retry', ['id' => ['all']]);

        return response()->json(['queue' => ['pending' => $this->pendingJobs(), 'failed' => $this->failedCount()]]);
    }

    /** یک کار ناموفق رو برای همیشه حذف می‌کنه */
    public function forget(string $uuid): JsonResponse
    {
        if (! $this->failedExists($uuid)) {
            return ApiError::response(AuthRules::ref('admin.errors.system.jobNotFound'), 404);
        }
        Artisan::call('queue:forget', ['id' => $uuid]);

        return response()->json(['queue' => ['pending' => $this->pendingJobs(), 'failed' => $this->failedCount()]]);
    }

    /** همه‌ی کارهای ناموفق رو حذف می‌کنه */
    public function flush(): JsonResponse
    {
        Artisan::call('queue:flush');

        return response()->json(['queue' => ['pending' => $this->pendingJobs(), 'failed' => $this->failedCount()]]);
    }

    private function failedTable(): string
    {
        return (string) config('queue.failed.table', 'failed_jobs');
    }

    private function failedExists(string $uuid): bool
    {
        $table = $this->failedTable();

        return Schema::hasTable($table) && DB::table($table)->where('uuid', $uuid)->exists();
    }

    /** تعداد کارهای منتظر اجرا؛ فقط وقتی صف توی دیتابیسه، وگرنه null */
    private function pendingJobs(): ?int
    {
        if (config('queue.default') !== 'database') {
            return null;
        }
        $table = (string) config('queue.connections.database.table', 'jobs');

        return Schema::hasTable($table) ? (int) DB::table($table)->count() : null;
    }

    private function failedCount(): ?int
    {
        $table = $this->failedTable();

        return Schema::hasTable($table) ? (int) DB::table($table)->count() : null;
    }
}
