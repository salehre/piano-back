<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** خوندن/نوشتن اعداد تمرین و بازی‌وارسازی (ردیف gameplay توی جدول settings) */
final class GameplaySettings
{
    public const NAME = 'gameplay';

    private const CACHE_KEY = 'settings:gameplay';

    public static function get(): array
    {
        return GameplayRules::normalize(Cache::rememberForever(self::CACHE_KEY, fn () => Setting::find(self::NAME)?->value ?? []));
    }

    public static function save(array $settings): void
    {
        Setting::updateOrCreate(['name' => self::NAME], ['value' => $settings]);
        Cache::forget(self::CACHE_KEY);
    }
}
