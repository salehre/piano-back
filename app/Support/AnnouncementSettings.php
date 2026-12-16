<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** خوندن/نوشتن بنر اعلان سایت (ردیف announcement توی جدول settings) */
final class AnnouncementSettings
{
    public const NAME = 'announcement';

    private const CACHE_KEY = 'settings:announcement';

    public static function get(): array
    {
        return AnnouncementRules::normalize(Cache::rememberForever(self::CACHE_KEY, fn () => Setting::find(self::NAME)?->value ?? []));
    }

    public static function save(array $settings): void
    {
        Setting::updateOrCreate(['name' => self::NAME], ['value' => $settings]);
        Cache::forget(self::CACHE_KEY);
    }
}
