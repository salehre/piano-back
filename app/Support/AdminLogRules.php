<?php

namespace App\Support;

/**
 * قوانین لاگ فعالیت ادمین‌ها: کدام درخواست‌ها لاگ بشن و کد کوتاه هر عملیات (برای نمایش و جستجو).
 * فقط درخواست‌های موفقِ تغییردهنده (POST/PUT/PATCH/DELETE) و چند خواندنِ حساس لاگ می‌شن؛ بدنه‌ی درخواست هیچ‌وقت ذخیره
 * نمی‌شه (ممکنه کلید درگاه یا متن خصوصی داشته باشه) و فقط پارامترهای مسیر (مثل شناسه) می‌مونن.
 */
final class AdminLogRules
{
    /** لاگ‌های قدیمی‌تر از این‌قدر روز پاک می‌شن */
    public const RETENTION_DAYS = 180;

    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** مسیرهای ادمین با پیشوند api/admin/ */
    private const PREFIX = 'api/admin/';

    /** درخواست موفق این مسیر لاگ بشه؟ شنیدن صدای ضبط کاربر خواندنه ولی حساسه، پس لاگ می‌شه */
    public static function shouldLog(string $method, string $uri, int $status): bool
    {
        if ($status >= 400) {
            return false;
        }
        if (in_array(strtoupper($method), self::WRITE_METHODS, true)) {
            return true;
        }

        return strtoupper($method) === 'GET' && preg_match('#/recordings/\{[^}]+\}/audio$#', $uri) === 1;
    }

    /**
     * کد عملیات: متد + بخش‌های ثابت مسیر (بدون پارامترها)، با زیرخط. مثلاً
     * POST api/admin/users/{id}/block → post_users_block، PUT api/admin/blog-terms/{kind}/{id} → put_blog_terms.
     */
    public static function action(string $method, string $uri): string
    {
        $path = str_starts_with($uri, self::PREFIX) ? substr($uri, strlen(self::PREFIX)) : trim($uri, '/');
        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || str_starts_with($segment, '{')) {
                continue;
            }
            $parts[] = str_replace('-', '_', $segment);
        }

        return strtolower($method).'_'.implode('_', $parts);
    }

    /**
     * پارامترهای مسیر (شناسه‌ها) به شکل کوتاه و امن برای ذخیره: فقط مقدارهای رشته‌ای/عددی، هر کدوم حداکثر ۶۴ نویسه.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, string>
     */
    public static function cleanParams(array $parameters): array
    {
        $out = [];
        foreach ($parameters as $key => $value) {
            if ((is_string($value) || is_int($value)) && is_string($key)) {
                $out[mb_substr($key, 0, 20)] = mb_substr((string) $value, 0, 64);
            }
        }

        return $out;
    }
}
