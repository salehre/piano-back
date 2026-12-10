<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\GatewayRules;
use App\Support\Umami\UmamiClient;
use App\Support\UmamiRules;
use App\Support\UmamiSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** آمار بازدید سایت از Umami (فقط ادمین): تنظیمات اتصال، تست اتصال و گزارش یک‌جا */
class AnalyticsController extends Controller
{
    private const CACHE_SECONDS = 60;

    public function settings(): JsonResponse
    {
        return response()->json($this->payload(UmamiSettings::get()));
    }

    /** body: {mode, baseUrl?, websiteId, username?, password?, apiKey?}. رمز/کلید خالی یعنی همون قبلی بمونه. */
    public function update(Request $request): JsonResponse
    {
        [$settings, $error] = UmamiRules::validate($request->json()->all(), UmamiSettings::get());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        UmamiSettings::save($settings);
        foreach (array_keys(UmamiRules::RANGES) as $range) {
            Cache::forget($this->cacheKey($range, $settings));
        }

        return response()->json($this->payload($settings));
    }

    /** تست اتصال با تنظیمات ذخیره‌شده: ورود + یک درخواست آمار */
    public function test(): JsonResponse
    {
        $s = UmamiSettings::get();
        if (! UmamiRules::isConfigured($s)) {
            return ApiError::response(AuthRules::ref('admin.errors.analytics.notConfigured'), 422);
        }

        try {
            $now = (int) (microtime(true) * 1000);
            (new UmamiClient($s))->get("/websites/{$s['websiteId']}/stats", ['startAt' => $now - 3_600_000, 'endAt' => $now]);
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return response()->json(['ok' => true]);
    }

    /** query: range = 24h|7d|30d|90d */
    public function overview(Request $request): JsonResponse
    {
        $range = AuthRules::asString($request->query('range'));
        $range = array_key_exists($range, UmamiRules::RANGES) ? $range : '7d';

        $s = UmamiSettings::get();
        if (! UmamiRules::isConfigured($s)) {
            return ApiError::response(AuthRules::ref('admin.errors.analytics.notConfigured'), 422);
        }

        try {
            $data = Cache::remember($this->cacheKey($range, $s), self::CACHE_SECONDS, fn () => $this->build($s, $range));
        } catch (Throwable $e) {
            return $this->failure($e);
        }

        return response()->json($data);
    }

    private function build(array $s, string $range): array
    {
        $client = new UmamiClient($s);
        $id = $s['websiteId'];
        $nowMs = (int) (microtime(true) * 1000);
        $w = UmamiRules::window($range, $nowMs);
        $base = ['startAt' => $w['startAt'], 'endAt' => $w['endAt']];

        $stats = $client->get("/websites/$id/stats", $base);
        $series = $client->get("/websites/$id/pageviews", $base + ['unit' => $w['unit'], 'timezone' => (string) config('app.timezone', 'UTC')]);

        $top = [];
        foreach (UmamiRules::METRICS as $key => $type) {
            $top[$key] = UmamiRules::normalizeMetrics($this->metric($client, $id, $base, $type));
        }

        // بازدیدکننده‌ی فعال همین الان؛ اگه این نسخه‌ی Umami نداشت یا خطا داد، فقط نشون داده نمی‌شه
        try {
            $active = UmamiRules::normalizeActive($client->get("/websites/$id/active"));
        } catch (Throwable) {
            $active = null;
        }

        return [
            'range' => $range,
            'unit' => $w['unit'],
            'stats' => UmamiRules::normalizeStats($stats),
            'series' => UmamiRules::normalizeSeries($series),
            'top' => $top,
            'active' => $active,
            'fetchedAt' => now()->toIso8601ZuluString(),
        ];
    }

    /** نسخه‌های جدید Umami مسیر صفحه رو type=path و قدیمی‌ها type=url می‌گیرن؛ برای همین یه بار با fallback */
    private function metric(UmamiClient $client, string $id, array $base, string $type): mixed
    {
        $query = $base + ['type' => $type, 'limit' => UmamiRules::TOP_LIMIT];
        try {
            return $client->get("/websites/$id/metrics", $query);
        } catch (Throwable $e) {
            if ($type === 'path' && $e->getCode() === 400) {
                return $client->get("/websites/$id/metrics", ['type' => 'url'] + $query);
            }
            throw $e;
        }
    }

    private function failure(Throwable $e): JsonResponse
    {
        if ($e->getCode() === 401) {
            return ApiError::response(AuthRules::ref('admin.errors.analytics.authFailed'), 502);
        }
        report($e);

        return ApiError::response(AuthRules::ref('admin.errors.analytics.upstream'), 502);
    }

    private function cacheKey(string $range, array $s): string
    {
        return 'umami:overview:'.$range.':'.md5($s['mode'].'|'.$s['baseUrl'].'|'.$s['websiteId']);
    }

    private function payload(array $s): array
    {
        return [
            'settings' => [
                'mode' => $s['mode'],
                'baseUrl' => $s['baseUrl'],
                'websiteId' => $s['websiteId'],
                'username' => $s['username'],
                'password' => ['configured' => $s['password'] !== '', 'hint' => GatewayRules::hint($s['password'])],
                'apiKey' => ['configured' => $s['apiKey'] !== '', 'hint' => GatewayRules::hint($s['apiKey'])],
            ],
            'configured' => UmamiRules::isConfigured($s),
        ];
    }
}
