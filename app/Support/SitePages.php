<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** خوندن/نوشتن متن صفحه‌های قوانین، حریم خصوصی و درباره‌ی ما (هر صفحه یک ردیف page.<name> توی جدول settings) */
final class SitePages
{
    public static function get(string $page): array
    {
        $raw = Cache::rememberForever(self::cacheKey($page), fn () => Setting::find(self::name($page))?->value ?? []);

        return SitePageRules::normalize($page, $raw);
    }

    /** @param  array{updatedAt: ?string, locales: array}  $data */
    public static function save(string $page, array $data): void
    {
        Setting::updateOrCreate(['name' => self::name($page)], ['value' => $data]);
        Cache::forget(self::cacheKey($page));
    }

    public static function name(string $page): string
    {
        return 'page.'.$page;
    }

    private static function cacheKey(string $page): string
    {
        return 'settings:page.'.$page;
    }
}
