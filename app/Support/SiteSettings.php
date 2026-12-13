<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** خوندن/نوشتن اطلاعات تماس و شبکه‌های اجتماعی سایت (ردیف site توی جدول settings) */
final class SiteSettings
{
    public const NAME = 'site';

    private const CACHE_KEY = 'settings:site';

    public static function get(): array
    {
        return SiteRules::normalize(Cache::rememberForever(self::CACHE_KEY, fn () => Setting::find(self::NAME)?->value ?? []));
    }

    public static function save(array $settings): void
    {
        Setting::updateOrCreate(['name' => self::NAME], ['value' => $settings]);
        Cache::forget(self::CACHE_KEY);
    }
}
