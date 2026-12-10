<?php

namespace App\Support;

/**
 * قوانین اتصال به Umami (آمار بازدید) و تبدیل پاسخ‌هاش به شکل ثابت؛ وابستگی به لاراول نداره.
 * رمز و کلید API این‌جا متن ساده‌ان؛ رمزنگاری موقع ذخیره توی UmamiSettings انجام می‌شه.
 */
final class UmamiRules
{
    /** selfhosted: سرور خودمون با نام‌کاربری/رمز. cloud: Umami Cloud با کلید API */
    public const MODES = ['selfhosted', 'cloud'];

    public const CLOUD_BASE = 'https://api.umami.is/v1';

    /** بازه‌های نمایش: ساعت‌های گذشته + واحد نمودار */
    public const RANGES = [
        '24h' => ['hours' => 24, 'unit' => 'hour'],
        '7d' => ['hours' => 24 * 7, 'unit' => 'day'],
        '30d' => ['hours' => 24 * 30, 'unit' => 'day'],
        '90d' => ['hours' => 24 * 90, 'unit' => 'day'],
    ];

    /** نوع آمارهای فهرستی (کلید خروجی → type در API) */
    public const METRICS = ['pages' => 'path', 'referrers' => 'referrer', 'countries' => 'country', 'browsers' => 'browser', 'os' => 'os', 'devices' => 'device'];

    public const TOP_LIMIT = 8;

    /** @return array{mode: string, baseUrl: string, websiteId: string, username: string, password: string, apiKey: string} */
    public static function defaults(): array
    {
        return ['mode' => 'selfhosted', 'baseUrl' => '', 'websiteId' => '', 'username' => '', 'password' => '', 'apiKey' => ''];
    }

    /** مقدار ذخیره‌شده → تنظیمات معتبر؛ فیلد خراب یا غایب = پیش‌فرضش */
    public static function normalize(mixed $raw): array
    {
        $out = self::defaults();
        if (! is_array($raw)) {
            return $out;
        }
        if (in_array($raw['mode'] ?? null, self::MODES, true)) {
            $out['mode'] = $raw['mode'];
        }
        foreach (['baseUrl', 'websiteId', 'username', 'password', 'apiKey'] as $field) {
            if (is_string($raw[$field] ?? null)) {
                $out[$field] = $raw[$field];
            }
        }

        return $out;
    }

    public static function isConfigured(array $s): bool
    {
        if (! preg_match(self::UUID, $s['websiteId'])) {
            return false;
        }

        return $s['mode'] === 'cloud'
            ? $s['apiKey'] !== ''
            : $s['baseUrl'] !== '' && $s['username'] !== '' && $s['password'] !== '';
    }

    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * @param  array  $current  تنظیمات فعلی (normalize)
     * @return array{0: array|null, 1: array|null} [تنظیمات برای ذخیره، خطا]
     */
    public static function validate(array $input, array $current): array
    {
        $mode = $input['mode'] ?? null;
        if (! in_array($mode, self::MODES, true)) {
            return [null, ['key' => 'admin.errors.analytics.invalid']];
        }

        $websiteId = is_string($input['websiteId'] ?? null) ? trim($input['websiteId']) : '';
        if (! preg_match(self::UUID, $websiteId)) {
            return [null, ['key' => 'admin.errors.analytics.websiteId']];
        }

        $baseUrl = '';
        $username = '';
        $password = '';
        $apiKey = '';

        if ($mode === 'selfhosted') {
            $baseUrl = self::normalizeBaseUrl($input['baseUrl'] ?? null);
            if ($baseUrl === null) {
                return [null, ['key' => 'admin.errors.analytics.baseUrl']];
            }
            $username = is_string($input['username'] ?? null) ? trim($input['username']) : '';
            if ($username === '' || mb_strlen($username) > 100) {
                return [null, ['key' => 'admin.errors.analytics.username']];
            }
            $password = self::secretOrKeep($input['password'] ?? null, $current['password']);
            if ($password === '' || mb_strlen($password) > 200) {
                return [null, ['key' => 'admin.errors.analytics.password']];
            }
        } else {
            $apiKey = self::secretOrKeep($input['apiKey'] ?? null, $current['apiKey']);
            if ($apiKey === '' || ! preg_match('~^[A-Za-z0-9_.=+/-]{8,300}$~', $apiKey)) {
                return [null, ['key' => 'admin.errors.analytics.apiKey']];
            }
        }

        return [['mode' => $mode, 'baseUrl' => $baseUrl, 'websiteId' => $websiteId, 'username' => $username, 'password' => $password, 'apiKey' => $apiKey], null];
    }

    /** آدرس سرور: فقط http/https، بدون اسلش آخر، بدون کوئری؛ null یعنی نامعتبر */
    public static function normalizeBaseUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $url = rtrim(trim($value), '/');
        if (mb_strlen($url) > 200 || ! preg_match('#^https?://[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._~/-]*)?$#', $url)) {
            return null;
        }

