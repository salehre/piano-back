<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** خوندن/نوشتن حالت تعمیر سایت (ردیف maintenance توی جدول settings). با هر درخواست API خونده می‌شه، پس کش می‌شه. */
final class MaintenanceSettings
{
    public const NAME = 'maintenance';

    private const CACHE_KEY = 'settings:maintenance';

    public static function get(): array
    {
        return MaintenanceRules::normalize(Cache::rememberForever(self::CACHE_KEY, fn () => Setting::find(self::NAME)?->value ?? []));
    }

    public static function save(array $settings): void
    {
        Setting::updateOrCreate(['name' => self::NAME], ['value' => $settings]);
        Cache::forget(self::CACHE_KEY);
    }
}