        return $url;
    }

    /** بازه‌ی زمانی (میلی‌ثانیه) و واحد نمودار برای یک range؛ null یعنی range نامعتبر */
    public static function window(string $range, int $nowMs): ?array
    {
        $r = self::RANGES[$range] ?? null;
        if ($r === null) {
            return null;
        }

        return ['startAt' => $nowMs - $r['hours'] * 3_600_000, 'endAt' => $nowMs, 'unit' => $r['unit']];
    }

    /**
     * خلاصه‌ی آمار. Umami نسخه‌های مختلف شکل متفاوت می‌ده: {value, prev} یا {value, change} یا خود عدد.
     *
     * @return array{pageviews: array, visitors: array, visits: array, bounceRate: array, avgTime: array}
     */
    public static function normalizeStats(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $pair = static function (string $key) use ($raw): array {
            $v = $raw[$key] ?? null;
            if (is_array($v)) {
                $value = is_numeric($v['value'] ?? null) ? (float) $v['value'] : 0.0;
                if (is_numeric($v['prev'] ?? null)) {
                    $prev = (float) $v['prev'];
                } elseif (is_numeric($v['change'] ?? null)) {
                    $prev = $value - (float) $v['change'];
                } else {
                    $prev = null;
                }

                return [$value, $prev];
            }

            return [is_numeric($v) ? (float) $v : 0.0, null];
        };

        [$pv, $pvPrev] = $pair('pageviews');
        [$vi, $viPrev] = $pair('visitors');
        [$vs, $vsPrev] = $pair('visits');
        [$bo, $boPrev] = $pair('bounces');
        [$tt, $ttPrev] = $pair('totaltime');

        $rate = static fn (float $part, float $whole): float => $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
        $avg = static fn (float $time, float $whole): int => $whole > 0 ? (int) round($time / $whole) : 0;

        return [
            'pageviews' => ['value' => (int) $pv, 'prev' => $pvPrev === null ? null : (int) $pvPrev],
            'visitors' => ['value' => (int) $vi, 'prev' => $viPrev === null ? null : (int) $viPrev],
            'visits' => ['value' => (int) $vs, 'prev' => $vsPrev === null ? null : (int) $vsPrev],
            'bounceRate' => [
                'value' => $rate($bo, $vs),
                'prev' => ($boPrev === null || $vsPrev === null) ? null : $rate($boPrev, $vsPrev),
            ],
            'avgTime' => [
                'value' => $avg($tt, $vs),
                'prev' => ($ttPrev === null || $vsPrev === null) ? null : $avg($ttPrev, $vsPrev),
            ],
        ];
    }

    /**
     * نمودار: بازدیدها و بازدیدکننده‌ها در هر نقطه‌ی زمانی. ورودی: {pageviews: [{x, y}], sessions: [{x, y}]}
     *
     * @return list<array{t: string, pageviews: int, visitors: int}>
     */
    public static function normalizeSeries(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $points = [];
        foreach (['pageviews' => 'pageviews', 'sessions' => 'visitors'] as $src => $dst) {
            foreach (is_array($raw[$src] ?? null) ? $raw[$src] : [] as $p) {
                if (! is_array($p) || ! isset($p['x']) || ! is_scalar($p['x'])) {
                    continue;
                }
                $t = (string) $p['x'];
                $points[$t] ??= ['t' => $t, 'pageviews' => 0, 'visitors' => 0];
                $points[$t][$dst] = is_numeric($p['y'] ?? null) ? (int) $p['y'] : 0;
            }
        }
        ksort($points);

        return array_values($points);
    }

    /**
     * فهرست برترین‌ها: [{x: نام, y: تعداد}] → [{name, count}] با سقف و مرتب‌سازی نزولی
     *
     * @return list<array{name: string, count: int}>
     */
    public static function normalizeMetrics(mixed $raw, int $limit = self::TOP_LIMIT): array
    {
        $rows = [];
        foreach (is_array($raw) ? $raw : [] as $r) {
            if (! is_array($r) || ! isset($r['x']) || ! is_scalar($r['x']) || ! is_numeric($r['y'] ?? null)) {
                continue;
            }
            $name = trim((string) $r['x']);
            $rows[] = ['name' => $name === '' ? '(none)' : mb_substr($name, 0, 200), 'count' => (int) $r['y']];
        }
        usort($rows, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return array_slice($rows, 0, max(1, $limit));
    }

    /** بازدیدکننده‌ی فعال: {visitors: n} (جدید) یا [{x: n}] (قدیمی) */
    public static function normalizeActive(mixed $raw): ?int
    {
        if (is_array($raw) && is_numeric($raw['visitors'] ?? null)) {
            return (int) $raw['visitors'];
        }
        if (is_array($raw) && isset($raw[0]) && is_array($raw[0]) && is_numeric($raw[0]['x'] ?? null)) {
            return (int) $raw[0]['x'];
        }

        return null;
    }

    private static function secretOrKeep(mixed $input, string $current): string
    {
        $value = is_string($input) ? trim($input) : '';

        return $value !== '' ? $value : $current;
    }
}
